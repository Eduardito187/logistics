<?php

declare(strict_types=1);

namespace Logistics\Treasury\Application\Query\GetCashSession;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;

/**
 * Devuelve una sesión de caja por su id, o null si no existe.
 *
 * @implements QueryHandler<GetCashSession, CashSessionView|null>
 */
final readonly class GetCashSessionHandler implements QueryHandler
{
    public function __construct(
        private CashSessionRepository $sessions,
    ) {}

    public function handle(Query $query): ?CashSessionView
    {
        assert($query instanceof GetCashSession);

        $session = $this->sessions->findById(CashSessionId::fromString($query->cashSessionId));

        return $session !== null ? CashSessionView::fromDomain($session) : null;
    }
}
