<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Query\ListCarrierHandoffHubs;

use Logistics\Network\Application\Contract\CarrierHandoffHubReader;
use Logistics\Network\Application\ReadModel\CarrierHandoffHubView;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Resuelve los hubs de transferencia válidos para el handoff de un envío.
 *
 * DEFINICIÓN de «hub válido» (decisión delegada por el dueño): un nodo de la red ACTIVO cuyo tipo es de
 * handoff —`carrier_hub` o `agency`—, es decir, el punto donde la flota propia DEJA la carga para que un
 * tercero haga el tramo largo (ver NodeType). La lista se ordena por cercanía al envío: primero los hubs del
 * DEPARTAMENTO DE ORIGEN del envío (el chofer entrega localmente) y luego el resto como fallback tolerante,
 * para que el SELECT nunca quede vacío mientras exista algún hub.
 *
 * `carrier_id` / `carrier_name` viajan en null: la red no modela hoy un vínculo nodo→transportadora fiable
 * (las tarifas por corredor usan códigos de nodo como texto libre, no el departamento del envío), así que
 * atribuir una transportadora a un nodo sería adivinar. El shape los deja listos para cuando ese vínculo
 * exista (ver CarrierHandoffHubView).
 *
 * Devuelve null cuando el envío no existe, para que la Presentation responda un 404 de dominio; una lista
 * (posiblemente vacía) cuando el envío existe pero no hay hubs.
 *
 * @implements QueryHandler<ListCarrierHandoffHubs, list<CarrierHandoffHubView>|null>
 */
final readonly class ListCarrierHandoffHubsHandler implements QueryHandler
{
    public function __construct(
        private CarrierHandoffHubReader $reader,
    ) {}

    /**
     * @return list<CarrierHandoffHubView>|null
     */
    public function handle(Query $query): ?array
    {
        assert($query instanceof ListCarrierHandoffHubs);

        $context = $this->reader->shipmentContext($query->shipmentId);
        if ($context === null) {
            return null;
        }

        // Departamento de origen normalizado a su código canónico; null si el envío no lo tiene.
        $originDepartment = Department::tryFromText($context['origin_department'])?->value;

        $local = [];
        $rest = [];
        foreach ($this->reader->activeHandoffHubs() as $hub) {
            $department = Department::tryFromText($hub['department']);
            $view = new CarrierHandoffHubView(
                nodeId: $hub['node_id'],
                name: $hub['name'],
                nodeCode: $hub['code'],
                city: $department?->label(),
            );

            // Los hubs del departamento de origen primero (handoff local); el resto, como fallback.
            if ($originDepartment !== null && $department?->value === $originDepartment) {
                $local[] = $view;
            } else {
                $rest[] = $view;
            }
        }

        return array_merge($local, $rest);
    }
}
