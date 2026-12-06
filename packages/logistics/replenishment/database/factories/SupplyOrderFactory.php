<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Fábrica de órdenes de abastecimiento para seeders de demo y pruebas Feature.
 *
 * @extends Factory<SupplyOrderRecord>
 */
final class SupplyOrderFactory extends Factory
{
    protected $model = SupplyOrderRecord::class;

    public function definition(): array
    {
        $reference = 'REP-'.str_pad((string) $this->faker->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'id' => SupplyOrderId::generate()->toString(),
            'reference' => $reference,
            'origin_node_id' => Uuid::generate()->value,
            'destination_node_id' => Uuid::generate()->value,
            'lines' => [
                [
                    'sku' => 'DIS-'.$this->faker->unique()->numerify('####'),
                    'quantity' => $this->faker->numberBetween(1, 50),
                ],
            ],
            'status' => 'draft',
        ];
    }

    /**
     * Orden ya aprobada.
     */
    public function approved(): self
    {
        return $this->state(fn (): array => ['status' => 'approved']);
    }
}
