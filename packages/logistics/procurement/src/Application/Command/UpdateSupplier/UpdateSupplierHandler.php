<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\UpdateSupplier;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Exception\ProcurementException;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Actualiza los datos editables de un proveedor y publica el hecho al outbox.
 *
 * @implements CommandHandler<UpdateSupplier>
 */
final readonly class UpdateSupplierHandler implements CommandHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof UpdateSupplier);

        $supplier = $this->suppliers->findById(SupplierId::fromString($command->supplierId));
        if ($supplier === null) {
            throw ProcurementException::because('El proveedor no existe.');
        }

        $supplier->updateDetails(
            $command->legalName,
            $command->country,
            $command->currency,
            $command->defaultIncoterm,
            ContactInfo::of($command->contactName, $command->email, $command->phone),
        );

        $this->suppliers->save($supplier);

        $this->recordEvents->record($supplier->releaseEvents(), 'procurement.supplier');
    }
}
