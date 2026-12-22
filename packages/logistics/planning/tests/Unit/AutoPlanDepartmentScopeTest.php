<?php

declare(strict_types=1);

use Logistics\Planning\Application\Command\GenerateDailyPlan\GenerateDailyPlan;
use Logistics\Planning\Domain\ValueObject\AutoPlanParameters;
use Logistics\Planning\Domain\ValueObject\PlanStrategy;

/*
| Alcance por departamento (B1) del auto-planificador, lado dominio puro: el parámetro viaja por el
| value object de parámetros (y acompaña a la corrida hasta el worker) y por el comando, siempre opcional
| y retrocompatible (null = todos los departamentos, comportamiento histórico).
*/

const AUTOPLAN_SCOPE_DEPT = 'la_paz';

it('AutoPlanParameters deja el departamento en null por defecto (sin acotar)', function (): void {
    $params = new AutoPlanParameters(
        strategy: PlanStrategy::Optimization,
        departAt: '2026-12-18T07:30:00',
        defaultWeightKgPerPackage: 10.0,
        defaultVolumeM3PerPackage: 0.05,
        capacitySlackRatio: 0.1,
    );

    expect($params->department)->toBeNull();
});

it('AutoPlanParameters conserva el departamento de alcance cuando se pasa', function (): void {
    $params = new AutoPlanParameters(
        strategy: PlanStrategy::Optimization,
        departAt: '2026-12-18T07:30:00',
        defaultWeightKgPerPackage: 10.0,
        defaultVolumeM3PerPackage: 0.05,
        capacitySlackRatio: 0.1,
        originNodeId: null,
        department: AUTOPLAN_SCOPE_DEPT,
    );

    expect($params->department)->toBe(AUTOPLAN_SCOPE_DEPT);
});

it('GenerateDailyPlan acepta un departamento opcional, null por defecto', function (): void {
    $sinAlcance = new GenerateDailyPlan('2026-12-18', PlanStrategy::Optimization->value);
    $conAlcance = new GenerateDailyPlan('2026-12-18', PlanStrategy::Optimization->value, [], AUTOPLAN_SCOPE_DEPT);

    expect($sinAlcance->department)->toBeNull()
        ->and($conAlcance->department)->toBe(AUTOPLAN_SCOPE_DEPT);
});
