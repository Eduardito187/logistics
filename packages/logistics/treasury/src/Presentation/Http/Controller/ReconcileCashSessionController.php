<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Treasury\Application\Command\ReconcileCashSession\ReconcileCashSession;
use Logistics\Treasury\Presentation\Http\ApiController;
use Logistics\Treasury\Presentation\Http\Request\ReconcileCashSessionRequest;

/**
 * Concilia una sesión de caja (COD) despachando ReconcileCashSession al bus CQRS: la oficina declara el
 * efectivo contado y queda la diferencia contra lo cobrado.
 */
final class ReconcileCashSessionController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(ReconcileCashSessionRequest $request, string $cashSessionId): JsonResponse
    {
        return $this->guard(function () use ($request, $cashSessionId): JsonResponse {
            $this->commands->dispatch(new ReconcileCashSession(
                declaredCents: (int) $request->input('declared_cents'),
                reconciledBy: (string) $request->input('reconciled_by'),
                cashSessionId: $cashSessionId,
            ));

            return $this->accepted(['cash_session_id' => $cashSessionId]);
        });
    }
}
