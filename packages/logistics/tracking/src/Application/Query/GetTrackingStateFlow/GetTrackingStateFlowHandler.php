<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Query\GetTrackingStateFlow;

use DateTimeImmutable;
use DateTimeInterface;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Tracking\Application\Contract\TrackingStateCountsReader;
use Logistics\Tracking\Application\ReadModel\TrackingStateFlowView;
use Logistics\Tracking\Domain\ValueObject\VisibleStatus;

/**
 * Arma el diagrama de flujo de estados: toma la máquina de estados del DOMINIO (VisibleStatus::allowedNext)
 * como estructura (nodos = estados, aristas = transiciones admitidas) y la cruza con los conteos vivos del
 * read-side. Estado inicial = «pendiente»; terminales = los que VisibleStatus marca como tales.
 *
 * @implements QueryHandler<GetTrackingStateFlow, TrackingStateFlowView>
 */
final readonly class GetTrackingStateFlowHandler implements QueryHandler
{
    public function __construct(private TrackingStateCountsReader $counts) {}

    public function handle(Query $query): TrackingStateFlowView
    {
        assert($query instanceof GetTrackingStateFlow);

        $counts = $this->counts->countsByStatus();

        $states = [];
        $transitions = [];
        foreach (VisibleStatus::cases() as $status) {
            $states[] = [
                'code' => $status->value,
                'count' => $counts[$status->value] ?? 0,
                'initial' => $status === VisibleStatus::Pending,
                'terminal' => $status->isTerminal(),
            ];

            foreach ($status->allowedNext() as $next) {
                $transitions[] = [
                    'from' => $status->value,
                    'to' => $next->value,
                ];
            }
        }

        return new TrackingStateFlowView(
            $states,
            $transitions,
            (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        );
    }
}
