<?php

declare(strict_types=1);

namespace Logistics\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;

/**
 * Fábrica de órdenes de compra para seeders de demo y pruebas Feature.
 *
 * @extends Factory<PurchaseOrderRecord>
 */
final class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrderRecord::class;

    public function definition(): array
    {
        $number = 'PO-'.str_pad((string) $this->faker->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'id' => PurchaseOrderId::generate()->toString(),
            'number' => $number,
            'supplier_id' => SupplierId::generate()->toString(),
            'currency' => 'BOB',
            'incoterm' => 'EXW',
            'status' => 'draft',
            'lines' => [
                [
                    'sku' => 'DIS-'.$this->faker->unique()->numerify('####'),
                    'quantity' => $this->faker->numberBetween(1, 50),
                    'unit_cost_cents' => $this->faker->numberBetween(1000, 500000),
                    'received_quantity' => 0,
                ],
            ],
        ];
    }

    /**
     * Orden aprobada (lista para recibir).
     */
    public function approved(): self
    {
        return $this->state(fn (): array => ['status' => 'approved']);
    }
}
