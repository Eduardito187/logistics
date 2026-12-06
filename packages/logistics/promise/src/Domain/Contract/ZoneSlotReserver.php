<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\Contract;

use Logistics\Promise\Domain\ValueObject\DeliverySlot;

/**
 * Puerto hacia el contexto de capacidad para tomar y soltar cupo de una franja por ZONA (eje alternativo
 * al municipio, F7-zonas).
 *
 * Es el análogo de MunicipalitySlotReserver pero sobre el eje zona. Reservar consume UNA entrega del cupo
 * de la zona para esa fecha y franja; liberar la devuelve. El descuento real lo hace `logistics/capacity`
 * con lock pesimista detrás de este contrato; este contexto no importa ese package. El cruce es por el bus
 * y por primitivos.
 */
interface ZoneSlotReserver
{
    /**
     * Intenta reservar un cupo en la franja de la zona. Devuelve true si quedó reservado, false si ya no
     * había cupo (agotado o inexistente para esa zona/fecha/franja).
     */
    public function reserve(string $zoneId, DeliverySlot $slot): bool;

    /**
     * Libera el cupo previamente reservado en la franja de la zona. No falla si no había reserva.
     */
    public function release(string $zoneId, DeliverySlot $slot): void;
}
