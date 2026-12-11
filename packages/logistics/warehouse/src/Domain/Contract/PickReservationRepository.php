<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;

/**
 * Puerto de persistencia de las reservas de picking identificables (lado de ESCRITURA, W-002/W-088). La
 * implementación vive en Infrastructure.
 */
interface PickReservationRepository
{
    public function nextIdentity(): PickReservationId;

    /**
     * Upsert de la reserva por id.
     */
    public function save(PickReservation $reservation): void;

    /**
     * Reserva por su referencia de pick (clave de idempotencia), o null si ese `pick_ref` no existe todavía.
     * Dentro de una transacción debe tomar el lock pesimista de la fila para serializar reintentos concurrentes.
     */
    public function findByPickRef(string $pickRef): ?PickReservation;

    /**
     * Reservas VIVAS (status active) cuyo vencimiento ya pasó respecto a `$now`, para el barrido de
     * expiración (W-021). Debe usar `FOR UPDATE SKIP LOCKED` para que varios barridos corran en paralelo sin
     * pisarse ni procesar dos veces la misma reserva.
     *
     * @return list<PickReservation>
     */
    public function dueForExpiry(DateTimeImmutable $now, int $limit = 200): array;
}
