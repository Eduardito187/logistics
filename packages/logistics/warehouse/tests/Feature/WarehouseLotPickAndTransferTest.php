<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPickHandler;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservations;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservationsHandler;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePickHandler;
use Logistics\Warehouse\Application\Command\TransferStock\TransferStock;
use Logistics\Warehouse\Application\Command\TransferStock\TransferStockHandler;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\BinCapacityReader;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Service\BinCapacityGuard;
use Logistics\Warehouse\Domain\ValueObject\BinLoad;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentLocationStockRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentPickReservationRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentStockTransferRepository;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository\EloquentWarehouseLocationRepository;

// Fecha de vencimiento del lote más próximo (LOT-A), reutilizada en los escenarios FEFO.
const WLT_LOT_EXPIRY_EARLY = '2027-01-01';

/**
 * Núcleo de escritura del WMS contra PostgreSQL real (base logistics_test): dimensión de lote + FEFO
 * (W-003/W-087), reservas identificables con idempotencia y expiración (W-002/W-088/W-021) y transferencia
 * de stock con doble asiento e idempotencia (W-004/W-089). Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    // Sin preparación común: solo se usa el encadenamiento ->skip() para saltar sin PostgreSQL.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function wltOutbox(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $messages = [];

        public function append(OutboxMessage $message): void
        {
            $this->messages[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void
        {
            // Doble de test: este escenario no ejercita el guardado del outbox; no-op a propósito.
        }
    };
}

function wltClock(string $now = '2026-12-01T12:00:00+00:00'): Clock
{
    return new class($now) implements Clock
    {
        public function __construct(private string $now) {}

        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable($this->now);
        }
    };
}

/**
 * Verificador de capacidad sin catálogo (perfil normal sin dimensiones → nunca bloquea en este test).
 */
function wltCapacityChecker(): BinCapacityChecker
{
    $profiles = new class implements SkuProfileProvider
    {
        public function profileFor(string $sku, ?string $nodeId = null): SkuProfile
        {
            return SkuProfile::normal();
        }
    };

    $reader = new class implements BinCapacityReader
    {
        public function loadFor(string $locationId): BinLoad
        {
            return new BinLoad(null, null, 0.0, 0.0);
        }
    };

    return new BinCapacityChecker($reader, $profiles, new BinCapacityGuard);
}

