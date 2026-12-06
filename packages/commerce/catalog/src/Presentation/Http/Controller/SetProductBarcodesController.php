<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Http\Controller;

use Commerce\Catalog\Application\Exception\ProductNotFound;
use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Commerce\Catalog\Application\ReadModel\ProductView;
use Commerce\Catalog\Presentation\Http\ApiController;
use Commerce\Catalog\Presentation\Http\Request\SetProductBarcodesRequest;
use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Puerta integrations: `PUT /catalog/products/{sku}/barcodes` (F4.1) — Magento/POS define los códigos de
 * barras de fábrica de un producto por su SKU canónico. Upsert idempotente.
 *
 * 200 con la lista resultante; 404 si el SKU no existe; 422 si la forma, el dígito verificador del GTIN o
 * la unicidad fallan (FormRequest o regla del dominio).
 */
final class SetProductBarcodesController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(SetProductBarcodesRequest $request, string $sku): JsonResponse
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
                'barcodes' => $product->barcodes,
            ]);
        });
    }
}
