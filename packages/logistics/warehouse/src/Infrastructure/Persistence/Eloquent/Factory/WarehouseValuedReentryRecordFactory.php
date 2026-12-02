<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseValuedReentryRecord;

/**
 * Fábrica de reingresos valorizados para seeders de demo y pruebas Feature.
 *
 * @extends Factory<WarehouseValuedReentryRecord>
 */
final class WarehouseValuedReentryRecordFactory extends Factory
{
    protected $model = WarehouseValuedReentryRecord::class;

    public function definition(): array
    {
        $base = $this->faker->numberBetween(1000, 500000);
        $factor = $this->faker->randomElement([0, 5000, 8000]);
        $reference = (string) $this->faker->unique()->numerify('SO-######');

        return [
            'id' => ValuedReentryId::generate()->toString(),
            'node_id' => Uuid::generate()->value,
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'quantity' => $this->faker->numberBetween(1, 5),
            'condition_code' => $this->faker->randomElement(['repaired', 'returned_good', 'scrap']),
            'factor_bp' => $factor,
            'base_value_cents' => $base,
            'adjusted_value_cents' => intdiv($base * $factor, 10000),
            'currency' => 'BOB',
            'source_type' => 'service_order',
            'source_reference' => $reference,
            'status' => 'pending',
            'liquidation_id' => null,
            'occurred_at' => now()->format('Y-m-d\TH:i:sP'),
        ];
    }

    /**
     * Reingreso de un nodo concreto (para liquidar por nodo en pruebas).
     */
    public function forNode(string $nodeId): self
    {
        return $this->state(fn (): array => ['node_id' => $nodeId]);
    }
}
