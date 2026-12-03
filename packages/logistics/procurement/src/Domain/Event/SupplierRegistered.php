<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se dio de alta un proveedor nuevo (arranca Active).
 */
final readonly class SupplierRegistered extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $legalName,
        public string $taxId,
        public string $country,
        public string $currency,
        public string $defaultIncoterm,
        public string $status,
        public string $contactName,
        public string $email,
        public ?string $phone,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.supplier_registered';
    }

    public function payload(): array
    {
        return [
            'legal_name' => $this->legalName,
            'tax_id' => $this->taxId,
            'country' => $this->country,
            'currency' => $this->currency,
            'default_incoterm' => $this->defaultIncoterm,
            'status' => $this->status,
            'contact_name' => $this->contactName,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }
}
