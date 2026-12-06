<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\ValueObject;

use Logistics\Execution\Domain\Exception\ExecutionException;

/**
 * Cobro en destino (COD) capturado en el punto de entrega: el cliente paga al recibir el pedido. Lleva el
 * medio de pago, el monto en centavos (entero, para no arrastrar errores de punto flotante) y la moneda
 * (ISO-4217 de tres letras, por defecto 'BOB').
 *
 * Es parte de la prueba de entrega: va junto al POD y dispara el evento `execution.payment_collected` que
 * tesorería/transportistas concilian aguas abajo. El monto DEBE ser positivo: un cobro de cero no es un
 * cobro (una entrega sin cobro simplemente no trae `CollectedPayment`).
 */
final readonly class CollectedPayment
{
    /** Moneda por defecto de la operación (Boliviano). */
    public const string DEFAULT_CURRENCY = 'BOB';

    private function __construct(
        public PaymentMethod $method,
        public int $amountCents,
        public string $currency,
    ) {}

    public static function of(PaymentMethod $method, int $amountCents, string $currency = self::DEFAULT_CURRENCY): self
    {
        if ($amountCents <= 0) {
            throw ExecutionException::because('el cobro en destino requiere un monto mayor a cero');
        }

        $iso = strtoupper(trim($currency));
        if ($iso === '') {
            $iso = self::DEFAULT_CURRENCY;
        }

        return new self($method, $amountCents, $iso);
    }

    /**
     * Construye desde primitivos (cuerpo del request / fila): método y moneda tolerantes a la caja.
     *
     * @param array{method?: string|null, amount_cents?: int|string|null, currency?: string|null} $data
     */
    public static function fromArray(array $data): self
    {
        $method = PaymentMethod::fromLoose((string) ($data['method'] ?? ''));
        $amount = $data['amount_cents'] ?? null;
        if (!is_int($amount) && !(is_string($amount) && $amount !== '' && ctype_digit($amount))) {
            throw ExecutionException::because('el cobro en destino requiere un monto entero en centavos');
        }

        return self::of($method, (int) $amount, (string) ($data['currency'] ?? self::DEFAULT_CURRENCY));
    }

    /**
     * Forma primitiva (para persistir o serializar). La memoria del proyecto manda cachear primitivos,
     * nunca el objeto de dominio.
     *
     * @return array{method: string, amount_cents: int, currency: string}
     */
    public function toArray(): array
    {
        return [
            'method' => $this->method->value,
            'amount_cents' => $this->amountCents,
            'currency' => $this->currency,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->method === $other->method
            && $this->amountCents === $other->amountCents
            && $this->currency === $other->currency;
    }
}
