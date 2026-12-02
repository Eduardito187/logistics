<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Una liquidación de bodega en forma primitiva para listados y API. El valor total va en centavos enteros
 * (nunca float): quien lo muestre decide el formato de moneda.
 */
final readonly class WarehouseLiquidationView
{
    public function __construct(
        public string $id,
        public string $nodeId,
        public string $reference,
        public string $periodStart,
        public string $periodEnd,
        public string $status,
        public int $itemCount,
        public int $totalValueCents,
        public string $currency,
        public ?string $confirmedAt,
    ) {}

    /**
     * @param array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['id'],
            $row['node_id'],
            $row['reference'],
            $row['period_start'],
            $row['period_end'],
            $row['status'],
            $row['item_count'],
            $row['total_value_cents'],
            $row['currency'],
            $row['confirmed_at'],
        );
    }

    /**
     * @return array{id: string, node_id: string, reference: string, period_start: string, period_end: string, status: string, item_count: int, total_value_cents: int, currency: string, confirmed_at: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'node_id' => $this->nodeId,
            'reference' => $this->reference,
            'period_start' => $this->periodStart,
            'period_end' => $this->periodEnd,
            'status' => $this->status,
            'item_count' => $this->itemCount,
            'total_value_cents' => $this->totalValueCents,
            'currency' => $this->currency,
            'confirmed_at' => $this->confirmedAt,
        ];
    }
}
