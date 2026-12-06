<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Treasury\Application\Query\GetCashSession\GetCashSession;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Presentation\Http\ApiController;

/**
 * Devuelve una sesión de caja (COD) por su id (404 si no existe).
 */
final class GetCashSessionController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(string $cashSessionId): JsonResponse
    {
        return $this->guard(function () use ($cashSessionId): JsonResponse {
            /** @var CashSessionView|null $session */
            $session = $this->queries->ask(new GetCashSession($cashSessionId));

            if ($session === null) {
                return $this->error('not_found', 'Cash session not found.', 404);
            }

            return $this->data($session->toArray());
        });
    }
}
