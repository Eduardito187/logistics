<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Query\GetActionableDrift;

use Logistics\Notifications\Application\ReadModel\DriftObservationView;
use Logistics\Notifications\Domain\Contract\DriftObservationRepository;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shared\Application\ReadModel\Page;

/**
 * Devuelve el resumen de drift para el panel (B4): la página de observaciones y el total, recortados en
 * SQL por el repositorio. Mapea cada fila a su read model.
 *
 * @implements QueryHandler<GetActionableDrift, Page<DriftObservationView>>
 */
final class GetActionableDriftHandler implements QueryHandler
{
    public function __construct(
        private readonly DriftObservationRepository $observations,
    ) {}

    /**
     * @return Page<DriftObservationView>
     */
    public function handle(Query $query): Page
    {
        if (!$query instanceof GetActionableDrift) {
            throw NotificationsException::because('GetActionableDriftHandler solo maneja GetActionableDrift');
        }

        $rows = $this->observations->recent($query->limit, $query->offset, $query->onlyActionable);
        $total = $this->observations->count($query->onlyActionable);

        $views = array_map(
            static fn (array $row): DriftObservationView => DriftObservationView::fromRow($row),
            $rows,
        );

        return new Page($views, $total);
    }
}
