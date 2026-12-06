<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseCycleCountRecord;

/**
 * Fábrica de conteos cíclicos para seeders de demo y pruebas Feature.
 *
 * @extends Factory<WarehouseCycleCountRecord>
 */
final class WarehouseCycleCountRecordFactory extends Factory
{
    protected $model = WarehouseCycleCountRecord::class;

    public function definition(): array
    {
        $system = $this->faker->numberBetween(0, 50);
        $counted = $this->faker->numberBetween(0, 50);

        return [
            'id' => CycleCountId::generate()->toString(),
            'node_id' => Uuid::generate()->value,
            'location_id' => Uuid::generate()->value,
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'system_quantity' => $system,
            'counted_quantity' => $counted,
            'delta' => $counted - $system,
            'counted_by' => $this->faker->randomElement([null, 'operator@dismac.test']),
            'counted_at' => now()->format('Y-m-d\TH:i:sP'),
        ];
    }

    /**
     * Conteo de un nodo concreto.
     */
    public function forNode(string $nodeId): self
    {
        return $this->state(fn (): array => ['node_id' => $nodeId]);
    }
}
