<?php
declare(strict_types=1);

// Starting and finishing repairs. Throws DomainException with a message the page can show.
class MaintenanceService
{
    private PDO $pdo;
    private MaintenanceRepository $notes;
    private ResourceRepository $resources;
    private ReservationRepository $reservations;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->notes = new MaintenanceRepository($pdo);
        $this->resources = new ResourceRepository($pdo);
        $this->reservations = new ReservationRepository($pdo);
    }

    // Saves the note and puts the resource into maintenance so nobody can book it.
    public function startMaintenance(int $resourceId, int $adminId, string $note): int
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 2000) {
            throw new DomainException('Enter a maintenance note of 1 to 2000 characters.');
        }

        return $this->inTransaction(function () use ($resourceId, $adminId, $note): int {
            $status = $this->resources->findStatus($resourceId, true);
            if ($status === null || $status === 'inactive') {
                throw new DomainException('This resource is unavailable for maintenance updates.');
            }
            if ($status !== 'maintenance' && $this->reservations->countUpcomingForResource($resourceId) > 0) {
                throw new DomainException('This resource has active or upcoming bookings. Resolve those bookings before starting maintenance.');
            }
            $noteId = $this->notes->create($resourceId, $adminId, $note);
            $this->resources->setStatus($resourceId, 'maintenance');

            return $noteId;
        });
    }

    // Closes the note. The resource only goes back to available when no other note is still open.
    public function endMaintenance(int $noteId): void
    {
        $note = $this->notes->findById($noteId);
        if ($note === null) {
            throw new DomainException('Maintenance record not found.');
        }

        $this->inTransaction(function () use ($note): int {
            $resourceId = $note->getResourceId();
            $status = $this->resources->findStatus($resourceId, true);
            if ($status === null) {
                throw new DomainException('Resource not found.');
            }
            if (!$this->notes->close($note->getId())) {
                throw new DomainException('This maintenance record has already been completed.');
            }
            if ($status === 'maintenance' && $this->notes->countOpenForResource($resourceId) === 0) {
                $this->resources->setStatus($resourceId, 'available');
            }

            return $note->getId();
        });
    }

    private function inTransaction(callable $work): int
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
