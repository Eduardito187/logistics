<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

use Commerce\Catalog\Domain\Exception\CatalogException;

/**
 * Colección inmutable de códigos de barras de un producto (F4.1). Garantiza unicidad por valor de GTIN:
 * un mismo número no puede repetirse dentro del producto.
 *
 * Dos puertas, igual que {@see PhysicalSpec}:
 * - {@see self::of()} ESTRICTA (entrada de admin/API): rechaza GTIN duplicado.
 * - {@see self::fromArray()} TOLERANTE (reconstitución desde persistencia): descarta entradas sucias y
 *   deduplica por GTIN quedándose con la primera, para no romper la carga del agregado.
 */
final readonly class Barcodes
{
    /**
     * @param list<Barcode> $barcodes
     */
    private function __construct(public array $barcodes) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * Construcción ESTRICTA: valida que no haya dos códigos con el mismo GTIN.
     *
     * @param list<Barcode> $barcodes
     */
    public static function of(array $barcodes): self
    {
        $seen = [];
        foreach ($barcodes as $barcode) {
            if (isset($seen[$barcode->gtin->value])) {
                throw CatalogException::because(
                    "El producto ya tiene un código de barras con el GTIN {$barcode->gtin->value}.",
                );
            }
            $seen[$barcode->gtin->value] = true;
        }

        return new self(array_values($barcodes));
    }

    /**
     * Reconstitución TOLERANTE desde la columna JSON: salta entradas inválidas y deduplica por GTIN.
     *
     * @param list<array{gtin: string, pack_level?: string, sku?: ?string}> $rows
     */
    public static function fromArray(array $rows): self
    {
        $barcodes = [];
        $seen = [];
        foreach ($rows as $row) {
            try {
                $barcode = Barcode::fromArray($row);
            } catch (CatalogException) {
                // Dato histórico sucio (GTIN vacío): se descarta en lugar de romper la carga.
                continue;
            }
            if (isset($seen[$barcode->gtin->value])) {
                continue;
            }
            $seen[$barcode->gtin->value] = true;
            $barcodes[] = $barcode;
        }

        return new self($barcodes);
    }

    public function isEmpty(): bool
    {
        return $this->barcodes === [];
    }

    /**
     * @return list<Barcode>
     */
    public function all(): array
    {
        return $this->barcodes;
    }

    /**
     * @return list<array{gtin: string, pack_level: string, sku: ?string}>
     */
    public function toArray(): array
    {
        return array_values(array_map(
            static fn (Barcode $barcode): array => $barcode->toArray(),
            $this->barcodes,
        ));
    }

    public function equals(self $other): bool
    {
        if (count($this->barcodes) !== count($other->barcodes)) {
            return false;
        }
        foreach ($this->barcodes as $index => $barcode) {
            if (!$barcode->equals($other->barcodes[$index])) {
                return false;
            }
        }

        return true;
    }
}
