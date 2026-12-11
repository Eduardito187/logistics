<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\ReadModel;

/**
 * Página de entradas en depósito (I-030): las filas de la página más los metadatos de paginación. La
 * paginación se resuelve en SQL (no carga toda la tabla en memoria).
 */
final readonly class PaginatedBondedEntries
{
    /**
     * @param list<BondedEntryView> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, per_page: int, last_page: int}}
     */
    public function toArray(): array
    {
        $lastPage = $this->perPage > 0 ? (int) max(1, (int) ceil($this->total / $this->perPage)) : 1;

        return [
            'data' => array_map(static fn (BondedEntryView $view): array => $view->toArray(), $this->items),
            'meta' => [
                'total' => $this->total,
                'page' => $this->page,
                'per_page' => $this->perPage,
                'last_page' => $lastPage,
            ],
        ];
    }
}
