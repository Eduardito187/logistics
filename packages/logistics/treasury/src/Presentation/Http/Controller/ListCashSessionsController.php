<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Http\Controller;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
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

            /** @var list<CashSessionView> $sessions */
            $sessions = $this->queries->ask(new ListCashSessions(actorId: $actorId, sessionDate: $date, status: $status));

            $items = array_map(static fn (CashSessionView $view): array => $view->toArray(), $sessions);

            if (ApiPagination::requested($request)) {
                $page = ApiPagination::paginate($items, $request);

                return $this->data($page['data'], 200, $page['meta']);
            }

            return $this->data($items);
        });
    }
}
