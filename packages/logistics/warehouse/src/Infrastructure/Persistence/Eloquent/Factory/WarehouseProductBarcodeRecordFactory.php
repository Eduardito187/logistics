<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Factory;

use Illuminate\Database\Eloquent\Factories\Factory;
use Logistics\Warehouse\Domain\ValueObject\ProductBarcodeId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;

/**
 * Fábrica del mapeo código de barras → SKU para seeders de demo y pruebas Feature.
 *
 * @extends Factory<WarehouseProductBarcodeRecord>
 */
final class WarehouseProductBarcodeRecordFactory extends Factory
{
    protected $model = WarehouseProductBarcodeRecord::class;

    public function definition(): array
    {
        return [
            'id' => ProductBarcodeId::generate()->toString(),
            // EAN-13 de demo: 13 dígitos (numérico, como un código de barras real).
            'barcode' => (string) $this->faker->unique()->numerify('#############'),
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'node_id' => null,
        ];
    }

    /**
     * Mapeo de un código y SKU concretos.
     */
    public function mapping(string $barcode, string $sku): self
    {
        return $this->state(fn (): array => [
            'barcode' => strtoupper(trim($barcode)),
            'sku' => trim($sku),
        ]);
    }
}
