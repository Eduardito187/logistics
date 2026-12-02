<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Un SKU ubicado en una ubicación con su cantidad vigente: "qué hay en esta ubicación".
 */
final readonly class LocationInventoryView
{
    public function __construct(
        public string $locationId,
        public string $code,
        public string $sku,
        public int $quantity,
    ) {}

    /**
     * @param array{location_id: string, code: string, sku: string, quantity: int} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['location_id'],
            $row['code'],
            $row['sku'],
            $row['quantity'],
        );
    }

    /**
     * @return array{location_id: string, code: string, sku: string, quantity: int}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'code' => $this->code,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
        ];
    }
}
