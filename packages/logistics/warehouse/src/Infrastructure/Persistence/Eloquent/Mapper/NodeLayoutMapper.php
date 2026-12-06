<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Warehouse\Domain\ValueObject\NodeLayout;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseNodeLayoutRecord;

/**
 * Traduce entre el VO NodeLayout (dominio) y su fila Eloquent. Único punto que conoce ambos lados.
 */
final class NodeLayoutMapper
{
    public function toDomain(WarehouseNodeLayoutRecord $record): NodeLayout
    {
        return NodeLayout::of(
            $record->node_id,
            (float) $record->width,
            (float) $record->depth,
            (float) $record->height,
            $record->exit_x !== null ? (float) $record->exit_x : null,
            $record->exit_y !== null ? (float) $record->exit_y : null,
        );
    }

    /**
     * Fila de la tabla `warehouse_node_layouts`.
     *
     * @return array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}
     */
    public function toRow(NodeLayout $layout): array
    {
        return [
            'node_id' => $layout->nodeId,
            'width' => $layout->width,
            'depth' => $layout->depth,
            'height' => $layout->height,
            'exit_x' => $layout->exitX,
            'exit_y' => $layout->exitY,
        ];
    }
}
