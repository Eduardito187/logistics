<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se activó (o reactivó) a un proveedor.
 */
final readonly class SupplierActivated extends BaseDomainEvent
{
    public function eventName(): string
    {
        return 'procurement.supplier_activated';
    }

    public function payload(): array
    {
        return [];
    }
}
