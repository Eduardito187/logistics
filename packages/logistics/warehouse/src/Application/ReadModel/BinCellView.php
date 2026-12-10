<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una celda/bin del gemelo 3D del almacén (OLA VI, F11.2): su identidad legible, ruta física, coordenadas y
 * tamaño (null si no fue mapeado), capacidad del bin y su ocupación agregada (unidades y SKUs distintos). El
 * volumen usado real (`usedVolumeM3`) es null cuando no se conocen las dimensiones del producto. `contents`
 * lista las SKUs principales del bin (nombre, cantidad y dimensiones físicas en cm) para dibujar las cajas
 * reales dentro del bin en el gemelo 3D; vacío en bins sin coordenadas o sin dimensiones conocidas.
 *
 * Para los heatmaps del gemelo (frente A2) expone además `rotationClass` (clase de rotación A/B/C por
 * velocidad de salida en los últimos 30 días; null si el bin no tuvo salidas) y `oldestStockAt` (fecha
 * ISO8601 de la entrada más antigua con stock vigente, para la antigüedad; null si el bin no tiene stock).
 */
final readonly class BinCellView
{
    /**
     * @param list<array{sku: string, name: string, qty: int, l_cm: float | null, w_cm: float | null, h_cm: float | null}> $contents
     */
    public function __construct(
        public string $locationId,
        public string $code,
        public string $pathLabel,
        public string $zone,
        public ?string $aisle,
        public ?string $rack,
        public ?string $bin,
        public string $kind,
        public ?float $posX,
        public ?float $posY,
        public ?float $posZ,
        public ?float $dimW,
        public ?float $dimD,
        public ?float $dimH,
        public ?float $maxWeightKg,
        public ?float $maxVolumeM3,
        public int $occupiedQty,
        public int $distinctSkus,
        public ?float $usedVolumeM3,
        public ?string $rotationClass = null,
        public ?string $oldestStockAt = null,
        public array $contents = [],
    ) {}

    /**
     * @param array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class?: ?string, oldest_stock_at?: ?string, contents?: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['location_id'],
            $row['code'],
            $row['path_label'],
            $row['zone'],
            $row['aisle'],
            $row['rack'],
            $row['bin'],
            $row['kind'],
            $row['pos_x'],
            $row['pos_y'],
            $row['pos_z'],
            $row['dim_w'],
            $row['dim_d'],
            $row['dim_h'],
            $row['max_weight_kg'],
            $row['max_volume_m3'],
            $row['occupied_qty'],
            $row['distinct_skus'],
            $row['used_volume_m3'],
            $row['rotation_class'] ?? null,
            $row['oldest_stock_at'] ?? null,
            $row['contents'] ?? [],
        );
    }

    /**
     * @return array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'code' => $this->code,
            'path_label' => $this->pathLabel,
            'zone' => $this->zone,
            'aisle' => $this->aisle,
            'rack' => $this->rack,
            'bin' => $this->bin,
            'kind' => $this->kind,
            'pos_x' => $this->posX,
            'pos_y' => $this->posY,
            'pos_z' => $this->posZ,
            'dim_w' => $this->dimW,
            'dim_d' => $this->dimD,
            'dim_h' => $this->dimH,
            'max_weight_kg' => $this->maxWeightKg,
            'max_volume_m3' => $this->maxVolumeM3,
            'occupied_qty' => $this->occupiedQty,
            'distinct_skus' => $this->distinctSkus,
            'used_volume_m3' => $this->usedVolumeM3,
            'rotation_class' => $this->rotationClass,
            'oldest_stock_at' => $this->oldestStockAt,
            'contents' => $this->contents,
        ];
    }
}
