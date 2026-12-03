<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Http\Controller;

use Commerce\Catalog\Application\Exception\ProductNotFound;
use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Commerce\Catalog\Application\ReadModel\ProductView;
use Commerce\Catalog\Presentation\Http\ApiController;
use Commerce\Catalog\Presentation\Http\Request\SetProductPriorityRequest;
use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Puerta integrations: `PUT /catalog/products/{sku}/priority` (F3 catálogo) — fija la prioridad operativa
 * (hot | normal) de un producto por su SKU canónico. Upsert idempotente.
 *
 * 200 con la prioridad resultante; 404 si el SKU no existe; 422 si el valor no es hot | normal.
 */
final class SetProductPriorityController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(SetProductPriorityRequest $request, string $sku): JsonResponse
    {
        return $this->guard(function () use ($request, $sku): JsonResponse {
            try {
                $this->commands->dispatch($request->toCommand($sku));
            } catch (ProductNotFound $e) {
                return $this->error('not_found', $e->getMessage(), 404);
            }

            /** @var ProductView|null $product */
            $product = $this->queries->ask(new GetProductBySku($sku));
            if ($product === null) {
                return $this->error('not_found', 'No product found for the given SKU.', 404);
            }

            return $this->data([
                'canonical_sku' => $product->canonicalSku,
                'name' => $product->name,
                'priority' => $product->priority,
            ]);
        });
    }
}
