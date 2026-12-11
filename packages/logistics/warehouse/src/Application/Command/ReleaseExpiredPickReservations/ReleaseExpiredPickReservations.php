<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations;

use Logistics\Shared\Application\Command\Command;

/**
 * Barrido de reservas de picking VENCIDAS (W-021): libera el disponible retenido por reservas cuyo TTL ya
 * pasó. Pensado para el scheduler (su registro en routes/console.php lo hace el coordinador). `limit` acota
 * el lote por corrida para que el barrido sea liviano y pueda correr a menudo; varios barridos en paralelo no
 * se pisan (el repositorio toma el lote con FOR UPDATE SKIP LOCKED).
 */
final readonly class ReleaseExpiredPickReservations implements Command
{
    public function __construct(
        public int $limit = 200,
    ) {}
}
