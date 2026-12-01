<?php

declare(strict_types=1);

namespace Logistics\Execution\Tests\Unit;

use DateTimeImmutable;
use Logistics\Execution\Domain\Event\DeliveryFailureResolved;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\Delivery;
use Logistics\Execution\Domain\ValueObject\DeliveryId;
use Logistics\Execution\Domain\ValueObject\DeviceContext;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Execution\Domain\ValueObject\GeoPoint;
use Logistics\Shared\Domain\ValueObject\FulfillmentMode;

function failedDelivery(string $shipmentId = 'ship-1'): Delivery
{
    $delivery = Delivery::open(
        DeliveryId::generate(),
        $shipmentId,
        'vehicle-1',
        FulfillmentMode::Owned,
        new DateTimeImmutable,
    );

    $delivery->recordFailed(
        'CLIENT_ABSENT',
        null,
        'unit-1',
        GeoPoint::of(-17.78, -63.18),
        DeviceContext::of('device-1', 'user-1'),
        new DateTimeImmutable,
        'key-fail-1',
    );

    $delivery->releaseEvents();

    return $delivery;
}

test('resolve failure with RESCHEDULED emits event', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(
        FailureResolution::Rescheduled,
        '2026-12-05',
        'admin-user-1',
        new DateTimeImmutable,
    );

    $events = $delivery->releaseEvents();
    expect($events)->toHaveCount(1);
    expect($events[0])->toBeInstanceOf(DeliveryFailureResolved::class);
    expect($events[0]->resolution)->toBe('RESCHEDULED');
    expect($events[0]->targetDate)->toBe('2026-12-05');
    expect($events[0]->resolvedBy)->toBe('admin-user-1');
});

test('resolve failure with RETRY_TODAY works without target_date', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(
        FailureResolution::RetryToday,
        null,
        'chofer-1',
        new DateTimeImmutable,
    );

    expect($delivery->failureResolution())->toBe(FailureResolution::RetryToday);
    expect($delivery->failureResolutionTargetDate())->toBeNull();
});

test('resolve failure with RETURN_TO_WAREHOUSE works', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(
        FailureResolution::ReturnToWarehouse,
        null,
        null,
        new DateTimeImmutable,
    );

    expect($delivery->failureResolution())->toBe(FailureResolution::ReturnToWarehouse);
});

test('RESCHEDULED without target_date throws', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(
        FailureResolution::Rescheduled,
        null,
        null,
        new DateTimeImmutable,
    );
})->throws(ExecutionException::class, 'target_date');

test('resolve is idempotent for same resolution', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(FailureResolution::RetryToday, null, null, new DateTimeImmutable);
    $delivery->releaseEvents();

    $delivery->resolveFailure(FailureResolution::RetryToday, null, null, new DateTimeImmutable);
    expect($delivery->releaseEvents())->toHaveCount(0);
});

test('changing resolution throws', function (): void {
    $delivery = failedDelivery();

    $delivery->resolveFailure(FailureResolution::RetryToday, null, null, new DateTimeImmutable);

    $delivery->resolveFailure(FailureResolution::ReturnToWarehouse, null, null, new DateTimeImmutable);
})->throws(ExecutionException::class, 'ya tiene resolución');

test('resolve on non-failed delivery throws', function (): void {
    $delivery = Delivery::open(
        DeliveryId::generate(),
        'ship-2',
        'vehicle-1',
        FulfillmentMode::Owned,
        new DateTimeImmutable,
    );

    $delivery->resolveFailure(FailureResolution::RetryToday, null, null, new DateTimeImmutable);
})->throws(ExecutionException::class, 'solo una entrega fallida');

test('restoreFailureResolution hydrates from persistence', function (): void {
    $delivery = failedDelivery();
    $delivery->restoreFailureResolution(
        FailureResolution::Rescheduled,
        'admin-1',
        '2026-12-10',
    );

    expect($delivery->failureResolution())->toBe(FailureResolution::Rescheduled);
    expect($delivery->failureResolvedBy())->toBe('admin-1');
    expect($delivery->failureResolutionTargetDate())->toBe('2026-12-10');
});