function wltLocation(string $node, string $code): string
{
    $id = Str::uuid()->toString();
    DB::table('warehouse_locations')->insert([
        'id' => $id,
        'node_id' => $node,
        'code' => $code,
        'zone' => 'A',
        'active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function wltInventory(string $node, string $locationId, string $sku, int $qty, ?string $lot = null, ?string $expiresAt = null): string
{
    $id = Str::uuid()->toString();
    DB::table('warehouse_location_inventory')->insert([
        'id' => $id,
        'location_id' => $locationId,
        'node_id' => $node,
        'sku' => $sku,
        'lot' => $lot,
        'serial' => null,
        'expires_at' => $expiresAt,
        'quantity' => $qty,
        'reserved' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('ordena el plan de picking por FEFO: el lote que vence antes, primero', function (): void {
    $node = Str::uuid()->toString();
    $loc = wltLocation($node, 'FEFO-01');
    $sku = 'SKU-'.Str::upper(Str::random(6));

    wltInventory($node, $loc, $sku, 5, 'LOT-B', '2027-03-01');
    wltInventory($node, $loc, $sku, 5, 'LOT-A', WLT_LOT_EXPIRY_EARLY);
    wltInventory($node, $loc, $sku, 5, null, null); // sin lote → al final

    $plan = (new EloquentWarehouseQueryStore)->pickPlanForSku($sku, $node);

    expect($plan)->toHaveCount(3)
        ->and($plan[0]['lot'])->toBe('LOT-A')
        ->and($plan[0]['expires_at'])->toBe(WLT_LOT_EXPIRY_EARLY)
        ->and($plan[1]['lot'])->toBe('LOT-B')
        ->and($plan[2]['lot'])->toBeNull();
});

it('admite dos lotes del mismo SKU en el mismo bin (clave natural con lote)', function (): void {
    $node = Str::uuid()->toString();
    $loc = wltLocation($node, 'LOT-01');
    $sku = 'SKU-'.Str::upper(Str::random(6));

    wltInventory($node, $loc, $sku, 3, 'LOT-1', WLT_LOT_EXPIRY_EARLY);
    wltInventory($node, $loc, $sku, 4, 'LOT-2', '2027-02-01');

    $count = DB::table('warehouse_location_inventory')->where('location_id', $loc)->where('sku', $sku)->count();
    expect($count)->toBe(2);
});

it('reserva identificable y confirma contra la DB: mueve reserved, el saldo y el ledger', function (): void {
    $node = Str::uuid()->toString();
    $loc = wltLocation($node, 'PICK-01');
    $sku = 'SKU-'.Str::upper(Str::random(6));
    wltInventory($node, $loc, $sku, 10, null, null);

    $stockRepo = new EloquentLocationStockRepository;
    $reservations = new EloquentPickReservationRepository;
    $clock = wltClock();

    (new ReservePickHandler($stockRepo, $reservations, new RecordDomainEvents(wltOutbox(), $clock), $clock))
        ->handle(new ReservePick($loc, $sku, 4, pickRef: 'PICK-DB-1', orderRef: 'ORD-1'));

    expect((int) DB::table('warehouse_location_inventory')->where('location_id', $loc)->where('sku', $sku)->value('reserved'))->toBe(4)
        ->and(DB::table('warehouse_pick_reservations')->where('pick_ref', 'PICK-DB-1')->value('status'))->toBe('active');

    // Reintento idempotente: no duplica la reserva ni sobre-reserva.
    (new ReservePickHandler($stockRepo, $reservations, new RecordDomainEvents(wltOutbox(), $clock), $clock))
        ->handle(new ReservePick($loc, $sku, 4, pickRef: 'PICK-DB-1'));
    expect((int) DB::table('warehouse_location_inventory')->where('location_id', $loc)->where('sku', $sku)->value('reserved'))->toBe(4)
        ->and(DB::table('warehouse_pick_reservations')->where('pick_ref', 'PICK-DB-1')->count())->toBe(1);

    (new ConfirmPickHandler($stockRepo, $reservations, new RecordDomainEvents(wltOutbox(), $clock), $clock))
        ->handle(new ConfirmPick($loc, $sku, 4, pickRef: 'PICK-DB-1'));

    $row = DB::table('warehouse_location_inventory')->where('location_id', $loc)->where('sku', $sku)->first();
    expect((int) $row->quantity)->toBe(6)
        ->and((int) $row->reserved)->toBe(0)
        ->and(DB::table('warehouse_pick_reservations')->where('pick_ref', 'PICK-DB-1')->value('status'))->toBe('confirmed');

    $movement = DB::table('warehouse_stock_movements')->where('ref', 'PICK-DB-1')->where('reason', 'pick')->first();
    expect($movement)->not->toBeNull()
        ->and((int) $movement->delta)->toBe(-4);
});

it('expira las reservas vencidas y repone el disponible', function (): void {
    $node = Str::uuid()->toString();
    $loc = wltLocation($node, 'EXP-01');
    $sku = 'SKU-'.Str::upper(Str::random(6));
    $stockId = wltInventory($node, $loc, $sku, 10, null, null);
    DB::table('warehouse_location_inventory')->where('id', $stockId)->update(['reserved' => 4]);

    // Reserva activa YA vencida (expires_at en el pasado respecto al clock del handler).
    DB::table('warehouse_pick_reservations')->insert([
        'id' => Str::uuid()->toString(),
        'node_id' => $node,
        'location_id' => $loc,
        'location_stock_id' => $stockId,
        'sku' => $sku,
        'qty' => 4,
        'pick_ref' => 'PICK-EXP-1',
        'status' => 'active',
        'expires_at' => '2026-11-01 00:00:00+00',
        'created_at' => '2026-11-01 00:00:00+00',
    ]);

    $clock = wltClock('2026-12-01T12:00:00+00:00');
    (new ReleaseExpiredPickReservationsHandler(
        new EloquentPickReservationRepository,
        new EloquentLocationStockRepository,
        new RecordDomainEvents(wltOutbox(), $clock),
        $clock,
    ))->handle(new ReleaseExpiredPickReservations(50));

    expect((int) DB::table('warehouse_location_inventory')->where('id', $stockId)->value('reserved'))->toBe(0)
        ->and(DB::table('warehouse_pick_reservations')->where('pick_ref', 'PICK-EXP-1')->value('status'))->toBe('expired');
});

it('transfiere stock inter-bin con doble asiento e idempotencia', function (): void {
    $node = Str::uuid()->toString();
    $origin = wltLocation($node, 'ORI-01');
    $destination = wltLocation($node, 'DST-01');
    $sku = 'SKU-'.Str::upper(Str::random(6));
    wltInventory($node, $origin, $sku, 10, null, null);

    $handler = new TransferStockHandler(
        new EloquentLocationStockRepository,
        new EloquentWarehouseLocationRepository,
        new EloquentStockTransferRepository,
        wltCapacityChecker(),
        new RecordDomainEvents(wltOutbox(), wltClock()),
        wltClock(),
    );

    $handler->handle(new TransferStock($origin, $destination, $sku, 3, 'XFER-DB-1'));

    expect((int) DB::table('warehouse_location_inventory')->where('location_id', $origin)->where('sku', $sku)->value('quantity'))->toBe(7)
        ->and((int) DB::table('warehouse_location_inventory')->where('location_id', $destination)->where('sku', $sku)->value('quantity'))->toBe(3)
        ->and(DB::table('warehouse_stock_movements')->where('ref', 'XFER-DB-1')->count())->toBe(2)
        ->and(DB::table('warehouse_stock_transfers')->where('transfer_ref', 'XFER-DB-1')->count())->toBe(1);

    // Reintento idempotente: no vuelve a mover stock.
    $handler->handle(new TransferStock($origin, $destination, $sku, 3, 'XFER-DB-1'));
    expect((int) DB::table('warehouse_location_inventory')->where('location_id', $origin)->where('sku', $sku)->value('quantity'))->toBe(7)
        ->and(DB::table('warehouse_stock_movements')->where('ref', 'XFER-DB-1')->count())->toBe(2);
});
