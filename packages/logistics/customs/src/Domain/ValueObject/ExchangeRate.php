<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Tipo de cambio aplicado a la importación (I-011): convierte un importe de la moneda de origen (p. ej. USD)
 * a la moneda de la entrada / nacional (BOB). La tasa se guarda en MICROS enteros (tasa × 1.000.000) para NO
 * usar float en el almacenamiento ni perder precisión: 6,96 BOB/USD = `6_960_000` micros.
 *
 * Value object inmutable y PURO (sin Laravel). La conversión opera en centavos enteros.
 */
final readonly class ExchangeRate
{
    /** Escala de la tasa (micros): tasa × 1.000.000. */
    public const SCALE = 1_000_000;

    private function __construct(
        public string $fromCurrency,
        public string $toCurrency,
        public int $rateMicros,
    ) {}

    public static function of(string $fromCurrency, string $toCurrency, int $rateMicros): self
    {
        $from = self::normalizeCurrency($fromCurrency);
        $to = self::normalizeCurrency($toCurrency);
        if ($rateMicros <= 0) {
            throw CustomsException::because('El tipo de cambio debe ser mayor a cero.');
        }

        return new self($from, $to, $rateMicros);
    }

    /**
     * Convierte un importe en centavos de `fromCurrency` a centavos de `toCurrency` (redondeo medio arriba).
     */
    public function convertCents(int $amountCents): int
    {
        return (int) round($amountCents * $this->rateMicros / self::SCALE);
    }

    /**
     * Tasa como fracción decimal legible (para UI/serialización). No se usa en cálculos (ahí van los micros).
     */
    public function rate(): float
    {
        return $this->rateMicros / self::SCALE;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw CustomsException::because('La moneda del tipo de cambio debe ser un código ISO-3 (p. ej. USD).');
        }

        return $currency;
    }

    /**
     * @param array{from_currency: string, to_currency: string, rate_micros: int} $data
     */
    public static function fromArray(array $data): self
    {
        return self::of(
            (string) $data['from_currency'],
            (string) $data['to_currency'],
            (int) $data['rate_micros'],
        );
    }

    /**
     * @return array{from_currency: string, to_currency: string, rate_micros: int}
     */
    public function toArray(): array
    {
        return [
            'from_currency' => $this->fromCurrency,
            'to_currency' => $this->toCurrency,
            'rate_micros' => $this->rateMicros,
        ];
    }
}
