<?php

declare(strict_types=1);

namespace Logistics\Service\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Model\ServiceOrderRecord;

/**
 * Fábrica de órdenes de servicio para seeders de demo y pruebas Feature. Genera el id como UUID v7 real
 * (id tipado del dominio) y un código legible único, para coincidir con lo que produce el repositorio.
 *
 * @extends Factory<ServiceOrderRecord>
 */
final class ServiceOrderRecordFactory extends Factory
{
    protected $model = ServiceOrderRecord::class;

    public function definition(): array
    {
        return [
            'id' => ServiceOrderId::generate()->toString(),
            'code' => 'SVC-'.$this->faker->unique()->numerify('######'),
            'type' => 'install',
            'customer_name' => $this->faker->name(),
            'customer_id' => null,
            'address' => $this->faker->streetAddress(),
            'origin_kind' => null,
            'origin_reference' => null,
            'technician_id' => null,
            'scheduled_date' => now()->addDay()->format('Y-m-d'),
            'window' => 'morning',
            'status' => 'scheduled',
            'evidence_photos' => null,
        ];
    }

    /**
     * Orden con técnico asignado.
     */
    public function withTechnician(string $technicianId): self
    {
        return $this->state(fn (): array => [
            'technician_id' => $technicianId,
        ]);
    }
}
