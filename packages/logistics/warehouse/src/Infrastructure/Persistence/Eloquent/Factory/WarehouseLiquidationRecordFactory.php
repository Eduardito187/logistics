<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord;

/**
 * Fábrica de liquidaciones de bodega para seeders de demo y pruebas Feature.
 *
 * @extends Factory<WarehouseLiquidationRecord>
 */
final class WarehouseLiquidationRecordFactory extends Factory
{
    protected $model = WarehouseLiquidationRecord::class;

    public function definition(): array
    {
        return [
            'id' => WarehouseLiquidationId::generate()->toString(),
            'node_id' => Uuid::generate()->value,
            'reference' => (string) $this->faker->unique()->numerify('LIQ-######'),
            'period_start' => now()->startOfMonth()->format('Y-m-d'),
            'period_end' => now()->endOfMonth()->format('Y-m-d'),
            'status' => 'open',
            'item_count' => $this->faker->numberBetween(1, 10),
            'total_value_cents' => $this->faker->numberBetween(1000, 1000000),
            'currency' => 'BOB',
            'confirmed_at' => null,
        ];
    }

    public function confirmed(): self
    {
        return $this->state(fn (): array => [
            'status' => 'confirmed',
            'confirmed_at' => now()->format('Y-m-d\TH:i:sP'),
        ]);
    }
}
