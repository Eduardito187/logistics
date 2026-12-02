<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Logistics\Execution\Application\Contract\WarehouseLocationReader;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Throwable;

/**
 * Lee las ubicaciones de un SKU preguntándole al WMS (warehouse) por su consulta pública GetLocationsForSku,
 * vía el QueryBus compartido: la regla de «de dónde recoger» vive en un solo lugar (warehouse) y la ejecución
 * no la duplica ni depende del package por composer.
 *
 * Tolerante: si el WMS no está disponible o no ubica el SKU, devuelve lista vacía (el picking sigue sin
 * ubicación sugerida). Al extraer ejecución a un servicio aparte, esto pasa a llamar a la API de warehouse.
 */
final readonly class QueryBusWarehouseLocationReader implements WarehouseLocationReader
{
    public function __construct(
        private QueryBus $queryBus,
    ) {}

    public function locationsForSku(string $sku, ?string $nodeId = null): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }

        try {
            $result = $this->queryBus->ask(new GetLocationsForSku($sku, $nodeId));
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        if (!is_array($result)) {
            return [];
        }

        $rows = [];
        foreach ($result as $view) {
            if ($view instanceof SkuLocationView) {
                $rows[] = $view->toArray();
            }
        }

        return $rows;
    }
}
