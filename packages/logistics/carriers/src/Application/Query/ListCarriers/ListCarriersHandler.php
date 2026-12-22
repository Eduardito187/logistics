<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Query\ListCarriers;

use Logistics\Carriers\Application\ReadModel\CarrierView;
use Logistics\Carriers\Domain\Contract\CarrierRepository;
use Logistics\Carriers\Domain\Model\Carrier;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve la lista de transportistas como proyecciones de lectura.
 *
 * Con `limit` (al paginar) baja LIMIT/OFFSET a SQL y devuelve una Page (ítems + total del COUNT con el
 * mismo filtro). Sin `limit`, devuelve la lista completa, por compatibilidad.
 *
 * @implements QueryHandler<ListCarriers, list<CarrierView>|Page<CarrierView>>
 */
final readonly class ListCarriersHandler implements QueryHandler
{
    public function __construct(
        private CarrierRepository $carriers,
    ) {}

    /**
     * @return list<CarrierView>|Page<CarrierView>
     */
    public function handle(Query $query): array | Page
    {
        assert($query instanceof ListCarriers);

        if ($query->limit === null) {
            // Comportamiento histórico: toda la colección, filtrada por estado en memoria.
            $carriers = $this->carriers->all();
            if ($query->status !== null) {
                $carriers = array_values(array_filter(
                    $carriers,
                    static fn (Carrier $carrier): bool => $carrier->status()->value === $query->status,
                ));
            }

            return array_map(static fn (Carrier $carrier): CarrierView => CarrierView::fromDomain($carrier), $carriers);
        }

        $carriers = $this->carriers->filter($query->status, $query->limit, $query->offset);
        $views = array_map(static fn (Carrier $carrier): CarrierView => CarrierView::fromDomain($carrier), $carriers);

        return new Page($views, $this->carriers->countFilter($query->status));
    }
}
