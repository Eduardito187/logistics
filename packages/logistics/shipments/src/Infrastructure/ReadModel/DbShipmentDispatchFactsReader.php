<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Shipments\Application\Contract\ShipmentDispatchFactsReader;
use Logistics\Shipments\Application\ReadModel\ShipmentDispatchFactView;

/**
 * Implementación SQL (solo lectura, por el query builder) de los hechos de despacho del envío. Replica EXACTO
 * lo que antes leía la puerta de ejecución directo sobre `shipments`, ahora en el contexto dueño del esquema.
 */
final readonly class DbShipmentDispatchFactsReader implements ShipmentDispatchFactsReader
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function factsForOrder(string $orderReference): array
    {
        $facts = [];
        $rows = $this->connection->table('shipments')
            ->where('order_reference', $orderReference)
            ->orderBy('id')
            ->get(['id', 'customer_name', 'address_text', 'status']);

        foreach ($rows as $row) {
            $facts[] = new ShipmentDispatchFactView(
                shipmentId: (string) $row->id,
                customerName: is_string($row->customer_name ?? null) ? $row->customer_name : null,
                addressText: is_string($row->address_text ?? null) ? $row->address_text : null,
                status: (string) $row->status,
            );
        }

        return $facts;
    }

    public function destinationNodeOf(string $shipmentId): ?string
    {
        $value = $this->connection->table('shipments')->where('id', $shipmentId)->value('destination_node_id');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
