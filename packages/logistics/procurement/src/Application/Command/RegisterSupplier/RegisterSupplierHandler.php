<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\RegisterSupplier;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Procurement\Domain\Contract\SupplierRepository;
use Logistics\Procurement\Domain\Model\Supplier;
use Logistics\Procurement\Domain\ValueObject\ContactInfo;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Construye el proveedor, lo persiste y publica sus eventos al outbox (misma transacción del CommandBus).
 *
 * @implements CommandHandler<RegisterSupplier>
 */
final readonly class RegisterSupplierHandler implements CommandHandler
{
    public function __construct(
        private SupplierRepository $suppliers,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RegisterSupplier);

        $supplier = Supplier::register(
            $this->suppliers->nextIdentity(),
            $command->legalName,
            $command->taxId,
            $command->country,
            $command->currency,
            $command->defaultIncoterm,
            ContactInfo::of($command->contactName, $command->email, $command->phone),
        );

        $this->suppliers->save($supplier);

        $this->recordEvents->record($supplier->releaseEvents(), 'procurement.supplier');
    }
}
