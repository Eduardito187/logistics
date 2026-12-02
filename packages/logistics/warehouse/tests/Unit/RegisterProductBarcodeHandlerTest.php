<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcodeHandler;
use Logistics\Warehouse\Domain\Contract\ProductBarcodeRepository;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;

// warehouseHandlerOutbox() y warehouseHandlerClock() viven en CreateLocationHandlerTest (mismo proceso Pest).

/**
 * Repo en memoria del mapeo código de barras → SKU.
 */
function warehouseBarcodeRepo(?ProductBarcode $existing = null): ProductBarcodeRepository
{
    return new class($existing) implements ProductBarcodeRepository
    {
        public int $saves = 0;

        public function __construct(private ?ProductBarcode $existing) {}

        public function nextIdentity(): ProductBarcodeId
        {
            return ProductBarcodeId::generate();
        }

        public function save(ProductBarcode $barcode): void
        {
            $this->saves++;
        }

        public function findByBarcode(string $barcode): ?ProductBarcode
        {
            return $this->existing;
        }
    };
}

it('registra un código nuevo, lo guarda y publica ProductBarcodeRegistered', function (): void {
    $repo = warehouseBarcodeRepo(null);
    $outbox = warehouseHandlerOutbox();
    $handler = new RegisterProductBarcodeHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new RegisterProductBarcode('7501234567890', 'SKU-1'));

    expect($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.product_barcode_registered');
});

it('reapunta un código existente a otro SKU y publica ProductBarcodeReassigned', function (): void {
    $existing = ProductBarcode::register(ProductBarcodeId::generate(), '7501234567890', 'SKU-1');
    $existing->releaseEvents();
    $repo = warehouseBarcodeRepo($existing);
    $outbox = warehouseHandlerOutbox();
    $handler = new RegisterProductBarcodeHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new RegisterProductBarcode('7501234567890', 'SKU-2'));

    expect($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.product_barcode_reassigned');
});

it('es idempotente al registrar el mismo código y SKU (no guarda ni publica)', function (): void {
    $existing = ProductBarcode::register(ProductBarcodeId::generate(), '7501234567890', 'SKU-1');
    $existing->releaseEvents();
    $repo = warehouseBarcodeRepo($existing);
    $outbox = warehouseHandlerOutbox();
    $handler = new RegisterProductBarcodeHandler($repo, new RecordDomainEvents($outbox, warehouseHandlerClock()));

    $handler->handle(new RegisterProductBarcode('7501234567890', 'SKU-1'));

    expect($repo->saves)->toBe(0)
        ->and($outbox->messages)->toBe([]);
});
