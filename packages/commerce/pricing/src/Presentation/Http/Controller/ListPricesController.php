<?php

declare(strict_types=1);

namespace Commerce\Pricing\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Commerce\Pricing\Application\Query\ListPrices\ListPrices;
use Commerce\Pricing\Application\ReadModel\PriceView;
use Commerce\Pricing\Presentation\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Puerta channels: lista los precios (ítems) de una lista de precios (consulta ListPrices).
 *
 * Lee vía QueryBus (ListPrices → list<PriceView>). La lista objetivo se identifica por `price_list_id`
 * en la query string. La paginación es opcional y aditiva (E-02): si el cliente la pide (`per_page`,
 * `page` o `cursor`), el recorte baja a SQL (LIMIT/OFFSET + COUNT) y se adjunta `meta`; si no, completa.
 */
final class ListPricesController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            /** @var array{price_list_id: string} $params */
            $params = $request->validate([
                'price_list_id' => ['required', 'uuid'],
            ]);

            // Paginación opcional y aditiva (E-02): solo si el cliente la pide, el recorte baja a SQL
            // (LIMIT/OFFSET + COUNT); si no, se devuelve la colección completa sin `meta`.
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListPrices(
                priceListId: $params['price_list_id'],
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (PriceView $view): array => $view->toArray(), $result->items);

                return new JsonResponse(ApiPagination::envelope($items, $result->total, $request));
            }

            /** @var list<PriceView> $result */
            $items = array_map(static fn (PriceView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
