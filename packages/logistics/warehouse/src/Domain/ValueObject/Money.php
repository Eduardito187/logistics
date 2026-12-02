<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Importe monetario en CENTAVOS ENTEROS (nunca float: evita el error de redondeo del binario). Guarda la
 * moneda (ISO 4217, 3 letras) para no sumar peras con manzanas. Value object inmutable.
 *
 * La valorización fraccional (5.2) multiplica un valor base por un factor expresado en puntos básicos,
 * siempre con aritmética entera: así el cálculo es determinista y reproducible en la liquidación de bodega.
 */
final readonly class Money
{
    private function __construct(
        public int $cents,
        public string $currency,
    ) {}

    /**
     * Crea un importe. Los centavos no pueden ser negativos (un valor de activo nunca es negativo) y la
     * moneda es un código ISO 4217 de 3 letras.
     */
    public static function of(int $cents, string $currency = 'BOB'): self
    {
        if ($cents < 0) {
            throw WarehouseException::because("El importe no puede ser negativo: {$cents}.");
        }
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw WarehouseException::because("La moneda debe ser un código ISO 4217 de 3 letras: '{$currency}'.");
        }

        return new self($cents, $currency);
    }

    public static function zero(string $currency = 'BOB'): self
    {
        return self::of(0, $currency);
    }

    /**
     * Suma dos importes de la MISMA moneda. Mezclar monedas es un error de negocio.
     */
    public function add(self $other): self
    {
        if ($this->currency !== $other->currency) {
            throw WarehouseException::because(
                "No se pueden sumar importes de distinta moneda ({$this->currency} vs {$other->currency}).",
            );
        }

        return new self($this->cents + $other->cents, $this->currency);
    }

    /**
     * Aplica un factor en puntos básicos (10000 = 1.0) con división entera: redondea hacia abajo. Un factor
     * de 5000 sobre 100.00 da 50.00. Negativo no tiene sentido para una valorización.
     */
    public function multiplyByBasisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0) {
            throw WarehouseException::because("El factor en puntos básicos no puede ser negativo: {$basisPoints}.");
        }

        return new self(intdiv($this->cents * $basisPoints, 10000), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents && $this->currency === $other->currency;
    }

    /**
     * @return array{cents: int, currency: string}
     */
    public function toArray(): array
    {
        return ['cents' => $this->cents, 'currency' => $this->currency];
    }
}
