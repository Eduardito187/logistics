<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Warehouse\Application\Command\TransferStock\TransferStock;
use Logistics\Warehouse\Application\Command\TransferStock\TransferStockHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\StockTransferRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\StockTransfer;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\StockTransferId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

// warehouseHandlerClock(), warehouseHandlerOutbox(), warehouseCapacityChecker(),
// warehouseLocationRepoReturning() y warehouseActiveLocation() viven en otros archivos del proceso Pest.

const XFER_ORIGIN = '0190a0b0-0000-7000-8000-00000000f001';
const XFER_DEST = '0190a0b0-0000-7000-8000-00000000f002';
const XFER_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

/**
 * Repo de inventario para transferencias: resuelve el stock por id de ubicación (origen/destino) y captura
 * saves y movimientos.
 *
 * @param  array<string, LocationStock>                                               $byLocation
 * @return LocationStockRepository&object{saves: int, movements: list<StockMovement>}
 */
function xferStockRepo(array $byLocation): LocationStockRepository
{
    return new class($byLocation) implements LocationStockRepository
    {
        public int $saves = 0;

        /** @var list<StockMovement> */
        public array $movements = [];

        /**
         * @param array<string, LocationStock> $byLocation
         */
        public function __construct(private array $byLocation) {}

        public function nextIdentity(): LocationStockId
        {
            return LocationStockId::generate();
        }

        public function save(LocationStock $stock): void
        {
            $this->saves++;
        }

        public function findById(LocationStockId $id): ?LocationStock
        {
            return null;
        }

        public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock
        {
            return $this->byLocation[$locationId->toString()] ?? null;
        }

        public function findByLocationSkuLotSerial(WarehouseLocationId $locationId, string $sku, ?string $lot, ?string $serial): ?LocationStock
        {
            return $this->byLocation[$locationId->toString()] ?? null;
        }

        public function appendMovement(StockMovement $movement): void
        {
            $this->movements[] = $movement;
        }
    };
}

/**
 * Repo de transferencias en memoria: `existsByRef` configurable (idempotencia) y captura de guardados.
 *
 * @return StockTransferRepository&object{saved: list<StockTransfer>}
 */
function xferTransferRepo(bool $exists = false): StockTransferRepository
{
    return new class($exists) implements StockTransferRepository
    {
        /** @var list<StockTransfer> */
        public array $saved = [];

        public function __construct(private bool $exists) {}

        public function nextIdentity(): StockTransferId
        {
            return StockTransferId::generate();
        }

        public function save(StockTransfer $transfer): void
        {
            $this->saved[] = $transfer;
        }

        public function existsByRef(string $transferRef): bool
        {
            return $this->exists;
        }
    };
}

function xferStock(string $locationId, int $quantity): LocationStock
{
    $stock = LocationStock::locate(
        LocationStockId::generate(),
        WarehouseLocationId::fromString($locationId),
        XFER_NODE,
        'SKU-1',
        $quantity,
    );
    $stock->releaseEvents();

    return $stock;
}

function xferHandler(LocationStockRepository $stock, StockTransferRepository $transfers): TransferStockHandler
{
    return new TransferStockHandler(
        $stock,
        warehouseLocationRepoReturning(warehouseActiveLocation()),
        $transfers,
        warehouseCapacityChecker(),
        new RecordDomainEvents(warehouseHandlerOutbox(), warehouseHandlerClock()),
        warehouseHandlerClock(),
    );
}

it('transfiere stock: baja el origen, sube el destino y asienta doble movimiento correlacionado', function (): void {
    $origin = xferStock(XFER_ORIGIN, 10);
    $destination = xferStock(XFER_DEST, 2);
    $repo = xferStockRepo([XFER_ORIGIN => $origin, XFER_DEST => $destination]);
    $transfers = xferTransferRepo();

    xferHandler($repo, $transfers)->handle(new TransferStock(XFER_ORIGIN, XFER_DEST, 'SKU-1', 3, 'XFER-1'));

    expect($origin->quantity())->toBe(7)
        ->and($destination->quantity())->toBe(5)
        ->and($repo->saves)->toBe(2)
        ->and($repo->movements)->toHaveCount(2)
        ->and($repo->movements[0]->delta)->toBe(-3)
        ->and($repo->movements[0]->reason)->toBe('transfer_out')
        ->and($repo->movements[0]->ref)->toBe('XFER-1')
        ->and($repo->movements[1]->delta)->toBe(3)
        ->and($repo->movements[1]->reason)->toBe('transfer_in')
        ->and($transfers->saved)->toHaveCount(1)
        ->and($transfers->saved[0]->transferRef())->toBe('XFER-1');
});

it('ubica el destino por primera vez cuando no tenía el SKU', function (): void {
    $origin = xferStock(XFER_ORIGIN, 10);
    $repo = xferStockRepo([XFER_ORIGIN => $origin]); // destino sin stock previo
    $transfers = xferTransferRepo();

    xferHandler($repo, $transfers)->handle(new TransferStock(XFER_ORIGIN, XFER_DEST, 'SKU-1', 4, 'XFER-2'));

    expect($origin->quantity())->toBe(6)
        ->and($repo->saves)->toBe(2)
        ->and($repo->movements[1]->delta)->toBe(4)
        ->and($repo->movements[1]->reason)->toBe('transfer_in');
});

it('es idempotente: un transfer_ref ya procesado es un no-op', function (): void {
    $origin = xferStock(XFER_ORIGIN, 10);
    $repo = xferStockRepo([XFER_ORIGIN => $origin]);
    $transfers = xferTransferRepo(exists: true);

    xferHandler($repo, $transfers)->handle(new TransferStock(XFER_ORIGIN, XFER_DEST, 'SKU-1', 3, 'XFER-1'));

    expect($origin->quantity())->toBe(10)
        ->and($repo->saves)->toBe(0)
        ->and($transfers->saved)->toHaveCount(0);
});

it('rechaza transferir más que el disponible del origen', function (): void {
    $origin = xferStock(XFER_ORIGIN, 10);
    $origin->reserve(8); // disponible = 2
    $origin->releaseEvents();
    $repo = xferStockRepo([XFER_ORIGIN => $origin]);

    expect(fn () => xferHandler($repo, xferTransferRepo())
        ->handle(new TransferStock(XFER_ORIGIN, XFER_DEST, 'SKU-1', 3, 'XFER-3')))
        ->toThrow(WarehouseException::class);
});

it('rechaza transferir a la misma ubicación', function (): void {
    $repo = xferStockRepo([XFER_ORIGIN => xferStock(XFER_ORIGIN, 10)]);

    expect(fn () => xferHandler($repo, xferTransferRepo())
        ->handle(new TransferStock(XFER_ORIGIN, XFER_ORIGIN, 'SKU-1', 1, 'XFER-4')))
        ->toThrow(WarehouseException::class);
});
