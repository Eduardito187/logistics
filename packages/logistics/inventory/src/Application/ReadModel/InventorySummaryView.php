<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\ReadModel;

/**
 * Resumen agregado del inventario (tiles de cabecera): número de SKUs distintos, on-hand, reservado,
 * disponible y valor monetario total (en centavos) con su moneda. Primitivos: no expone dominio.
 *
 * `valueCents` es SUM(on_hand * unit_cost_cents) en centavos (dinero como int, regla dura). `currency` es
 * la moneda representativa de los lotes (en datos reales el inventario es monomoneda, BOB por defecto).
 */
final readonly class InventorySummaryView
{
    public function __construct(
        public int $skus,
        public int $onHand,
        public int $reserved,
        public int $available,
        public int $valueCents,
        public string $currency,
    ) {}

    /**
     * @param array{skus: int, on_hand: int, reserved: int, available: int, value_cents: int, currency: string} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['skus'],
            $row['on_hand'],
            $row['reserved'],
            $row['available'],
            $row['value_cents'],
            $row['currency'],
        );
    }

    /**
     * @return array{skus: int, on_hand: int, reserved: int, available: int, value_cents: int, currency: string}
     */
    public function toArray(): array
    {
        return [
            'skus' => $this->skus,
            'on_hand' => $this->onHand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'value_cents' => $this->valueCents,
            'currency' => $this->currency,
        ];
    }
}
