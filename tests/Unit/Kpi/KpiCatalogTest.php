<?php

declare(strict_types=1);

use App\Support\Kpi\KpiCatalog;
use App\Support\Kpi\KpiDefinition;

/**
 * Catálogo declarativo de KPIs: una fila por indicador, con código único, unidad y dirección de mejora.
 */
it('lista todos los KPIs como definiciones con código y unidad', function (): void {
    $all = (new KpiCatalog)->all();

    expect($all)->not->toBeEmpty();
    foreach ($all as $def) {
        expect($def)->toBeInstanceOf(KpiDefinition::class)
            ->and($def->code)->not->toBe('')
            ->and($def->label)->not->toBe('')
            ->and($def->unit)->toBeIn([KpiDefinition::UNIT_PERCENT, KpiDefinition::UNIT_CURRENCY_PER_KM])
            ->and($def->direction)->toBeIn([KpiDefinition::DIRECTION_HIGHER, KpiDefinition::DIRECTION_LOWER]);
    }

    // Códigos únicos.
    $codes = array_map(static fn (KpiDefinition $d): string => $d->code, $all);
    expect($codes)->toBe(array_values(array_unique($codes)));
});

it('find devuelve la definición por código y null si no existe', function (): void {
    $catalog = new KpiCatalog;

    expect($catalog->find('on_time_rate'))->toBeInstanceOf(KpiDefinition::class)
        ->and($catalog->find('on_time_rate')->code)->toBe('on_time_rate')
        ->and($catalog->find('no-existe'))->toBeNull();
});

it('higherIsBetter refleja la dirección del KPI', function (): void {
    $catalog = new KpiCatalog;

    expect($catalog->find('on_time_rate')->higherIsBetter())->toBeTrue()
        ->and($catalog->find('cost_per_km')->higherIsBetter())->toBeFalse();
});
