<?php

declare(strict_types=1);

use Logistics\Execution\Application\Command\CreateFailureReason\CreateFailureReason;
use Logistics\Execution\Application\Command\ResolveDeliveryFailure\ResolveDeliveryFailure;
use Logistics\Execution\Application\Query\GetDeliveryState\GetDeliveryState;
use Logistics\Execution\Application\Query\ListActiveFailureReasons\ListActiveFailureReasons;
use Logistics\Execution\Application\ReadModel\DeliveryView;
use Logistics\Execution\Application\ReadModel\FailureReasonView;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

beforeEach(function (): void {
    FailureReasonRecord::query()->delete();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('crea un motivo con resoluciones configuradas y las devuelve en el catálogo', function (): void {
    app(CommandBus::class)->dispatch(new CreateFailureReason(
        label: 'Customer absent',
        code: 'CUSTOMER_ABSENT',
        allowedResolutions: ['RESCHEDULED', 'RETRY_TODAY'],
        defaultResolution: 'RESCHEDULED',
    ));

    /** @var list<FailureReasonView> $active */
    $active = app(QueryBus::class)->ask(new ListActiveFailureReasons);

    expect($active)->toHaveCount(1)
        ->and($active[0]->allowedResolutions)->toBe(['RESCHEDULED', 'RETRY_TODAY'])
        ->and($active[0]->defaultResolution)->toBe('RESCHEDULED');
});

it('persiste y reconstituye las resoluciones desde la base', function (): void {
    app(CommandBus::class)->dispatch(new CreateFailureReason(
        label: 'Wrong address',
        code: 'WRONG_ADDRESS',
        allowedResolutions: ['RESCHEDULED', 'RETURN_TO_WAREHOUSE'],
        defaultResolution: 'RETURN_TO_WAREHOUSE',
    ));

    $record = FailureReasonRecord::query()->where('code', 'WRONG_ADDRESS')->firstOrFail();

    expect($record->allowed_resolutions)->toBe(['RESCHEDULED', 'RETURN_TO_WAREHOUSE'])
        ->and($record->default_resolution)->toBe('RETURN_TO_WAREHOUSE');
});

it('resuelve una entrega fallida con RESCHEDULED y persiste la resolución', function (): void {
    $delivery = DeliveryRecord::factory()->failed()->create();

    app(CommandBus::class)->dispatch(new ResolveDeliveryFailure(
        shipmentId: $delivery->shipment_id,
        resolution: 'RESCHEDULED',
        targetDate: '2026-12-05',
        resolvedBy: 'admin-1',
    ));

    $delivery->refresh();
    expect($delivery->failure_resolution)->toBe('RESCHEDULED')
        ->and($delivery->failure_resolved_by)->toBe('admin-1')
        ->and($delivery->failure_resolution_target_date)->toBe('2026-12-05');
});

it('resuelve con RETRY_TODAY sin target_date', function (): void {
    $delivery = DeliveryRecord::factory()->failed()->create();

    app(CommandBus::class)->dispatch(new ResolveDeliveryFailure(
        shipmentId: $delivery->shipment_id,
        resolution: 'RETRY_TODAY',
    ));

    $delivery->refresh();
    expect($delivery->failure_resolution)->toBe('RETRY_TODAY')
        ->and($delivery->failure_resolution_target_date)->toBeNull();
});

it('rechaza resolución en entrega no fallida', function (): void {
    $delivery = DeliveryRecord::factory()->create();

    expect(fn () => app(CommandBus::class)->dispatch(new ResolveDeliveryFailure(
        shipmentId: $delivery->shipment_id,
        resolution: 'RETRY_TODAY',
    )))->toThrow(ExecutionException::class, 'solo una entrega fallida');
});

it('incluye la resolución en DeliveryView.toArray()', function (): void {
    $delivery = DeliveryRecord::factory()->failed()->create();

    app(CommandBus::class)->dispatch(new ResolveDeliveryFailure(
        shipmentId: $delivery->shipment_id,
        resolution: 'RETURN_TO_WAREHOUSE',
    ));

    /** @var DeliveryView|null $view */
    $view = app(QueryBus::class)->ask(new GetDeliveryState($delivery->shipment_id));

    expect($view)->not->toBeNull()
        ->and($view->failureResolution)->toBe('RETURN_TO_WAREHOUSE')
        ->and($view->toArray()['failure_resolution'])->toBe('RETURN_TO_WAREHOUSE');
});
