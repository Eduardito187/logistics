<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\ReadModel;

use Logistics\Planning\Domain\ValueObject\LoadItem;

/**
 * Datos crudos para planificar la carga 3D de UN camión en UN día, resueltos por la Infrastructure
 * (TruckLoadDataProvider): la foto del cajón del vehículo (placa, medidas interiores en cm y capacidad) y
 * los bultos a cargar (del plan de ese día), ya traducidos a ítems de dominio con sus medidas del catálogo.
 *
 * `planExists` distingue "no hay plan ese día para ese camión" (cajón sin contenido) de "hay plan pero sin
 * bultos con líneas". Dato de transporte Application → no cruza al dominio.
 */
final readonly class TruckLoadData
{
    /**
     * @param list<LoadItem> $items bultos a cargar (del plan del día), con medidas del catálogo
     */
    public function __construct(
        public string $plate,
        public ?float $cargoLengthCm,
        public ?float $cargoWidthCm,
        public ?float $cargoHeightCm,
        public float $capacityKg,
        public float $capacityM3,
        public array $items,
        public bool $planExists,
    ) {}
}
