<?php

declare(strict_types=1);

namespace Commerce\Accounts\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se fijaron (o actualizaron) las condiciones comerciales B2B de una cuenta de empresa: segmento, término
 * de pago y modalidad de transporte por defecto. Lo consumen aguas abajo la dedicación de camión (OLA 1.2)
 * y la elección de modalidad por pedido (OLA 4.2).
 */
final readonly class BusinessTermsSet extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $segment,
        public string $paymentTerm,
        public string $defaultTransportMode,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'accounts.business_terms_set';
    }

    public function payload(): array
    {
        return [
            'segment' => $this->segment,
            'payment_term' => $this->paymentTerm,
            'default_transport_mode' => $this->defaultTransportMode,
        ];
    }
}
