<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una ubicación de donde recoger un SKU para picking (3.2), con su cantidad vigente, lo reservado y lo
 * DISPONIBLE (`quantity - reserved`). El worklist decide por `available`: es lo que se puede comprometer
 * ahora sin pisar reservas de otros picks en curso.
 */
final readonly class PickLocationView
{
    public function __construct(
        public string $locationId,
        public string $nodeId,
        public string $code,
        public string $sku,
        public int $quantity,
        public int $reserved,
        public int $available,
    ) {}

    /**
     * @param array{location_id: string, node_id: string, code: string, sku: string, quantity: int, reserved: int, available: int} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['location_id'],
            $row['node_id'],
            $row['code'],
            $row['sku'],
            $row['quantity'],
            $row['reserved'],
            $row['available'],
        );
    }

    /**
     * @return array{location_id: string, node_id: string, code: string, sku: string, quantity: int, reserved: int, available: int}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'reserved' => $this->reserved,
            'available' => $this->available,
        ];
    }
}
