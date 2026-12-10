<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Layout espacial completo de un nodo para el visor 3D del admin (OLA VI, F11.2): la envolvente del nodo
 * (`envelope`, null si no fue definida) y todos sus bins (`BinCellView`). Primitivos: no expone dominio.
 */
final readonly class WarehouseLayoutView
{
    /**
     * @param array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null $envelope
     * @param list<BinCellView>                                                                     $bins
     */
    public function __construct(
        public string $nodeId,
        public ?array $envelope,
        public array $bins,
    ) {}

    /**
     * @param array{layout: ?array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}, bins: list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}>} $data
     */
    public static function fromStore(string $nodeId, array $data): self
    {
        $layout = $data['layout'];
        $envelope = $layout === null ? null : [
            'width' => $layout['width'],
            'depth' => $layout['depth'],
            'height' => $layout['height'],
            'exit_x' => $layout['exit_x'],
            'exit_y' => $layout['exit_y'],
        ];

        return new self(
            $nodeId,
            $envelope,
            array_map(static fn (array $row): BinCellView => BinCellView::fromRow($row), $data['bins']),
        );
    }

    /**
     * @return array{node_id: string, envelope: array{width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}|null, bins: list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}>}
     */
    public function toArray(): array
    {
        return [
            'node_id' => $this->nodeId,
            'envelope' => $this->envelope,
            'bins' => array_map(static fn (BinCellView $bin): array => $bin->toArray(), $this->bins),
        ];
    }
}
