<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;

/**
 * Fábrica de inventario por ubicación para seeders de demo y pruebas Feature.
 *
 * @extends Factory<WarehouseLocationInventoryRecord>
 */
final class WarehouseLocationInventoryRecordFactory extends Factory
{
    protected $model = WarehouseLocationInventoryRecord::class;

    public function definition(): array
    {
        return [
            'id' => LocationStockId::generate()->toString(),
            'location_id' => Uuid::generate()->value,
            'node_id' => Uuid::generate()->value,
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'quantity' => $this->faker->numberBetween(0, 500),
            'reserved' => 0,
        ];
    }

    /**
     * Inventario de un SKU en una ubicación concretas.
     */
    public function atLocation(string $locationId, string $nodeId): self
    {
        return $this->state(fn (): array => [
            'location_id' => $locationId,
            'node_id' => $nodeId,
        ]);
    }
}
