<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * Fábrica de ubicaciones de almacén para seeders de demo y pruebas Feature.
 *
 * El id es un UUID v7 real (vía el id tipado del dominio) para coincidir con producción. El código se
 * arma legible desde la ruta física.
 *
 * @extends Factory<WarehouseLocationRecord>
 */
final class WarehouseLocationRecordFactory extends Factory
{
    protected $model = WarehouseLocationRecord::class;

    public function definition(): array
    {
        $zone = $this->faker->randomElement(['A', 'B', 'C']);
        $aisle = str_pad((string) $this->faker->numberBetween(1, 20), 2, '0', STR_PAD_LEFT);
        $rack = str_pad((string) $this->faker->numberBetween(1, 9), 2, '0', STR_PAD_LEFT);
        $bin = $this->faker->randomElement(['A', 'B', 'C', 'D']);

        return [
            'id' => WarehouseLocationId::generate()->toString(),
            'node_id' => Uuid::generate()->value,
            'code' => "{$zone}-{$aisle}-{$rack}-{$bin}",
            'zone' => $zone,
            'aisle' => $aisle,
            'rack' => $rack,
            'bin' => $bin,
            'active' => true,
        ];
    }

    /**
     * Ubicación inactiva (fuera de uso).
     */
    public function inactive(): self
    {
        return $this->state(fn (): array => ['active' => false]);
    }

    /**
     * Ubicación de un nodo concreto.
     */
    public function forNode(string $nodeId): self
    {
        return $this->state(fn (): array => ['node_id' => $nodeId]);
    }
}
