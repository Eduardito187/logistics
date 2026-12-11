<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Valoración en aduana de una importación (I-012), en centavos enteros de la moneda de la entrada:
 *
 *   CIF = FOB + flete + seguro
 *
 * Es la base imponible de los tributos. Value object inmutable y PURO: el CIF es DERIVADO (se calcula en el
 * constructor) y por tanto VERIFICABLE —no se puede construir un CIF que no cuadre con sus componentes—.
 */
final readonly class CustomsValuation
{
    private function __construct(
        public string $currency,
        public int $fobCents,
        public int $freightCents,
        public int $insuranceCents,
        public int $cifCents,
    ) {}

    public static function of(string $currency, int $fobCents, int $freightCents, int $insuranceCents): self
    {
        $currency = strtoupper(trim($currency));
        if (strlen($currency) !== 3) {
            throw CustomsException::because('La moneda de la valoración debe ser un código ISO-3.');
        }
        foreach (['FOB' => $fobCents, 'flete' => $freightCents, 'seguro' => $insuranceCents] as $name => $value) {
            if ($value < 0) {
                throw CustomsException::because("El componente {$name} de la valoración no puede ser negativo.");
            }
        }

        return new self($currency, $fobCents, $freightCents, $insuranceCents, $fobCents + $freightCents + $insuranceCents);
    }

    /**
     * @return array{currency: string, fob_cents: int, freight_cents: int, insurance_cents: int, cif_cents: int}
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'fob_cents' => $this->fobCents,
            'freight_cents' => $this->freightCents,
            'insurance_cents' => $this->insuranceCents,
            'cif_cents' => $this->cifCents,
        ];
    }
}
