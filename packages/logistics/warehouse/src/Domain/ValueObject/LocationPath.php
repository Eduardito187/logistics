<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Ruta física de una ubicación dentro de un nodo: zona / pasillo / estante / bin.
 *
 * Inmutable (`final readonly`) con constructor privado + named constructor que normaliza (trim +
 * mayúsculas) y valida. Solo la zona es obligatoria; el resto precisa la ubicación hasta donde el almacén
 * lo requiera (un bin puede no tener subdivisión de rack, por ejemplo).
 */
final readonly class LocationPath
{
    private function __construct(
        public string $zone,
        public ?string $aisle,
        public ?string $rack,
        public ?string $bin,
    ) {}

    public static function of(string $zone, ?string $aisle = null, ?string $rack = null, ?string $bin = null): self
    {
        $zone = self::normalizeRequired($zone, 'zone');

        return new self(
            $zone,
            self::normalizeOptional($aisle),
            self::normalizeOptional($rack),
            self::normalizeOptional($bin),
        );
    }

    /**
     * Representación legible compacta de la ruta (zona hasta el nivel definido), p. ej. "A · 01 · 03 · B".
     */
    public function label(): string
    {
        $parts = array_filter([$this->zone, $this->aisle, $this->rack, $this->bin], static fn (?string $p): bool => $p !== null && $p !== '');

        return implode(' · ', $parts);
    }

    public function equals(self $other): bool
    {
        return $this->zone === $other->zone
            && $this->aisle === $other->aisle
            && $this->rack === $other->rack
            && $this->bin === $other->bin;
    }

    private static function normalizeRequired(string $value, string $field): string
    {
        $value = strtoupper(trim($value));
        if ($value === '') {
            throw WarehouseException::because("La {$field} de la ubicación no puede estar vacía.");
        }

        return $value;
    }

    private static function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strtoupper(trim($value));

        return $value === '' ? null : $value;
    }
}
