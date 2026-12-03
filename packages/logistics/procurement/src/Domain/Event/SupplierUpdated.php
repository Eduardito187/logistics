<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se actualizaron los datos editables de un proveedor (el NIT no cambia).
 */
final readonly class SupplierUpdated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $legalName,
        public string $country,
        public string $currency,
        public string $defaultIncoterm,
        public string $contactName,
        public string $email,
        public ?string $phone,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'procurement.supplier_updated';
    }

    public function payload(): array
    {
        return [
            'legal_name' => $this->legalName,
            'country' => $this->country,
            'currency' => $this->currency,
            'default_incoterm' => $this->defaultIncoterm,
            'contact_name' => $this->contactName,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }
}
