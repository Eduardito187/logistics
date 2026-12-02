<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RegisterProductBarcode;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\ProductBarcodeRepository;
use Logistics\Warehouse\Domain\Model\ProductBarcode;

/**
 * Registra o actualiza el mapeo código de barras → SKU y publica los eventos al outbox.
 *
 * Es un upsert por la clave natural (el código normalizado): si el código ya existe, reapunta su SKU
 * (ProductBarcodeReassigned); si no, lo da de alta (ProductBarcodeRegistered). Reapuntar al mismo SKU no
 * produce evento (idempotente). La unicidad real del código la garantiza el índice único del repositorio.
 *
 * @implements CommandHandler<RegisterProductBarcode>
 */
final readonly class RegisterProductBarcodeHandler implements CommandHandler
{
    public function __construct(
        private ProductBarcodeRepository $barcodes,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RegisterProductBarcode);

        $barcode = ProductBarcode::normalizeBarcode($command->barcode);
        $existing = $this->barcodes->findByBarcode($barcode);

        if ($existing === null) {
            $mapping = ProductBarcode::register(
                $this->barcodes->nextIdentity(),
                $barcode,
                $command->sku,
                $command->nodeId,
            );
            $this->barcodes->save($mapping);
            $this->recordEvents->record($mapping->releaseEvents(), 'warehouse.product_barcode');

            return;
        }

        // Ya existe: reapunta su SKU. Si es el mismo, reassignTo lanza y no se toca nada (idempotente).
        if (trim($command->sku) === $existing->sku()) {
            return;
        }

        $existing->reassignTo($command->sku);
        $this->barcodes->save($existing);
        $this->recordEvents->record($existing->releaseEvents(), 'warehouse.product_barcode');
    }
}
