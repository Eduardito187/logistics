<?php

declare(strict_types=1);

namespace Logistics\Inventory\Application\ReadModel;

/**
 * Proyección del on-hand LÓGICO por SKU en un almacén (sumando todos los dueños), para la reconciliación
 * físico↔lógico (OLA II). Primitivos: no expone objetos de dominio.
 *
 *   - onHand    = disponible + reservado (unidades que el sistema cree que están físicamente en el almacén)
 *   - reserved  = reservado (comprometido a promesas/picks, aún no salido)
 *   - available = disponible para prometer
 */
final readonly class LogicalOnHandView
{
    public function __construct(
        public string $sku,
        public int $onHand,
        public int $reserved,
        public int $available,
    ) {}

    /**
     * @param array{sku: string, on_hand: int, reserved: int, available: int} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['sku'],
            $row['on_hand'],
            $row['reserved'],
            $row['available'],
        );
    }

    /**
     * @return array{sku: string, on_hand: int, reserved: int, available: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'on_hand' => $this->onHand,
            'reserved' => $this->reserved,
            'available' => $this->available,
        ];
    }
}
