<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\ReadModel;

use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;

/**
 * Proyección de lectura de una orden de recojo multi-origen para listados y API. Primitivos: no expone
 * objetos de dominio.
 *
 * La referencia humana (`COL-000123`) es lo que se muestra; el UUID (`id`) es técnico y no se expone en UI.
 */
final readonly class CollectionOrderView
{
    /**
     * @param list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}> $pickups
     */
    private function __construct(
        public string $id,
        public string $reference,
        public string $consolidationNodeId,
        public string $status,
        public ?string $vehicleId,
        public ?string $date,
        public array $pickups,
    ) {}

    public static function fromDomain(CollectionOrder $order): self
    {
        return new self(
            $order->id()->toString(),
            $order->reference(),
            $order->consolidationNodeId(),
            $order->status()->value,
            $order->vehicleId(),
            $order->date(),
            array_values(array_map(static fn (PickupPoint $pickup): array => $pickup->toArray(), $order->pickups())),
        );
    }

    /**
     * @return array{id: string, reference: string, consolidation_node_id: string, status: string, vehicle_id: ?string, date: ?string, pickups: list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'consolidation_node_id' => $this->consolidationNodeId,
            'status' => $this->status,
            'vehicle_id' => $this->vehicleId,
            'date' => $this->date,
            'pickups' => $this->pickups,
        ];
    }
}
