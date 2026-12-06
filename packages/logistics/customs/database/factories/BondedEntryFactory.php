<?php

declare(strict_types=1);

namespace Logistics\Customs\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Fábrica de entradas en depósito transitorio para seeders de demo y pruebas Feature.
 *
 * @extends Factory<BondedEntryRecord>
 */
final class BondedEntryFactory extends Factory
{
    protected $model = BondedEntryRecord::class;

    public function definition(): array
    {
        $reference = 'BOND-'.str_pad((string) $this->faker->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'id' => BondedEntryId::generate()->toString(),
            'reference' => $reference,
            'bonded_node_id' => Uuid::generate()->value,
            'supplier_id' => null,
            'purchase_order_number' => null,
            'currency' => 'BOB',
            'incoterm' => 'CIF',
            'destination_warehouse_id' => Uuid::generate()->value,
            'deadline' => now()->addDays($this->faker->numberBetween(1, 40))->format('Y-m-d'),
            'lines' => [
                [
                    'sku' => 'DIS-'.$this->faker->unique()->numerify('####'),
                    'quantity' => $this->faker->numberBetween(1, 50),
                    'unit_cost_cents' => $this->faker->numberBetween(1000, 500000),
                ],
            ],
            'documents' => [],
            'status' => 'in_bond',
        ];
    }

    /**
     * Entrada ya nacionalizada (terminal).
     */
    public function nationalized(): self
    {
        return $this->state(fn (): array => ['status' => 'nationalized']);
    }
}
