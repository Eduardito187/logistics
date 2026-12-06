<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Shipments\Application\Contract\ShipmentRoutingFactsReader;
use Logistics\Shipments\Application\ReadModel\ShipmentRoutingFacts;
use Logistics\Shipments\Domain\ValueObject\DeliveryMode;
use Logistics\Shipments\Domain\ValueObject\OrderSource;

/**
 * Implementación SQL del lector de datos de ruteo de un envío. Lee la tabla `shipments` por el query builder
 * (solo lectura), sin reconstituir el agregado.
 *
 * Nunca compara contra una columna uuid un valor sin forma de UUID (en PostgreSQL eso falla con 22P02):
 * valida la forma del id antes de consultar.
 */
final readonly class DbShipmentRoutingFactsReader implements ShipmentRoutingFactsReader
{
    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function factsFor(string $shipmentId): ?ShipmentRoutingFacts
    {
        $shipmentId = trim($shipmentId);
        if (preg_match(self::UUID_PATTERN, $shipmentId) !== 1) {
            return null;
        }

        $row = $this->connection->table('shipments as s')
            ->leftJoin('network_nodes as n', 'n.id', '=', 's.destination_node_id')
            ->where('s.id', strtolower($shipmentId))
            ->first([
                's.id', 's.origin_node_id', 's.destination_node_id',
                's.origin_department', 's.destination_department', 's.lat', 's.lng',
                's.source', 'n.type as node_type',
            ]);

        if ($row === null) {
            return null;
        }

        $data = (array) $row;

        $id = self::text($data['id'] ?? null);
        if ($id === null) {
            return null;
        }

        $destinationNodeId = self::text($data['destination_node_id'] ?? null);

        return new ShipmentRoutingFacts(
            shipmentId: $id,
            originNodeId: self::text($data['origin_node_id'] ?? null),
            destinationNodeId: $destinationNodeId,
            originDepartment: self::text($data['origin_department'] ?? null),
            destinationDepartment: self::text($data['destination_department'] ?? null),
            lat: self::float($data['lat'] ?? null),
            lng: self::float($data['lng'] ?? null),
            deliveryMode: self::deliveryMode(
                $destinationNodeId,
                self::text($data['source'] ?? null),
                self::text($data['node_type'] ?? null),
            )->value,
        );
    }

    /**
     * Modalidad de entrega DERIVADA con la MISMA regla de Envíos (ver {@see DeliveryMode}): sin nodo destino =
     * domicilio; traspaso interno con nodo destino = traspaso; si no, según el tipo del nodo destino (tienda /
     * punto de recojo = recojo). No se reimplementa el criterio: se reusa el VO.
     */
    private static function deliveryMode(?string $destinationNodeId, ?string $source, ?string $nodeType): DeliveryMode
    {
        if ($destinationNodeId === null) {
            return DeliveryMode::HomeDelivery;
        }

        if ($source !== null && OrderSource::tryFromLoose($source)?->isInternalTransfer() === true) {
            return DeliveryMode::Transfer;
        }

        return DeliveryMode::forDestinationNodeType($nodeType);
    }

    private static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function float(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
