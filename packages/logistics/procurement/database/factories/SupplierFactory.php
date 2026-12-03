<?php

declare(strict_types=1);

namespace Logistics\Procurement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Procurement\Domain\ValueObject\SupplierId;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;

/**
 * Fábrica de proveedores para seeders de demo y pruebas Feature.
 *
 * Genera el id como UUID v7 real (vía el id tipado del dominio) para que coincida con producción.
 *
 * @extends Factory<SupplierRecord>
 */
final class SupplierFactory extends Factory
{
    protected $model = SupplierRecord::class;

    public function definition(): array
    {
        return [
            'id' => SupplierId::generate()->toString(),
            'legal_name' => $this->faker->unique()->company(),
            'tax_id' => 'NIT-'.$this->faker->unique()->numerify('#######'),
            'country' => 'BO',
            'currency' => 'BOB',
            'default_incoterm' => 'EXW',
            'status' => 'active',
            'contact_name' => $this->faker->name(),
            'contact_email' => $this->faker->unique()->companyEmail(),
            'contact_phone' => $this->faker->numerify('7#######'),
        ];
    }

    /**
     * Proveedor suspendido.
     */
    public function suspended(): self
    {
        return $this->state(fn (): array => ['status' => 'suspended']);
    }
}
