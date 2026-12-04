<?php
declare(strict_types=1);

class ResourceRepository
{
    private const COLUMNS = 'r.resource_id, r.category_id, r.name, r.description, r.image_path, r.location, r.status,
                             c.name AS category';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findById(int $resourceId): ?Resource
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . '
             FROM resources AS r
             LEFT JOIN categories AS c ON c.category_id = r.category_id
             WHERE r.resource_id = :resource_id
             LIMIT 1'
        );

        $stmt->execute([
            'resource_id' => $resourceId
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? Resource::fromRow($row) : null;
    }

    /** @return Resource[] everything except inactive resources, for the catalogue page */
    public function findForCatalogue(): array
    {
        $rows = $this->pdo->query(
            "SELECT " . self::COLUMNS . "
             FROM resources r
             INNER JOIN categories c ON c.category_id = r.category_id
             WHERE r.status <> 'inactive'
             ORDER BY c.name, r.name"
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            [Resource::class, 'fromRow'],
            $rows
        );
    }

    /**
     * One page of the catalogue. Search, category and status are optional (pass '').
     * @return Resource[]
     */
    public function findCataloguePage(string $search, string $category, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->catalogueFilters($search, $category, $status);
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . "
             FROM resources r
             INNER JOIN categories c ON c.category_id = r.category_id
             $where
             ORDER BY c.name, r.name, r.resource_id
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue('off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([Resource::class, 'fromRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function countCatalogue(string $search, string $category, string $status): int
    {
        [$where, $params] = $this->catalogueFilters($search, $category, $status);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM resources r INNER JOIN categories c ON c.category_id = r.category_id $where"
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /** @return Resource[] a few available resources for the home page */
    public function findFeatured(int $limit = 4): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT " . self::COLUMNS . "
             FROM resources r
             JOIN categories c ON c.category_id = r.category_id
             WHERE r.status = 'available'
             ORDER BY r.resource_id
             LIMIT :lim"
        );

        $stmt->bindValue(
            'lim',
            $limit,
            PDO::PARAM_INT
        );

        $stmt->execute();

        return array_map(
            [Resource::class, 'fromRow'],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return Resource[] every resource including inactive ones, newest first */
    public function findAllForAdmin(): array
    {
        $rows = $this->pdo->query(
            'SELECT ' . self::COLUMNS . '
             FROM resources r
             JOIN categories c ON c.category_id = r.category_id
             ORDER BY r.resource_id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map([Resource::class, 'fromRow'], $rows);
    }

    /** @return array{available:int, maintenance:int, inactive:int} */
    public function countByStatus(): array
    {
        $counts = ['available' => 0, 'maintenance' => 0, 'inactive' => 0];
        $rows = $this->pdo->query('SELECT status, COUNT(*) AS total FROM resources GROUP BY status')
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    public function create(int $categoryId, string $name, string $description, string $location, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO resources (category_id, name, description, location, status)
             VALUES (:category_id, :name, :description, :location, :status)'
        );
        $stmt->execute([
            'category_id' => $categoryId, 'name' => $name, 'description' => $description,
            'location' => $location, 'status' => $status,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $resourceId, int $categoryId, string $name, string $description,
                           string $location, string $status): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE resources
             SET category_id = :category_id, name = :name, description = :description,
                 location = :location, status = :status
             WHERE resource_id = :id'
        );
        $stmt->execute([
            'category_id' => $categoryId, 'name' => $name, 'description' => $description,
            'location' => $location, 'status' => $status, 'id' => $resourceId,
        ]);
    }

    public function setStatus(int $resourceId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE resources SET status = :status WHERE resource_id = :id');
        $stmt->execute(['status' => $status, 'id' => $resourceId]);
    }

    public function updateImage(int $resourceId, ?string $imagePath): void
    {
        $stmt = $this->pdo->prepare('UPDATE resources SET image_path = :path WHERE resource_id = :id');
        $stmt->execute(['path' => $imagePath, 'id' => $resourceId]);
    }

    // Returns the resource status, or null if it does not exist.
    // With $lockRow = true the row stays locked until the transaction ends,
    // so two bookings for the same resource have to wait for each other.
    public function findStatus(
        int $resourceId,
        bool $lockRow = false
    ): ?string {
        $sql =
            'SELECT status FROM resources WHERE resource_id = :id'
            . ($lockRow ? ' FOR UPDATE' : '');

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            'id' => $resourceId
        ]);

        $status = $stmt->fetchColumn();

        return $status === false
            ? null
            : (string) $status;
    }

    private function catalogueFilters(string $search, string $category, string $status): array
    {
        $where = ["r.status <> 'inactive'"];
        $params = [];
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = '(r.name LIKE :s1 OR r.description LIKE :s2)';
            $params += ['s1' => $like, 's2' => $like];
        }
        if ($category !== '') {
            $where[] = 'c.name = :category';
            $params['category'] = $category;
        }
        if ($status !== '') {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }
}
