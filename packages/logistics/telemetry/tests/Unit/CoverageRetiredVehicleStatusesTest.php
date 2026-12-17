<?php

declare(strict_types=1);

use Logistics\Telemetry\Infrastructure\CrossContext\RetiredVehicleStatuses;
use Tests\TestCase;

/**
 * Cobertura de RetiredVehicleStatuses: lee de config los estados de fleet que cuentan como "baja" y los
 * compara ignorando mayúsculas. Usa el helper config(), así que arranca el stack de Laravel (sin base).
 */
uses(TestCase::class);

it('reconoce el estado inactivo como baja ignorando mayúsculas', function (): void {
    config()->set('logistics-telemetry.live.retired_statuses', ['inactive']);

    expect(RetiredVehicleStatuses::all())->toBe(['inactive'])
        ->and(RetiredVehicleStatuses::includes('INACTIVE'))->toBeTrue()
        ->and(RetiredVehicleStatuses::includes('active'))->toBeFalse();
});

it('normaliza, deduplica y descarta valores no textuales de la config', function (): void {
    config()->set('logistics-telemetry.live.retired_statuses', [' Inactive ', 'RETIRED', 'retired', '', 42, 'inactive']);

    expect(RetiredVehicleStatuses::all())->toBe(['inactive', 'retired'])
        ->and(RetiredVehicleStatuses::includes(' Retired '))->toBeTrue()
        ->and(RetiredVehicleStatuses::includes(123))->toBeFalse()
        ->and(RetiredVehicleStatuses::includes(null))->toBeFalse();
});
