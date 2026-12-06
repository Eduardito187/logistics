<?php

declare(strict_types=1);

use App\Support\Kpi\KpiBoard;
use App\Support\Kpi\KpiDefinition;

// Evaluación meta↔real del tablero de KPIs (OLA V / F9). Lógica PURA (sin dependencias ni base): se prueba
// el estado on_target / warning / off, el caso "sin meta = sin comparación" (null) y la clave exacta de la
// meta en settings. La tolerancia "si una fuente falla" se materializa como valor null → estado null.

it('marca on_target cuando el valor cumple la meta (más es mejor)', function (): void {
    expect(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 95.0, 90.0, 10.0))->toBe('on_target')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 90.0, 90.0, 10.0))->toBe('on_target');
});

it('marca warning dentro del margen y off fuera de él (más es mejor)', function (): void {
    // Margen 10% sobre meta 90 → piso tolerado 81.
    expect(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 85.0, 90.0, 10.0))->toBe('warning')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 81.0, 90.0, 10.0))->toBe('warning')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 70.0, 90.0, 10.0))->toBe('off');
});

it('invierte la lógica cuando menos es mejor (costo por km)', function (): void {
    // Meta 12, margen 10% → techo tolerado 13.2.
    expect(KpiBoard::status(KpiDefinition::DIRECTION_LOWER, 10.0, 12.0, 10.0))->toBe('on_target')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_LOWER, 12.0, 12.0, 10.0))->toBe('on_target')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_LOWER, 13.0, 12.0, 10.0))->toBe('warning')
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_LOWER, 20.0, 12.0, 10.0))->toBe('off');
});

it('sin meta o sin valor no hay comparación (estado null)', function (): void {
    expect(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, 95.0, null, 10.0))->toBeNull()
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_HIGHER, null, 90.0, 10.0))->toBeNull()
        ->and(KpiBoard::status(KpiDefinition::DIRECTION_LOWER, null, null, 10.0))->toBeNull();
});

it('compone la clave exacta de la meta en settings', function (): void {
    expect(KpiBoard::targetKey('on_time_rate'))->toBe('kpi.on_time_rate.target')
        ->and(KpiBoard::targetKey('cost_per_km'))->toBe('kpi.cost_per_km.target');
});
