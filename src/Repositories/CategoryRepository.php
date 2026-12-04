<?php
declare(strict_types=1);

class CategoryRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return string[] category names in alphabetical order */
    public function findAllNames(): array
    {
        return $this->pdo->query('SELECT name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return Category[] */
    public function findAll(): array
    {
        $rows = $this->pdo->query('SELECT category_id, name, description FROM categories ORDER BY name')
            ->fetchAll(PDO::FETCH_ASSOC);

        return array_map([Category::class, 'fromRow'], $rows);
    }

    /** @return Category[] with how many resources use each one */
    public function findAllWithCounts(): array
    {
        $rows = $this->pdo->query(
            'SELECT c.category_id, c.name, c.description, COUNT(r.resource_id) AS resource_count
             FROM categories c
             LEFT JOIN resources r ON r.category_id = c.category_id
             GROUP BY c.category_id, c.name, c.description
             ORDER BY c.name, c.category_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map([Category::class, 'fromRow'], $rows);
    }

    public function exists(int $categoryId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM categories WHERE category_id = :id');
        $stmt->execute(['id' => $categoryId]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(string $name, string $description): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO categories (name, description) VALUES (:name, :description)');
        $stmt->execute(['name' => $name, 'description' => $description]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $categoryId, string $name, string $description): void
    {
        $stmt = $this->pdo->prepare('UPDATE categories SET name = :name, description = :description WHERE category_id = :id');
        $stmt->execute(['name' => $name, 'description' => $description, 'id' => $categoryId]);
    }

    // Categories that still have resources are kept, so this returns false for those.
    public function deleteIfUnused(int $categoryId): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM categories
             WHERE category_id = :id AND NOT EXISTS (SELECT 1 FROM resources WHERE category_id = :id2)'
        );
        $stmt->execute(['id' => $categoryId, 'id2' => $categoryId]);

        return $stmt->rowCount() === 1;
    }
}
