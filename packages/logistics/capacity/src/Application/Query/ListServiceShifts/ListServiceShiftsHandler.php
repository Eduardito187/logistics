<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\Query\ListServiceShifts;

use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Application\ReadModel\ShiftView;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve los turnos de servicio de un municipio/ámbito como modelos de lectura, delegando en el
 * catálogo (puerto ShiftCatalog). No expone el objeto de dominio (regla 7).
 *
 * @implements QueryHandler<ListServiceShiftsQuery, list<ShiftView>>
 */
final readonly class ListServiceShiftsHandler implements QueryHandler
{
    public function __construct(
        private ShiftCatalog $catalog,
    ) {}

    /**
     * @return list<ShiftView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof ListServiceShiftsQuery);

        return $this->catalog->shiftsFor($query->municipalityId, $query->scope);
    }
}
