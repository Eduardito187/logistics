<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\Watchdog;

use DateInterval;
use Logistics\Outbox\Domain\Contract\StuckMessageGateway;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Watchdog de self-healing del outbox (B5): detecta mensajes ATASCADOS y, si está habilitado, los
 * re-disponibiliza (redrive) para que el pump los vuelva a drenar.
 *
 * A diferencia de `outbox:health`, que solo ALARMA sobre lag/backlog/dead-letter, el watchdog REMEDIA:
 * cuando un worker leaseó un mensaje y murió (o el backlog dejó de avanzar), el mensaje queda despachable
 * con su `availableAt` vencido hace rato pero nadie lo toma. El watchdog lo vuelve a poner disponible YA.
 *
 * Gating conservador: el remedio va detrás del flag `auto_redrive` (default FALSE). Con el flag apagado,
 * la corrida SOLO detecta (como health); con el flag encendido, re-disponibiliza. La detección y el
 * redrive respetan `attempts`/backoff (nunca reinician el contador) y jamás tocan estados terminales.
 */
final readonly class RedriveStuckMessages
{
    public function __construct(
        private StuckMessageGateway $gateway,
        private Clock $clock,
    ) {}

    /**
     * Corre el watchdog.
     *
     * @param int  $stuckAfterSeconds Segundos de `availableAt` vencido para considerar atascado un mensaje.
     * @param bool $autoRedrive       Si está habilitado el remedio (gating por config).
     * @param int  $limit             Máximo de mensajes a re-disponibilizar por corrida (lote acotado).
     */
    public function handle(int $stuckAfterSeconds, bool $autoRedrive, int $limit): RedriveStuckResult
    {
        $now = $this->clock->now();
        // Umbral: un mensaje está atascado si su availableAt quedó en el pasado por más de este margen.
        // El margen generoso evita tomar mensajes que de verdad están en vuelo (lease vigente, futuro).
        $threshold = $now->sub(new DateInterval('PT'.max(0, $stuckAfterSeconds).'S'));

        $detected = $this->gateway->countStuck($threshold);

        if (!$autoRedrive || $detected === 0) {
            return new RedriveStuckResult($detected, 0, $autoRedrive);
        }

        $redriven = $this->gateway->redriveStuck($threshold, $now, $limit);

        return new RedriveStuckResult($detected, $redriven, $autoRedrive);
    }
}
