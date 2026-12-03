<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\ValueObject;

use Commerce\Catalog\Domain\Exception\CatalogException;

/**
 * Código de barras de fábrica GTIN/EAN/UPC (F4.1): el número global que trae el producto impreso por el
 * fabricante. Solo dígitos. Admite los cuatro largos del estándar GS1: GTIN-8 (EAN-8), GTIN-12 (UPC-A),
 * GTIN-13 (EAN-13) y GTIN-14 (caja/embalaje).
 *
 * Dos puertas de construcción:
 * - {@see self::of()} ESTRICTA (admin/API): valida largo y el dígito verificador mod-10 de GS1.
 * - {@see self::ofTolerant()} TOLERANTE (cargas/legados): solo exige que queden dígitos, sin validar
 *   largo ni dígito verificador, para no romper la carga de datos históricos sucios.
 */
final readonly class Gtin
{
    /** Largos válidos del estándar GS1. */
    private const VALID_LENGTHS = [8, 12, 13, 14];

    private function __construct(public string $value) {}

    /**
     * Construcción ESTRICTA: normaliza (trim, solo dígitos), exige un largo GS1 válido y valida el dígito
     * verificador mod-10. Lanza {@see CatalogException} con mensaje en español si algo no cuadra.
     */
    public static function of(string $raw): self
    {
        $digits = self::onlyDigits($raw);
        if ($digits === '') {
            throw CatalogException::because('El código de barras (GTIN) no puede estar vacío.');
        }
        if (!in_array(strlen($digits), self::VALID_LENGTHS, true)) {
            throw CatalogException::because('El código de barras (GTIN) debe tener 8, 12, 13 o 14 dígitos.');
        }
        if (!self::hasValidCheckDigit($digits)) {
            throw CatalogException::because('El dígito verificador del código de barras (GTIN) es inválido.');
        }

        return new self($digits);
    }

    /**
     * Construcción TOLERANTE (cargas/legados): normaliza (trim, solo dígitos) y solo exige que quede al
     * menos un dígito. No valida largo ni dígito verificador.
     */
    public static function ofTolerant(string $raw): self
    {
        $digits = self::onlyDigits($raw);
        if ($digits === '') {
            throw CatalogException::because('El código de barras (GTIN) no puede estar vacío.');
        }

        return new self($digits);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * Deja solo los dígitos de la entrada (quita espacios, guiones y cualquier separador).
     */
    private static function onlyDigits(string $raw): string
    {
        return preg_replace('/\D+/', '', trim($raw)) ?? '';
    }

    /**
     * Valida el dígito verificador mod-10 de GS1: desde la derecha (sin contar el verificador) se pesan
     * los dígitos alternando ×3 y ×1; el verificador es (10 - (suma mod 10)) mod 10.
     */
    private static function hasValidCheckDigit(string $digits): bool
    {
        $length = strlen($digits);
        $check = (int) $digits[$length - 1];

        $sum = 0;
        $weight = 3;
        for ($i = $length - 2; $i >= 0; $i--) {
            $sum += (int) $digits[$i] * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return (10 - ($sum % 10)) % 10 === $check;
    }
}
