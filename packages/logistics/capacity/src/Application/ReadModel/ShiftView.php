<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\ReadModel;

/**
 * Modelo de lectura de un turno de servicio: identidad, nombre legible y ventana horaria en HH:MM.
 * Forma plana y primitiva, lista para la UI, la API u otros contextos. No expone el objeto de dominio.
 */
final readonly class ShiftView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $startsAt,
        public string $endsAt,
    ) {}

    /**
     * @return array{id: string, name: string, starts_at: string, ends_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
        ];
    }
}
