<?php

declare(strict_types=1);

namespace Logistics\Outbox\Application\Watchdog;

/**
 * Resultado de una corrida del watchdog del outbox (B5).
 *
 * - detected: cuántos mensajes atascados se encontraron.
 * - redriven: cuántos se re-disponibilizaron (0 cuando el auto-redrive está apagado: modo solo-detección).
 * - autoRedrive: si la corrida tenía el remedio habilitado (gating por config).
 */
final readonly class RedriveStuckResult
{
    public function __construct(
        public int $detected,
        public int $redriven,
        public bool $autoRedrive,
    ) {}

    /**
     * ¿Hay mensajes atascados que aún NO se remediaron? Verdadero cuando el watchdog solo detecta
     * (flag apagado) y encontró atascados: el comando usa esto para alarmar con exit != 0, como health.
     */
    public function hasUnresolved(): bool
    {
        return $this->detected > $this->redriven;
    }
}
