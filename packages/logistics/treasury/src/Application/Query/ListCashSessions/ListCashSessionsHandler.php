<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Query\ListCashSessions;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Model\CashSession;

/**
 * Devuelve las sesiones de caja como proyecciones de lectura, con filtros opcionales.
 *
 * @implements QueryHandler<ListCashSessions, list<CashSessionView>>
 */
final readonly class ListCashSessionsHandler implements QueryHandler
{
    public function __construct(
        private CashSessionRepository $sessions,
    ) {}

    /**
     * @return list<CashSessionView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListCashSessions);

        $sessions = $this->sessions->filter($query->actorId, $query->sessionDate, $query->status);

        return array_map(
            static fn (CashSession $session): CashSessionView => CashSessionView::fromDomain($session),
            $sessions,
        );
    }
}
