<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Reschedule;

/**
 * Fecha + ventana de entrega ya RESUELTAS para una reprogramación: el resultado de aplicar un preset
 * ("siguiente día" / "siguiente turno" / "hora puntual") o un turno sobre el calendario y los turnos
 * del municipio. Forma primitiva (fecha `Y-m-d`, horas `H:i`) lista para alimentar el comando de dominio.
 */
final readonly class ResolvedSchedule
{
    public function __construct(
        public string $date,
        public string $windowStart,
        public string $windowEnd,
    ) {}

    /**
     * @return array{new_date: string, window_start: string, window_end: string}
     */
    public function toArray(): array
    {
        return [
            'new_date' => $this->date,
            'window_start' => $this->windowStart,
            'window_end' => $this->windowEnd,
        ];
    }
}
