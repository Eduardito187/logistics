<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Contract;

/**
 * Puerto de lectura/escritura de los turnos de servicio de un transportista por municipio (OLA 2.3). La
 * implementación (lado lectura CQRS sobre `carrier_service_shifts`) vive en Infrastructure.
 */
interface CarrierServiceShifts
{
    /**
     * Ids de turno (catálogo de capacity, scope 'carrier') que el transportista atiende en el municipio.
     * Vacío = sin configurar (la programación falla-open: no bloquea).
     *
     * @return list<string>
     */
    public function shiftIdsFor(string $carrierId, string $municipality): array;

    /**
     * Configura (idempotente) que el transportista atiende un turno en un municipio.
     */
    public function set(string $carrierId, string $municipality, string $shiftId): void;

    /**
     * Turnos configurados del transportista (para el admin): pares municipio → turno.
     *
     * @return list<array{municipality: string, shift_id: string}>
     */
    public function allFor(string $carrierId): array;
}
