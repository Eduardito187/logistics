<?php

declare(strict_types=1);

use App\Support\Cockpit\AttentionQueues;
use App\Support\Cockpit\CarrierHome;
use App\Support\Cockpit\DriverHome;
use App\Support\Cockpit\OrderHub;
use App\Support\Cockpit\PickerHome;
use App\Support\Cockpit\ProductHub;
use App\Support\Cockpit\SettlementsBoard;
use App\Support\Cockpit\StockReconciliationBoard;
use App\Support\Cockpit\StoreHome;
use Illuminate\Support\Facades\Cache;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Agregadores de lectura del cockpit (hubs/home de cada frente): son TOLERANTES — con datos ausentes
 * devuelven una estructura primitiva vacía/por defecto, nunca lanzan. Se valida ese camino base.
 */
function anId(): string
{
    return Uuid::generate()->value;
}

it('OrderHub.overview devuelve la estructura del pedido aunque no exista', function (): void {
    $out = app(OrderHub::class)->overview(anId());

    expect($out)->toBeArray()->toHaveKeys(['order', 'code', 'payment', 'shipments'])
        ->and($out['shipments'])->toBeArray();
});

it('ProductHub.overview es tolerante a un producto inexistente', function (): void {
    expect(app(ProductHub::class)->overview(anId()))->toBeArray();
});

it('DriverHome.overview da el día del chofer aunque no tenga tripulación', function (): void {
    $out = app(DriverHome::class)->overview(anId());

    expect($out)->toBeArray()->toHaveKeys(['driver_name', 'vehicle_plate', 'helpers', 'has_crew', 'route'])
        ->and($out['has_crew'])->toBeFalse();
});

it('PickerHome.overview es tolerante sin pedidos por preparar', function (): void {
    expect(app(PickerHome::class)->overview())->toBeArray();
});

it('StoreHome.overview es tolerante a un nodo inexistente', function (): void {
    expect(app(StoreHome::class)->overview(anId()))->toBeArray();
});

it('CarrierHome.overview es tolerante sin asignaciones', function (): void {
    expect(app(CarrierHome::class)->overview())->toBeArray();
});

it('AttentionQueues.all es tolerante sin pendientes', function (): void {
    expect(app(AttentionQueues::class)->all())->toBeArray();
});

it('SettlementsBoard.overview es tolerante sin liquidaciones', function (): void {
    expect(app(SettlementsBoard::class)->overview())->toBeArray();
});

it('StockReconciliationBoard.overview es tolerante con o sin nodo', function (): void {
    expect(app(StockReconciliationBoard::class)->overview(null))->toBeArray()
        ->and(app(StockReconciliationBoard::class)->overview(anId()))->toBeArray();
});

it('StockReconciliationBoard cachea la reconciliación por nodo (forma primitiva)', function (): void {
    $id = anId();
    $board = app(StockReconciliationBoard::class);

    $first = $board->overview($id);

    // Se cachea la forma primitiva (array) por nodo; la segunda lectura sale del caché idéntica.
    expect(Cache::has('cockpit:stock-reconciliation:'.$id))->toBeTrue()
        ->and($board->overview($id))->toBe($first);

    // Sin nodo no se consulta ni se cachea.
    expect($board->overview(null)['has_node'])->toBeFalse()
        ->and(Cache::has('cockpit:stock-reconciliation:'))->toBeFalse();
});
