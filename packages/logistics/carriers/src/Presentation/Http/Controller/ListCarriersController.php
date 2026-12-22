<?php

declare(strict_types=1);

namespace Logistics\Carriers\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Carriers\Application\Query\ListCarriers\ListCarriers;
use Logistics\Carriers\Application\ReadModel\CarrierView;
use Logistics\Carriers\Presentation\Http\ApiController;
use Logistics\Carriers\Presentation\Http\Middleware\EnsureCarrierScope;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Lista los transportistas como proyecciones de lectura, con filtro opcional por estado
 * (consulta ListCarriers).
 *
 * Rol transportista: {@see EnsureCarrierScope} deja su transportista en el request y aquí se recorta el
 * listado a esa única fila (el transportista no ve a sus competidores; su identidad sale de /auth/me).
 */
final class ListCarriersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;

            $scopedCarrierId = $request->attributes->get(EnsureCarrierScope::ATTRIBUTE);
            $scoped = is_string($scopedCarrierId) && $scopedCarrierId !== '';
            $paginated = ApiPagination::requested($request);

            // Alcance transportista: a lo sumo su propia fila. El recorte a esa única fila se hace en memoria
            // (conjunto acotado por diseño) sobre la colección ya filtrada por estado; la paginación —si la
            // pide— trocea ese resultado de ≤1 ítem. Para la oficina (sin alcance) el recorte SÍ baja a SQL.
            if ($scoped) {
                /** @var list<CarrierView> $carriers */
                $carriers = $this->queries->ask(new ListCarriers(status: $status));
                $carriers = array_values(array_filter(
                    $carriers,
                    static fn (CarrierView $view): bool => $view->id === $scopedCarrierId,
                ));
                $items = array_map(static fn (CarrierView $view): array => $view->toArray(), $carriers);

                if ($paginated) {
                    $page = ApiPagination::paginate($items, $request);

                    return $this->data($page['data'], 200, $page['meta']);
                }

                return $this->data($items);
            }

            // Paginación opcional y aditiva (E-02): solo si el cliente la pide, el recorte baja a SQL
            // (LIMIT/OFFSET + COUNT); si no, se devuelve la colección completa sin `meta`.
            $result = $this->queries->ask(new ListCarriers(
                status: $status,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (CarrierView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<CarrierView> $result */
            $items = array_map(static fn (CarrierView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
