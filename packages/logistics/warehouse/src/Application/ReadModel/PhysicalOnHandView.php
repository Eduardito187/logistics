<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\ReadModel;

/**
 * Existencia FÍSICA de un SKU en un nodo, agregada sobre todas sus ubicaciones (F10.2): la suma de la
 * cantidad y de lo reservado. El disponible se deriva (`físico − reservado`).
 *
 * Es el lado físico que el coordinador cruza con el on-hand LÓGICO de inventory para reconciliar.
 */
final readonly class PhysicalOnHandView
{
    public function __construct(
        public string $sku,
        public int $physicalQty,
        public int $reserved,
    ) {}

    /**
     * @param array{sku: string, physical_qty: int, reserved: int} $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['sku'],
            $row['physical_qty'],
            $row['reserved'],
        );
    }

    /**
     * Cantidad libre: la física menos la comprometida por picks en curso.
     */
    public function available(): int
    {
        return $this->physicalQty - $this->reserved;
    }

    /**
     * @return array{sku: string, physical_qty: int, reserved: int, available: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'physical_qty' => $this->physicalQty,
            'reserved' => $this->reserved,
            'available' => $this->available(),
        ];
    }
}
