<?php

declare(strict_types=1);

namespace Commerce\Pricing\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Commerce\Pricing\Application\Query\ListPriceLists\ListPriceLists;
use Commerce\Pricing\Application\ReadModel\PriceListView;
use Commerce\Pricing\Domain\ValueObject\Channel;
use Commerce\Pricing\Presentation\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Puerta integrations (gestión PIM): lista las listas de precios, con filtro opcional por canal.
 *
 * Lee vía QueryBus (ListPriceLists → list<PriceListView>). La validación es inline por ser un filtro
 * simple de query string. La paginación es opcional y aditiva (E-02): si el cliente la pide (`per_page`,
 * `page` o `cursor`), el recorte baja a SQL (LIMIT/OFFSET + COUNT) y se adjunta `meta`; si no, completa.
 */
final class ListPriceListsController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $channels = array_map(
                static fn (Channel $channel): string => $channel->value,
                Channel::cases(),
            );

            /** @var array{channel?: string|null} $filters */
            $filters = $request->validate([
                'channel' => ['nullable', 'string', Rule::in($channels)],
            ]);

            // Paginación opcional y aditiva (E-02): solo si el cliente la pide, el recorte baja a SQL
            // (LIMIT/OFFSET + COUNT); si no, se devuelve la colección completa sin `meta`.
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListPriceLists(
                channel: $filters['channel'] ?? null,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (PriceListView $view): array => $view->toArray(), $result->items);

                return new JsonResponse(ApiPagination::envelope($items, $result->total, $request));
            }

            /** @var list<PriceListView> $result */
            $items = array_map(static fn (PriceListView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
