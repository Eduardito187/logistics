<?php

declare(strict_types=1);

namespace Commerce\Accounts\Domain\ValueObject;

/**
 * Condiciones comerciales de un cliente B2B (empresa): segmento (mayorista/corporativo), término de pago y
 * modalidad de transporte por defecto. Es un value object inmutable que vive DENTRO del agregado Account y
 * solo tiene sentido para cuentas de tipo Company (una cuenta B2C no tiene condiciones B2B; es null).
 *
 * Fundación de OLA 4.1: deja listo lo que consumen la dedicación de camión (OLA 1.2) y la elección de
 * modalidad de transporte por pedido (OLA 4.2). Aquí NO se implementa ese flujo, solo se persiste la
 * preferencia estable de la cuenta.
 */
final readonly class BusinessTerms
{
    public function __construct(
        public BusinessSegment $segment,
        public PaymentTerm $paymentTerm,
        public TransportMode $defaultTransportMode,
    ) {}

    /**
     * Construye las condiciones a partir de sus códigos (tolerante a la caja, vía los enums).
     */
    public static function of(
        string $segment,
        string $paymentTerm,
        string $defaultTransportMode,
    ): self {
        return new self(
            BusinessSegment::fromLoose($segment),
            PaymentTerm::fromLoose($paymentTerm),
            TransportMode::fromLoose($defaultTransportMode),
        );
    }

    /**
     * Reconstituye desde su forma primitiva (columnas de la fila de la cuenta), o null si la fila no tiene
     * condiciones B2B (cuenta B2C).
     *
     * @param array{segment?: ?string, payment_term?: ?string, default_transport_mode?: ?string} $data
     */
    public static function fromArray(array $data): ?self
    {
        $segment = $data['segment'] ?? null;
        $paymentTerm = $data['payment_term'] ?? null;
        $transportMode = $data['default_transport_mode'] ?? null;
        if ($segment === null || $paymentTerm === null || $transportMode === null) {
            return null;
        }

        return self::of($segment, $paymentTerm, $transportMode);
    }

    /**
     * @return array{segment: string, payment_term: string, default_transport_mode: string}
     */
    public function toArray(): array
    {
        return [
            'segment' => $this->segment->value,
            'payment_term' => $this->paymentTerm->value,
            'default_transport_mode' => $this->defaultTransportMode->value,
        ];
    }
}
