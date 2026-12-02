<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use DateTimeImmutable;
use Logistics\Execution\Domain\Exception\ExecutionException;

/**
 * Un renglón de la lista de picking: QUÉ recoger (un bulto físico del envío, con su producto nombre + SKU),
 * DE QUÉ ubicación del almacén (leída del WMS warehouse) y en qué CANTIDAD. Inmutable: marcar un bulto como
 * recogido devuelve una copia nueva con `pickedAt`.
 *
 * El bulto es el `shipment_unit.id`; la ubicación (`locationId`/`locationCode`) puede ser null si el WMS
 * todavía no ubicó ese SKU (el picking sigue siendo posible, solo que sin descuento de inventario).
 */
final readonly class PickLine
{
    private function __construct(
        public string $unitId,
        public ?string $sku,
        public ?string $productName,
        public ?string $locationId,
        public ?string $locationCode,
        public int $quantity,
        public ?DateTimeImmutable $pickedAt,
    ) {}

    public static function of(
        string $unitId,
        ?string $sku,
        ?string $productName,
        ?string $locationId,
        ?string $locationCode,
        int $quantity = 1,
        ?DateTimeImmutable $pickedAt = null,
    ): self {
        $unit = trim($unitId);
        if ($unit === '') {
            throw ExecutionException::because('el renglón de picking requiere el id del bulto');
        }

        return new self(
            $unit,
            self::clean($sku),
            self::clean($productName),
            self::clean($locationId),
            self::clean($locationCode),
            max(1, $quantity),
            $pickedAt,
        );
    }

    /** ¿Todavía sin recoger? */
    public function pending(): bool
    {
        return $this->pickedAt === null;
    }

    /** Copia marcada como recogida en el instante dado (idempotente: si ya estaba, se conserva). */
    public function picked(DateTimeImmutable $at): self
    {
        if ($this->pickedAt !== null) {
            return $this;
        }

        return new self(
            $this->unitId,
            $this->sku,
            $this->productName,
            $this->locationId,
            $this->locationCode,
            $this->quantity,
            $at,
        );
    }

    private static function clean(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
