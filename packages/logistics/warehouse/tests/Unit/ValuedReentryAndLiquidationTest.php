<?php

declare(strict_types=1);

use Logistics\Warehouse\Domain\Event\ValuedReentryLiquidated;
use Logistics\Warehouse\Domain\Event\ValuedReentryRecorded;
use Logistics\Warehouse\Domain\Event\WarehouseLiquidationOpened;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\LiquidationStatus;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;

const VAL_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

function valReentry(int $baseCents, int $factorBp, string $sku = 'SKU-1', string $ref = 'SO-1'): ValuedReentry
{
    return ValuedReentry::record(
        ValuedReentryId::generate(),
        VAL_NODE,
        $sku,
        1,
        AssetValuation::of('repaired', ValuationFactor::ofBasisPoints($factorBp), Money::of($baseCents, 'BOB')),
        'service_order',
        $ref,
        new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
    );
}

it('ValuedReentry nace pending y graba el evento con el valor ajustado', function (): void {
    $reentry = valReentry(20000, 5000);
    $events = $reentry->releaseEvents();

    expect($reentry->status())->toBe(ValuedReentryStatus::Pending)
        ->and($reentry->adjustedValue()->cents)->toBe(10000)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(ValuedReentryRecorded::class);

    /** @var ValuedReentryRecorded $recorded */
    $recorded = $events[0];
    expect($recorded->adjustedValueCents)->toBe(10000)
        ->and($recorded->factorBasisPoints)->toBe(5000);
});

it('ValuedReentry rechaza cantidad no positiva y origen vacío', function (): void {
    $valuation = AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(5000), Money::of(100));

    expect(fn () => ValuedReentry::record(ValuedReentryId::generate(), VAL_NODE, 'SKU-1', 0, $valuation, 'service_order', 'SO-1', new DateTimeImmutable))
        ->toThrow(WarehouseException::class);
    expect(fn () => ValuedReentry::record(ValuedReentryId::generate(), VAL_NODE, 'SKU-1', 1, $valuation, '', '', new DateTimeImmutable))
        ->toThrow(WarehouseException::class);
});

it('assignToLiquidation pasa a liquidated una sola vez', function (): void {
    $reentry = valReentry(20000, 5000);
    $reentry->releaseEvents();
    $liqId = WarehouseLiquidationId::generate();

    $reentry->assignToLiquidation($liqId);
    $events = $reentry->releaseEvents();

    expect($reentry->status())->toBe(ValuedReentryStatus::Liquidated)
        ->and($reentry->liquidationId()?->toString())->toBe($liqId->toString())
        ->and($events[0])->toBeInstanceOf(ValuedReentryLiquidated::class);

    expect(fn () => $reentry->assignToLiquidation(WarehouseLiquidationId::generate()))
        ->toThrow(WarehouseException::class);
});

it('WarehouseLiquidation consume los reingresos, suma su valor y los marca liquidados', function (): void {
    // 0.5 × 200.00 = 100.00 ; 0.8 × 100.00 = 80.00 → total 180.00 (18000 centavos).
    $a = valReentry(20000, 5000, 'SKU-1', 'SO-1');
    $b = valReentry(10000, 8000, 'SKU-2', 'SO-2');
    $a->releaseEvents();
    $b->releaseEvents();

    $id = WarehouseLiquidationId::generate();
    $liquidation = WarehouseLiquidation::consume(
        $id,
        VAL_NODE,
        'LIQ-2026-12',
        '2026-12-01',
        '2026-12-31',
        [$a, $b],
        new DateTimeImmutable('2026-12-31T23:59:59+00:00'),
    );

    expect($liquidation->status())->toBe(LiquidationStatus::Open)
        ->and($liquidation->itemCount())->toBe(2)
        ->and($liquidation->total()->cents)->toBe(18000)
        ->and($a->status())->toBe(ValuedReentryStatus::Liquidated)
        ->and($b->status())->toBe(ValuedReentryStatus::Liquidated);

    $events = $liquidation->releaseEvents();
    expect($events[0])->toBeInstanceOf(WarehouseLiquidationOpened::class);
    /** @var WarehouseLiquidationOpened $opened */
    $opened = $events[0];
    expect($opened->totalValueCents)->toBe(18000)
        ->and($opened->itemCount)->toBe(2);
});

it('WarehouseLiquidation rechaza liquidar sin reingresos y mezclar nodos', function (): void {
    expect(fn () => WarehouseLiquidation::consume(
        WarehouseLiquidationId::generate(),
        VAL_NODE,
        'LIQ-1',
        '2026-12-01',
        '2026-12-31',
        [],
        new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);

    $other = ValuedReentry::record(
        ValuedReentryId::generate(),
        '0190a0b0-0000-7000-8000-0000000000bb',
        'SKU-9',
        1,
        AssetValuation::of('repaired', ValuationFactor::ofBasisPoints(5000), Money::of(100)),
        'service_order',
        'SO-9',
        new DateTimeImmutable,
    );

    expect(fn () => WarehouseLiquidation::consume(
        WarehouseLiquidationId::generate(),
        VAL_NODE,
        'LIQ-2',
        '2026-12-01',
        '2026-12-31',
        [$other],
        new DateTimeImmutable,
    ))->toThrow(WarehouseException::class);
});

it('confirm cierra la liquidación y es idempotente', function (): void {
    $liquidation = WarehouseLiquidation::consume(
        WarehouseLiquidationId::generate(),
        VAL_NODE,
        'LIQ-3',
        '2026-12-01',
        '2026-12-31',
        [valReentry(10000, 5000)],
        new DateTimeImmutable,
    );
    $liquidation->releaseEvents();

    $liquidation->confirm(new DateTimeImmutable('2026-12-31T12:00:00+00:00'));
    expect($liquidation->status())->toBe(LiquidationStatus::Confirmed)
        ->and($liquidation->releaseEvents())->toHaveCount(1);

    // Idempotente: confirmar de nuevo no graba otro evento.
    $liquidation->confirm(new DateTimeImmutable);
    expect($liquidation->releaseEvents())->toHaveCount(0);
});
