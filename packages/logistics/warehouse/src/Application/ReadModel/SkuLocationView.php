<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una ubicación donde está un SKU, con su cantidad: "de dónde recoger" para 3.2 (picking) y "dónde está"
 * para la app (F11.2). Además de la cantidad lleva la ruta física legible (`path_label`, p. ej.
 * "A · 01 · 03 · B") y las coordenadas del bin (OLA VI, F11.1) para pintar un mini-mapa; las coordenadas
 * pueden ser null si la ubicación todavía no fue mapeada espacialmente.
 */
final readonly class SkuLocationView
{
    public function __construct(
        public string $locationId,
        public string $nodeId,
        public string $code,
        public string $sku,
        public int $quantity,
        public string $zone,
        public ?string $aisle,
        public ?string $rack,
        public ?string $bin,
        public string $pathLabel,
        public ?float $posX,
        public ?float $posY,
        public ?float $posZ,
        public ?float $dimW,
        public ?float $dimD,
        public ?float $dimH,
    ) {}

    /**
     * @param array{location_id: string, node_id: string, code: string, sku: string, quantity: int, zone: string, aisle: ?string, rack: ?string, bin: ?string, path_label: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['location_id'],
            $row['node_id'],
            $row['code'],
            $row['sku'],
            $row['quantity'],
            $row['zone'],
            $row['aisle'],
            $row['rack'],
            $row['bin'],
            $row['path_label'],
            $row['pos_x'],
            $row['pos_y'],
            $row['pos_z'],
            $row['dim_w'],
            $row['dim_d'],
            $row['dim_h'],
        );
    }

    /**
     * @return array{location_id: string, node_id: string, code: string, sku: string, quantity: int, zone: string, aisle: ?string, rack: ?string, bin: ?string, path_label: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'zone' => $this->zone,
            'aisle' => $this->aisle,
            'rack' => $this->rack,
            'bin' => $this->bin,
            'path_label' => $this->pathLabel,
            'pos_x' => $this->posX,
            'pos_y' => $this->posY,
            'pos_z' => $this->posZ,
            'dim_w' => $this->dimW,
            'dim_d' => $this->dimD,
            'dim_h' => $this->dimH,
        ];
    }
}
