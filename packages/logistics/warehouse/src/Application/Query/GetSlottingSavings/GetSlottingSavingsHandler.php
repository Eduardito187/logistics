<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetSlottingSavings;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\SlottingSavingsReader;

/**
 * Arma el ReadModel del ahorro de auto-slotting de un nodo (B2) leyendo el registro de aplicaciones vía el
 * {@see SlottingSavingsReader}. Degradable: si no hay movimientos aplicados, devuelve ceros.
 *
 * @implements QueryHandler<GetSlottingSavings, SlottingSavingsView>
 */
final readonly class GetSlottingSavingsHandler implements QueryHandler
{
    public function __construct(
        private SlottingSavingsReader $reader,
    ) {}

    public function handle(Query $query): SlottingSavingsView
    {
        assert($query instanceof GetSlottingSavings);

        $nodeId = trim($query->nodeId);

        return SlottingSavingsView::fromSavings($nodeId, $this->reader->forNode($nodeId));
    }
}
