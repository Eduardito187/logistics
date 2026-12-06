<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\ValueObject;

use Logistics\Treasury\Domain\Exception\TreasuryException;

/**
 * Monto monetario: cantidad entera en centavos + moneda. Propio del contexto (análogo al Money de
 * carriers; NO depende de carriers por composer, para mantener treasury extraíble a microservicio).
 *
 * Se guarda en centavos (entero) para que las sumas y comparaciones de cobros sean exactas, sin los
 * errores de redondeo del punto flotante. Solo se combinan montos de la misma moneda.
 */
final readonly class Money
{
    private function __construct(
        public int $cents,
        public string $currency,
    ) {}

    /**
     * @param int    $cents    cantidad en centavos (>= 0)
     * @param string $currency código de moneda, p. ej. "BOB" o "USD"
     */
    public static function of(int $cents, string $currency): self
    {
        if ($cents < 0) {
            throw TreasuryException::because("El monto no puede ser negativo: {$cents}.");
        }

        return new self($cents, self::normalizeCurrency($currency));
    }

    /**
     * Monto cero en la moneda dada (caja recién abierta).
     */
    public static function zero(string $currency): self
    {
        return new self(0, self::normalizeCurrency($currency));
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->cents + $other->cents, $this->currency);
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

    private static function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw TreasuryException::because('La moneda debe ser un código ISO-3 (p. ej. BOB).');
        }

        return $currency;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw TreasuryException::because(
                "No se pueden operar montos de distinta moneda: {$this->currency} vs {$other->currency}.",
            );
        }
    }
}
