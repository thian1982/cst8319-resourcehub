<?php
declare(strict_types=1);

// Saving resources from the admin page, including the status rules and the photo upload.
// Throws DomainException with a message the page can show.
class ResourceService
{
    public const MAX_IMAGE_BYTES = 2 * 1024 * 1024;
    private const IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    private PDO $pdo;
    private ResourceRepository $resources;
    private ReservationRepository $reservations;
    private CategoryRepository $categories;
    private string $uploadDir;

    public function __construct(PDO $pdo, ?string $uploadDir = null)
    {
        $this->pdo = $pdo;
        $this->resources = new ResourceRepository($pdo);
        $this->reservations = new ReservationRepository($pdo);
        $this->categories = new CategoryRepository($pdo);
        $this->uploadDir = $uploadDir ?? dirname(__DIR__, 2) . '/public/uploads/resources';
    }

    // $data has name, description, category_id, location and status from the form.
    public function create(array $data, array $image = []): int
    {
        $values = $this->checkForm($data);
        if ($values['status'] === 'maintenance') {
            throw new DomainException('Create the resource first, then use Maintenance to record the repair.');
        }
        $extension = $this->checkImage($image);
        $resourceId = $this->resources->create($values['category_id'], $values['name'], $values['description'],
            $values['location'], $values['status']);
        if ($extension !== null) {
            $this->storeImage($resourceId, $image['tmp_name'], $extension);
        }

        return $resourceId;
    }

    public function update(int $resourceId, array $data, array $image = [], bool $removeImage = false): void
    {
        $values = $this->checkForm($data);
        $extension = $this->checkImage($image);

        $this->pdo->beginTransaction();
        try {
            $previous = $this->resources->findStatus($resourceId, true);
            if ($previous === null) {
                throw new DomainException('The resource no longer exists.');
            }
            if ($previous !== $values['status'] && ($previous === 'maintenance' || $values['status'] === 'maintenance')) {
                throw new DomainException('Use Maintenance to start or finish a repair so its history is preserved.');
            }
            if ($previous !== $values['status'] && $values['status'] === 'inactive'
                && $this->reservations->countUpcomingForResource($resourceId) > 0) {
                throw new DomainException('Resolve active or upcoming bookings before deactivating this resource.');
            }
            $this->resources->update($resourceId, $values['category_id'], $values['name'], $values['description'],
                $values['location'], $values['status']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($extension !== null) {
            $this->storeImage($resourceId, $image['tmp_name'], $extension);
        } elseif ($removeImage) {
            $this->deleteImageFile($this->resources->findById($resourceId)?->getImagePath());
            $this->resources->updateImage($resourceId, null);
        }
    }

    private function checkForm(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $location = trim((string) ($data['location'] ?? ''));
        $categoryId = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = (string) ($data['status'] ?? '');

        if ($name === '' || mb_strlen($name) > 150) {
            throw new DomainException('Name is required and must be at most 150 characters.');
        }
        if (mb_strlen($description) > 5000) {
            throw new DomainException('Description is too long.');
        }
        if ($location === '' || mb_strlen($location) > 150) {
            throw new DomainException('Location is required and must be at most 150 characters.');
        }
        if ($categoryId === false || !$this->categories->exists($categoryId)) {
            throw new DomainException('Select a valid category.');
        }
        if (!in_array($status, ['available', 'maintenance', 'inactive'], true)) {
            throw new DomainException('Select a valid resource status.');
        }

        return ['name' => $name, 'description' => $description, 'location' => $location,
                'category_id' => $categoryId, 'status' => $status];
    }

    // Returns the file extension to save with, or null when no file was chosen.
    private function checkImage(array $image): ?string
    {
        $error = $image['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            || ($error === UPLOAD_ERR_OK && (int) $image['size'] > self::MAX_IMAGE_BYTES)) {
            throw new DomainException('Images must be 2 MB or smaller.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) $image['tmp_name'])) {
            throw new DomainException('The image could not be uploaded. Please try again.');
        }
        $info = @getimagesize($image['tmp_name']);
        if ($info === false || !isset(self::IMAGE_TYPES[$info[2]])) {
            throw new DomainException('Images must be JPG, PNG or WebP files.');
        }

        return self::IMAGE_TYPES[$info[2]];
    }

    // The file gets a random name so an upload can never replace another file or run as code.
    private function storeImage(int $resourceId, string $tmpName, string $extension): void
    {
        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0755, true)) {
            throw new RuntimeException('Upload folder is missing: ' . $this->uploadDir);
        }
        $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($tmpName, $this->uploadDir . '/' . $fileName)) {
            throw new RuntimeException('Could not move the uploaded image.');
        }
        $oldPath = $this->resources->findById($resourceId)?->getImagePath();
        $this->resources->updateImage($resourceId, 'uploads/resources/' . $fileName);
        $this->deleteImageFile($oldPath);
    }

    private function deleteImageFile(?string $path): void
    {
        if ($path === null) {
            return;
        }
        $file = $this->uploadDir . '/' . basename($path);
        if (is_file($file)) {
            unlink($file);
        }
    }
}
