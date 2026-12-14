<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Query\ListCashSessions;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Model\CashSession;

/**
 * Devuelve las sesiones de caja como proyecciones de lectura, con filtros opcionales.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con los
 * mismos filtros). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListCashSessions, list<CashSessionView>|Page<CashSessionView>>
 */
final readonly class ListCashSessionsHandler implements QueryHandler
{
    public function __construct(
        private CashSessionRepository $sessions,
    ) {}

    /**
     * @return list<CashSessionView>|Page<CashSessionView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListCashSessions);

        $views = array_map(
            static fn (CashSession $session): CashSessionView => CashSessionView::fromDomain($session),
            $this->sessions->filter($query->actorId, $query->sessionDate, $query->status, $query->limit, $query->offset),
        );

        if ($query->limit === null) {
            return $views;
        }

        return new Page($views, $this->sessions->countFilter($query->actorId, $query->sessionDate, $query->status));
    }
}
