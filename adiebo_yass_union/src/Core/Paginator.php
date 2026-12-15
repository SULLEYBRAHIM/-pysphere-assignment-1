<?php
declare(strict_types=1);

namespace Ayu\Core;

final class Paginator
{
    public readonly int $page;
    public readonly int $pages;
    public readonly int $offset;

    public function __construct(public readonly int $total, int $page, public readonly int $perPage = 25)
    {
        $this->pages = max(1, (int) ceil($total / $perPage));
        $this->page = min(max(1, $page), $this->pages);
        $this->offset = ($this->page - 1) * $perPage;
    }

    public function sql(): string
    {
        return sprintf(' LIMIT %d OFFSET %d', $this->perPage, $this->offset);
    }
}
