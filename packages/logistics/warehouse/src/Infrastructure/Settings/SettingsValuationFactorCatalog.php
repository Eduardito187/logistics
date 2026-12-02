<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Settings;

use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Domain\Contract\ValuationFactorCatalog;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;

/**
 * Adaptador que resuelve el catálogo CONFIGURABLE de factores de valorización desde la configuración
 * versionada de logistics/settings (clave `warehouse.valuation_factors`), editable desde el admin (pantalla
 * «Configuration»).
 *
 * Si no hay versión publicada todavía (docker recién levantado), cae a {@see self::DEFAULTS}: así el WMS
 * funciona sin depender del `.env` ni de datos sembrados. Una condición no mapeada devuelve el factor por
 * defecto (0.0 = scrap), para que el reactor nunca falle por una condición desconocida.
 *
 * Se cachea SOLO la forma primitiva (array), nunca objetos de dominio (regla 7): cada lectura reconstruye
 * los VO ValuationFactor desde los puntos básicos.
 */
final class SettingsValuationFactorCatalog implements ValuationFactorCatalog
{
    /** Clave de la configuración versionada. */
    public const string SETTING_KEY = 'warehouse.valuation_factors';

    /**
     * Catálogo por defecto (código → etiqueta → factor en puntos básicos): teléfono reparado 0.5, devuelto en
     * buen estado 0.8, chatarra 0.0. Lo comparten el adaptador y el editor del admin.
     *
     * @var list<array{code: string, label: string, factor_bp: int}>
     */
    public const array DEFAULTS = [
        ['code' => 'repaired', 'label' => 'Repaired', 'factor_bp' => 5000],
        ['code' => 'returned_good', 'label' => 'Returned in good condition', 'factor_bp' => 8000],
        ['code' => 'scrap', 'label' => 'Scrap', 'factor_bp' => 0],
    ];

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function factorFor(string $conditionCode): ValuationFactor
    {
        $conditionCode = trim($conditionCode);
        foreach ($this->all() as $entry) {
            if ($entry['code'] === $conditionCode) {
                return ValuationFactor::ofBasisPoints($entry['factor_bp']);
            }
        }

        // Condición desconocida: factor por defecto seguro (0.0 = no aporta valor).
        return ValuationFactor::ofBasisPoints(0);
    }

    public function all(): array
    {
        /** @var mixed $value */
        $value = $this->queryBus->ask(new GetSettingQuery(self::SETTING_KEY));

        if (!is_array($value) || $value === []) {
            return self::DEFAULTS;
        }

        $catalog = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = isset($row['code']) && is_string($row['code']) ? trim($row['code']) : '';
            if ($code === '') {
                continue;
            }
            $label = isset($row['label']) && is_string($row['label']) ? $row['label'] : $code;
            $factorBp = isset($row['factor_bp']) && is_numeric($row['factor_bp']) ? (int) $row['factor_bp'] : 0;
            $catalog[] = ['code' => $code, 'label' => $label, 'factor_bp' => $factorBp];
        }

        return $catalog === [] ? self::DEFAULTS : $catalog;
    }
}
