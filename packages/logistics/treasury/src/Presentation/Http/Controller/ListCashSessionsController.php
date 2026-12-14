<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Application\ReadModel\Page;
use Logistics\Treasury\Application\Query\ListCashSessions\ListCashSessions;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Presentation\Http\ApiController;

/**
 * Lista las sesiones de caja (COD), con filtros opcionales por actor, fecha de jornada y estado.
 */
final class ListCashSessionsController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $actorId = $request->query('actor_id');
            $actorId = is_string($actorId) && $actorId !== '' ? $actorId : null;
            $date = $request->query('date');
            $date = is_string($date) && $date !== '' ? $date : null;
            $status = $request->query('status');
            $status = is_string($status) && $status !== '' ? $status : null;

            // Paginación opt-in (E-02): si el cliente la pide, el recorte baja a SQL (LIMIT/OFFSET + COUNT);
            // si no, se devuelve la colección completa sin `meta` (contrato histórico).
            $paginated = ApiPagination::requested($request);

            $result = $this->queries->ask(new ListCashSessions(
                actorId: $actorId,
                sessionDate: $date,
                status: $status,
                limit: $paginated ? ApiPagination::limit($request) : null,
                offset: $paginated ? ApiPagination::offset($request) : null,
            ));

            if ($result instanceof Page) {
                $items = array_map(static fn (CashSessionView $view): array => $view->toArray(), $result->items);
                $envelope = ApiPagination::envelope($items, $result->total, $request);

                return $this->data($envelope['data'], 200, $envelope['meta']);
            }

            /** @var list<CashSessionView> $result */
            $items = array_map(static fn (CashSessionView $view): array => $view->toArray(), $result);

            return $this->data($items);
        });
    }
}
