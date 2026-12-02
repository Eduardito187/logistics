<?php

declare(strict_types=1);

use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Infrastructure\Settings\SettingsValuationFactorCatalog;

/**
 * QueryBus falso que devuelve un valor fijo para GetSettingQuery (el catálogo versionado).
 */
function catalogQueryBus(mixed $value): QueryBus
{
    return new class($value) implements QueryBus
    {
        public function __construct(private mixed $value) {}

        public function ask(Query $query): mixed
        {
            return $query instanceof GetSettingQuery ? $this->value : null;
        }
    };
}

it('cae a los factores por defecto cuando no hay configuración publicada', function (): void {
    $catalog = new SettingsValuationFactorCatalog(catalogQueryBus(null));

    expect($catalog->factorFor('repaired')->basisPoints)->toBe(5000)
        ->and($catalog->factorFor('returned_good')->basisPoints)->toBe(8000)
        ->and($catalog->factorFor('scrap')->basisPoints)->toBe(0);
});

it('una condición desconocida devuelve el factor por defecto seguro (0.0)', function (): void {
    $catalog = new SettingsValuationFactorCatalog(catalogQueryBus(null));

    expect($catalog->factorFor('nonexistent')->basisPoints)->toBe(0);
});

it('usa la configuración publicada cuando existe', function (): void {
    $published = [
        'repaired' => ['code' => 'repaired', 'label' => 'Repaired', 'factor_bp' => 6000],
    ];
    $catalog = new SettingsValuationFactorCatalog(catalogQueryBus($published));

    expect($catalog->factorFor('repaired')->basisPoints)->toBe(6000)
        ->and($catalog->all())->toHaveCount(1);
});
