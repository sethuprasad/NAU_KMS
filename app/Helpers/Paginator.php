<?php

declare(strict_types=1);

namespace App\Helpers;

class Paginator
{
    public int $page;
    public int $perPage;
    public int $total;
    public int $totalPages;
    public int $offset;

    public function __construct(int $total, int $page = 1, int $perPage = 25)
    {
        $this->total      = $total;
        $this->perPage    = max(1, $perPage);
        $this->page       = max(1, $page);
        $this->totalPages = (int) ceil($total / $this->perPage);
        $this->offset     = ($this->page - 1) * $this->perPage;
    }

    /** Shape matching the API response envelope's "meta" block. */
    public function meta(): array
    {
        return [
            'page'        => $this->page,
            'per_page'    => $this->perPage,
            'total'       => $this->total,
            'total_pages' => $this->totalPages,
        ];
    }
}
