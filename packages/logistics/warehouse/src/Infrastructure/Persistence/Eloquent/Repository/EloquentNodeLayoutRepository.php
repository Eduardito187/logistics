<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\NodeLayoutRepository;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\NodeLayoutMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseNodeLayoutRecord;

/**
 * Implementación Eloquent del repositorio de layouts de nodo (lado de escritura). `save` es un upsert por
 * `node_id` (un layout por nodo).
 */
final readonly class EloquentNodeLayoutRepository implements NodeLayoutRepository
{
    public function __construct(
        private NodeLayoutMapper $mapper = new NodeLayoutMapper,
    ) {}

    public function save(NodeLayout $layout): void
    {
        $row = $this->mapper->toRow($layout);
        WarehouseNodeLayoutRecord::query()->updateOrCreate(['node_id' => $row['node_id']], $row);
    }

    public function findByNode(string $nodeId): ?NodeLayout
    {
        $record = WarehouseNodeLayoutRecord::query()->find(trim($nodeId));

        return $record instanceof WarehouseNodeLayoutRecord ? $this->mapper->toDomain($record) : null;
    }
}
