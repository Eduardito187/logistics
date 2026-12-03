<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se suspendió a un proveedor.
 */
final readonly class SupplierSuspended extends BaseDomainEvent
{
    public function eventName(): string
    {
        return 'procurement.supplier_suspended';
    }

    public function payload(): array
    {
        return [];
    }
}
