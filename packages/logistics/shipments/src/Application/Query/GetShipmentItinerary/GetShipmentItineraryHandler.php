<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentItinerary;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shipments\Application\Contract\ItineraryNameResolver;
use Logistics\Shipments\Application\Contract\ShipmentLegReader;
use Logistics\Shipments\Application\ReadModel\ShipmentItineraryLegView;
use Logistics\Shipments\Application\ReadModel\ShipmentItineraryView;
use Logistics\Shipments\Application\ReadModel\ShipmentLegView;
use Logistics\Shipments\Domain\Exception\ShipmentsException;

/**
 * Arma el itinerario enriquecido de un envío: toma los tramos crudos del lado de lectura, resuelve en lote
 * los nombres de nodo y de transportadora (nunca UUID a la vista) y deriva por tramo su PUNTO DE CONTROL a
 * partir del estado. El tramo final (mayor `seq`) cerrado se rotula "Delivered to customer"; los demás
 * cerrados, "Arrived / handed off". Lectura pura (CQRS): no reconstituye el agregado.
 *
 * @implements QueryHandler<GetShipmentItinerary, ShipmentItineraryView>
 */
final class GetShipmentItineraryHandler implements QueryHandler
{
    public function __construct(
        private readonly ShipmentLegReader $legs,
        private readonly ItineraryNameResolver $names,
    ) {}

    public function handle(Query $query): ShipmentItineraryView
    {
        if (!$query instanceof GetShipmentItinerary) {
            throw ShipmentsException::because('GetShipmentItineraryHandler solo maneja GetShipmentItinerary');
        }

        $legs = $this->legs->forShipment($query->shipmentId);
        if ($legs === []) {
            return new ShipmentItineraryView($query->shipmentId, []);
        }

        // Nombres legibles en lote (una sola lectura por tabla).
        $nodeIds = [];
        $carrierIds = [];
        $maxSeq = 0;
        foreach ($legs as $leg) {
            $maxSeq = max($maxSeq, $leg->seq);
            foreach ([$leg->fromNodeId, $leg->toNodeId] as $nodeId) {
                if (is_string($nodeId) && $nodeId !== '') {
                    $nodeIds[] = $nodeId;
                }
            }
            if (is_string($leg->carrierId) && $leg->carrierId !== '') {
                $carrierIds[] = $leg->carrierId;
            }
        }

        $nodeNames = $this->names->nodeNames(array_values(array_unique($nodeIds)));
        $carrierNames = $this->names->carrierNames(array_values(array_unique($carrierIds)));

        $views = [];
        foreach ($legs as $leg) {
            $isFinal = $leg->seq === $maxSeq;
            [$controlPoint, $controlPointLabel] = self::controlPoint($leg->status, $isFinal);

            $views[] = new ShipmentItineraryLegView(
                seq: $leg->seq,
                haulageMode: $leg->haulageMode,
                status: $leg->status,
                fromNodeName: self::endName($leg->fromNodeId, $leg->fromDepartment, $nodeNames, false),
                toNodeName: self::endName($leg->toNodeId, $leg->toDepartment, $nodeNames, $isFinal),
                fromDepartment: $leg->fromDepartment,
                toDepartment: $leg->toDepartment,
                carrierName: self::carrierName($leg, $carrierNames),
                controlPoint: $controlPoint,
                controlPointLabel: $controlPointLabel,
                departedAt: $leg->departedAt,
                arrivedAt: $leg->arrivedAt,
            );
        }

        return new ShipmentItineraryView($query->shipmentId, $views);
    }

    /**
     * Nombre legible de un extremo del tramo (origen o destino), nunca UUID: nombre del nodo si resuelve; si
     * no, el departamento; para el extremo final que llega al cliente (sin nodo ni departamento) "Customer
     * address"; null en otro caso.
     *
     * @param array<string, string> $nodeNames
     */
    private static function endName(?string $nodeId, ?string $department, array $nodeNames, bool $isCustomerEnd): ?string
    {
        if (is_string($nodeId) && $nodeId !== '' && isset($nodeNames[$nodeId])) {
            return $nodeNames[$nodeId];
        }

        if (is_string($department) && trim($department) !== '') {
            return trim($department);
        }

        // Extremo que entrega al cliente final (domicilio): etiqueta legible, nunca el UUID del envío/cliente.
        return $isCustomerEnd ? 'Customer address' : null;
    }

    /**
     * Nombre de la transportadora del tramo (solo tercerizado); null en flota propia o si no resuelve.
     *
     * @param array<string, string> $carrierNames
     */
    private static function carrierName(ShipmentLegView $leg, array $carrierNames): ?string
    {
        if ($leg->haulageMode !== 'third_party' || !is_string($leg->carrierId) || $leg->carrierId === '') {
            return null;
        }

        return $carrierNames[$leg->carrierId] ?? null;
    }

    /**
     * Punto de control legible derivado del estado del tramo. El tramo final cerrado es la ENTREGA al cliente;
     * un tramo intermedio cerrado es una LLEGADA / handoff a un nodo.
     *
     * @return array{0: string, 1: string} [código estable, etiqueta en inglés]
     */
    private static function controlPoint(string $status, bool $isFinal): array
    {
        return match (strtolower($status)) {
            'closed' => $isFinal
                ? ['delivered', 'Delivered to customer']
                : ['arrived', 'Arrived / handed off'],
            'in_transit' => ['in_transit', 'In transit (departed)'],
            default => ['not_started', 'Not started'],
        };
    }
}
