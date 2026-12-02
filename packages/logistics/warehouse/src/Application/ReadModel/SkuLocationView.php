<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una ubicación donde está un SKU, con su cantidad: "de dónde recoger" para 3.2 (picking).
 */
final readonly class SkuLocationView
{
    public function __construct(
        public string $locationId,
        public string $nodeId,
        public string $code,
        public string $sku,
        public int $quantity,
    ) {}

    /**
     * @param array{location_id: string, node_id: string, code: string, sku: string, quantity: int} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['location_id'],
            $row['node_id'],
            $row['code'],
            $row['sku'],
            $row['quantity'],
        );
    }

    /**
     * @return array{location_id: string, node_id: string, code: string, sku: string, quantity: int}
     */
    public function toArray(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
        ];
    }
}
