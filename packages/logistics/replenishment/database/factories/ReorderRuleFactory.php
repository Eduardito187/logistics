<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\ReorderRuleRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Fábrica de reglas de punto de reorden para seeders de demo y pruebas Feature.
 *
 * @extends Factory<ReorderRuleRecord>
 */
final class ReorderRuleFactory extends Factory
{
    protected $model = ReorderRuleRecord::class;

    public function definition(): array
    {
        $point = $this->faker->numberBetween(5, 20);

        return [
            'id' => Uuid::generate()->value,
            'sku' => 'DIS-'.$this->faker->unique()->numerify('####'),
            'node_id' => Uuid::generate()->value,
            'reorder_point' => $point,
            'reorder_up_to' => $point + $this->faker->numberBetween(10, 50),
            'origin_node_id' => null,
            'active' => true,
        ];
    }

    /**
     * Regla desactivada (no participa de la corrida automática).
     */
    public function inactive(): self
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
