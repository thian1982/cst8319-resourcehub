<?php
declare(strict_types=1);

class Category
{
    private int $categoryId;
    private string $name;
    private string $description;
    private int $resourceCount;

    public function __construct(int $categoryId, string $name, string $description = '', int $resourceCount = 0)
    {
        $this->categoryId = $categoryId;
        $this->name = $name;
        $this->description = $description;
        $this->resourceCount = $resourceCount;
    }

    public static function fromRow(array $row): Category
    {
        return new Category((int) $row['category_id'], (string) $row['name'], (string) ($row['description'] ?? ''),
            (int) ($row['resource_count'] ?? 0));
    }

    public function getId(): int { return $this->categoryId; }
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
    public function getResourceCount(): int { return $this->resourceCount; }
}
