<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se le asignó (o reasignó) geometría espacial a una ubicación: posición, tamaño y capacidad del bin dentro
 * de la envolvente del nodo (OLA VI, F11.1). Lo consume el gemelo 3D del almacén y el slotting.
 */
final readonly class LocationGeometryAssigned extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $code,
        public float $x,
        public float $y,
        public float $z,
        public float $w,
        public float $d,
        public float $h,
        public ?float $maxWeightKg,
        public ?float $maxVolumeM3,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.location_geometry_assigned';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'pos_x' => $this->x,
            'pos_y' => $this->y,
            'pos_z' => $this->z,
            'dim_w' => $this->w,
            'dim_d' => $this->d,
            'dim_h' => $this->h,
            'max_weight_kg' => $this->maxWeightKg,
            'max_volume_m3' => $this->maxVolumeM3,
        ];
    }
}
