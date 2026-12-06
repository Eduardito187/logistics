<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ActivateSupplier;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Activa (o reactiva) a un proveedor y publica el hecho al outbox.
 *
 * @implements CommandHandler<ActivateSupplier>
 */
final readonly class ActivateSupplierHandler implements CommandHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ActivateSupplier);

        $supplier = $this->suppliers->findById(SupplierId::fromString($command->supplierId));
        if ($supplier === null) {
            throw ProcurementException::because('El proveedor no existe.');
        }

        $supplier->activate();

        $this->suppliers->save($supplier);

        $this->recordEvents->record($supplier->releaseEvents(), 'procurement.supplier');
    }
}
