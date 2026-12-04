<?php
declare(strict_types=1);

// Works out the LIMIT/OFFSET and page links for a paged list.
class Pager
{
    private int $page;
    private int $perPage;
    private int $total;

    public function __construct(int $page, int $perPage, int $total)
    {
        $this->perPage = max(1, $perPage);
        $this->total = max(0, $total);
        $this->page = min(max(1, $page), $this->pageCount());
    }

    public static function fromQuery(mixed $value, int $perPage, int $total): Pager
    {
        $page = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return new Pager($page === false ? 1 : $page, $perPage, $total);
    }

    public function getPage(): int { return $this->page; }
    public function getTotal(): int { return $this->total; }
    public function limit(): int { return $this->perPage; }
    public function offset(): int { return ($this->page - 1) * $this->perPage; }

    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPrevious(): bool { return $this->page > 1; }
    public function hasNext(): bool { return $this->page < $this->pageCount(); }

    public function firstItem(): int
    {
        return $this->total === 0 ? 0 : $this->offset() + 1;
    }

    public function lastItem(): int
    {
        return min($this->total, $this->offset() + $this->perPage);
    }
}
