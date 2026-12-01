<?php

declare(strict_types=1);

namespace Logistics\Execution\Tests\Unit;

use DateTimeImmutable;
use Logistics\Execution\Domain\Event\DriverRouteStopSkipped;
use Logistics\Execution\Domain\Event\DriverRouteStopsReordered;
use Logistics\Execution\Domain\Event\DriverRouteStopUnskipped;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\RouteStop;
use Logistics\Execution\Domain\Model\VehicleRoute;
use Logistics\Execution\Domain\ValueObject\RouteDate;
use Logistics\Execution\Domain\ValueObject\RouteId;
use Logistics\Execution\Domain\ValueObject\RouteStopId;
use Logistics\Execution\Domain\ValueObject\RouteStopStatus;

function makeRoute(int $stopCount = 3): VehicleRoute
{
    $stops = [];
    for ($i = 1; $i <= $stopCount; $i++) {
        $stops[] = RouteStop::plan(
            RouteStopId::generate(),
            "shipment-{$i}",
            $i,
        );
    }

    return VehicleRoute::assemble(
        RouteId::generate(),
        'vehicle-1',
        RouteDate::fromString('2026-12-01'),
        $stops,
    );
}

test('skip stop marks it as Skipped and emits event', function (): void {
    $route = makeRoute();
    $route->releaseEvents();

    $route->skipStop('shipment-1', 'cerrado temporalmente', new DateTimeImmutable);

    $stop = $route->stops()[0];
    expect($stop->status())->toBe(RouteStopStatus::Skipped);

    $events = $route->releaseEvents();
    expect($events)->toHaveCount(1);
    expect($events[0])->toBeInstanceOf(DriverRouteStopSkipped::class);
    expect($events[0]->reason)->toBe('cerrado temporalmente');
});

test('skip is idempotent on already-skipped stop', function (): void {
    $route = makeRoute();
    $route->releaseEvents();

    $route->skipStop('shipment-1', null, new DateTimeImmutable);
    $route->skipStop('shipment-1', null, new DateTimeImmutable);

    expect($route->releaseEvents())->toHaveCount(1);
});

test('skip a terminal stop throws', function (): void {
    $route = makeRoute();
    $route->start(new DateTimeImmutable);
    $route->completeStop('shipment-1', new DateTimeImmutable);
    $route->releaseEvents();

    $route->skipStop('shipment-1', null, new DateTimeImmutable);
})->throws(ExecutionException::class);

test('unskip returns Skipped stop to Pending', function (): void {
    $route = makeRoute();
    $route->releaseEvents();

    $route->skipStop('shipment-2', null, new DateTimeImmutable);
    $route->unskipStop('shipment-2', new DateTimeImmutable);

    $stop = $route->stops()[1];
    expect($stop->status())->toBe(RouteStopStatus::Pending);

    $events = $route->releaseEvents();
    expect($events)->toHaveCount(2);
    expect($events[1])->toBeInstanceOf(DriverRouteStopUnskipped::class);
});

test('currentStop skips over Skipped stops', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-1', null, new DateTimeImmutable);

    $current = $route->currentStop();
    expect($current)->not->toBeNull();
    expect($current->shipmentId())->toBe('shipment-2');
});

test('remainingStops includes Skipped', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-1', null, new DateTimeImmutable);

    expect($route->remainingStops())->toHaveCount(3);
    expect($route->skippedStops())->toHaveCount(1);
});

test('complete a Skipped stop works', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-2', null, new DateTimeImmutable);
    $route->releaseEvents();

    $route->completeStop('shipment-2', new DateTimeImmutable);
    expect($route->stops()[1]->status())->toBe(RouteStopStatus::Completed);
});

test('fail a Skipped stop works', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-2', null, new DateTimeImmutable);
    $route->releaseEvents();

    $route->failStop('shipment-2', 'dirección incorrecta', new DateTimeImmutable);
    expect($route->stops()[1]->status())->toBe(RouteStopStatus::Failed);
});

test('reorder pending stops changes sequence', function (): void {
    $route = makeRoute();
    $route->releaseEvents();

    $route->reorderPendingStops(['shipment-3', 'shipment-1', 'shipment-2'], new DateTimeImmutable);

    $ids = array_map(fn (RouteStop $s) => $s->shipmentId(), $route->stops());
    expect($ids)->toBe(['shipment-3', 'shipment-1', 'shipment-2']);

    $events = $route->releaseEvents();
    expect($events)->toHaveCount(1);
    expect($events[0])->toBeInstanceOf(DriverRouteStopsReordered::class);
    expect($events[0]->newOrder)->toBe(['shipment-3', 'shipment-1', 'shipment-2']);
});

test('reorder preserves terminal stops position', function (): void {
    $route = makeRoute(4);
    $route->start(new DateTimeImmutable);
    $route->completeStop('shipment-1', new DateTimeImmutable);
    $route->failStop('shipment-2', 'cerrado', new DateTimeImmutable);
    $route->releaseEvents();

    $route->reorderPendingStops(['shipment-4', 'shipment-3'], new DateTimeImmutable);

    $ids = array_map(fn (RouteStop $s) => $s->shipmentId(), $route->stops());
    expect($ids[0])->toBe('shipment-1');
    expect($ids[1])->toBe('shipment-2');
    expect($ids[2])->toBe('shipment-4');
    expect($ids[3])->toBe('shipment-3');
});

test('reorder with wrong count throws', function (): void {
    $route = makeRoute();
    $route->reorderPendingStops(['shipment-1', 'shipment-2'], new DateTimeImmutable);
})->throws(ExecutionException::class);

test('reorder with unknown shipment throws', function (): void {
    $route = makeRoute();
    $route->reorderPendingStops(['shipment-1', 'shipment-2', 'shipment-99'], new DateTimeImmutable);
})->throws(ExecutionException::class);

test('reorder includes Skipped stops', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-2', null, new DateTimeImmutable);
    $route->releaseEvents();

    $route->reorderPendingStops(['shipment-3', 'shipment-2', 'shipment-1'], new DateTimeImmutable);

    $ids = array_map(fn (RouteStop $s) => $s->shipmentId(), $route->stops());
    expect($ids)->toBe(['shipment-3', 'shipment-2', 'shipment-1']);
    expect($route->stops()[1]->status())->toBe(RouteStopStatus::Skipped);
});

test('detach works on Skipped stop', function (): void {
    $route = makeRoute();
    $route->skipStop('shipment-2', null, new DateTimeImmutable);

    $detached = $route->detachShipment('shipment-2', new DateTimeImmutable);
    expect($detached)->toBeTrue();
    expect($route->totalStops())->toBe(2);
});
