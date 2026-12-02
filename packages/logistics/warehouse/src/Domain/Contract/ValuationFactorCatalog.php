<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;

/**
 * Catálogo CONFIGURABLE de factores de valorización por condición del activo (repaired, returned_good,
 * scrap, …). Puerto de LECTURA: el dominio pide "¿qué factor aplico a esta condición?" sin saber de dónde
 * sale (hoy, la configuración versionada de logistics/settings editable desde el admin).
 *
 * `factorFor` SIEMPRE devuelve un factor: si la condición no está en el catálogo, la implementación cae a un
 * factor por defecto seguro (0.0 = scrap), para que el reactor nunca falle por una condición desconocida.
 */
interface ValuationFactorCatalog
{
    /**
     * Factor de valorización vigente para una condición; factor por defecto si la condición no está mapeada.
     */
    public function factorFor(string $conditionCode): ValuationFactor;

    /**
     * Catálogo completo (código → etiqueta → factor), en forma primitiva, para listarlo/editarlo.
     *
     * @return list<array{code: string, label: string, factor_bp: int}>
     */
    public function all(): array;
}
