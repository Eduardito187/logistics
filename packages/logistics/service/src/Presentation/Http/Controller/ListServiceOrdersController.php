<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Service\Application\Query\ListServiceOrders\ListServiceOrders;
use Logistics\Service\Application\ReadModel\ServiceOrderView;
use Logistics\Service\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Agenda del técnico (GET /v1/app/service/orders): lista SUS órdenes, con filtros opcionales por fecha y
 * estado.
 *
 * Alcance server-side: el técnico se deriva SIEMPRE del token (users.id), nunca de un id que mande el
 * teléfono (regla de alcance por rol). Tabla de crecimiento ilimitado: paginación opt-in con recorte en SQL.
 */
final class ListServiceOrdersController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            // El técnico es el usuario autenticado: su propia agenda.
            $technicianId = (string) $request->user()?->getAuthIdentifier();
            $date = $request->query('scheduled_date');
            $status = $request->query('status');

            /** @var Page<ServiceOrderView> $page */
            $page = $this->queries->ask(new ListServiceOrders(
                technicianId: $technicianId !== '' ? $technicianId : null,
                scheduledDate: is_string($date) && $date !== '' ? $date : null,
                status: is_string($status) && $status !== '' ? $status : null,
                limit: ApiPagination::limit($request),
                offset: ApiPagination::offset($request),
            ));

            $items = array_map(static fn (ServiceOrderView $view): array => $view->toArray(), $page->items);

            return new JsonResponse(ApiPagination::envelope($items, $page->total, $request));
        });
    }
}
