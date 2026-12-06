<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Fábrica de órdenes de recojo multi-origen para seeders de demo y pruebas Feature.
 *
 * @extends Factory<CollectionOrderRecord>
 */
final class CollectionOrderFactory extends Factory
{
    protected $model = CollectionOrderRecord::class;

    public function definition(): array
    {
        $reference = 'COL-'.str_pad((string) $this->faker->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'id' => CollectionOrderId::generate()->toString(),
            'reference' => $reference,
            'pickups' => [
                ['node_id' => Uuid::generate()->value, 'lat' => null, 'lng' => null, 'address' => null],
                ['node_id' => Uuid::generate()->value, 'lat' => null, 'lng' => null, 'address' => null],
            ],
            'consolidation_node_id' => Uuid::generate()->value,
            'status' => 'draft',
            'vehicle_id' => null,
            'date' => null,
        ];
    }

    /**
     * Orden ya despachada (vehículo + fecha asignados).
     */
    public function dispatched(): self
    {
        return $this->state(fn (): array => [
            'status' => 'dispatched',
            'vehicle_id' => Uuid::generate()->value,
            'date' => now()->addDay()->format('Y-m-d'),
        ]);
    }
}
