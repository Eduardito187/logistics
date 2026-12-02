<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\ReadModel;

/**
 * Proyección MÍNIMA de una cuenta B2B tal como la necesita shipments: si es empresa y sus condiciones de
 * transporte/pago. Es el subconjunto de la cuenta de commerce (AccountView) que este contexto consume, sin
 * acoplarse a su forma completa (ver BusinessAccountReader).
 */
final readonly class BusinessAccountView
{
    public function __construct(
        public string $id,
        public bool $isBusiness,
        public ?string $segment,
        public ?string $paymentTerm,
        // Modalidad de transporte por defecto de la cuenta (own_fleet | third_party |
        // customer_pickup_own_vehicle), o null si la cuenta no es B2B / no la define.
        public ?string $defaultTransportMode,
    ) {}

    /**
     * @return array{id: string, is_business: bool, segment: ?string, payment_term: ?string, default_transport_mode: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'is_business' => $this->isBusiness,
            'segment' => $this->segment,
            'payment_term' => $this->paymentTerm,
            'default_transport_mode' => $this->defaultTransportMode,
        ];
    }
}
