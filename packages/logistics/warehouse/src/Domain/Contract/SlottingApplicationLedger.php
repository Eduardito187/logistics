<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\SlottingApplication;

/**
 * Puerto del registro de aplicaciones de auto-slotting (B2): la CLAVE DE IDEMPOTENCIA del lazo. Guarda qué
 * propuestas ya se aplicaron (por `moveKey` estable) junto con su métrica de ahorro, para que reaplicar la
 * misma propuesta NO mueva stock dos veces. La implementación vive en Infrastructure.
 *
 * El protocolo es "reservar antes de mover": se reserva la clave (insert idempotente, se confirma en la misma
 * fila) ANTES de ejecutar el put-away real; si el movimiento falla, se libera la reserva. Así el modo de falla
 * seguro es NO mover (o mover de menos), nunca mover de más sobre stock real.
 */
interface SlottingApplicationLedger
{
    /**
     * Reserva y registra la aplicación de un movimiento (insert idempotente por `moveKey`). Devuelve `true` si
     * la clave era nueva (hay que ejecutar el put-away) o `false` si ya estaba aplicada/reservada (no reaplicar).
     */
    public function claim(SlottingApplication $application): bool;

    /**
     * Libera la reserva de una clave cuando el put-away falló, para que la propuesta pueda reintentarse luego.
     * Best-effort: nunca propaga el error de borrado.
     */
    public function release(string $moveKey): void;
}
