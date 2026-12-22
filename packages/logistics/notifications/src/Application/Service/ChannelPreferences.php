<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Service;

use Logistics\Notifications\Domain\Contract\ChannelPreferenceRepository;
use Logistics\Notifications\Domain\ValueObject\CascadePolicy;
use Throwable;

/**
 * Aplica las PREFERENCIAS de canal del cliente (I4) a la política de cascada resuelta por las reglas del
 * tipo de mensaje: retira los canales que el cliente rechazó (opt-out) conservando el orden del resto.
 *
 * TRANSPARENTE por defecto: sin `customerKey` (origen que no identifica al cliente) o sin preferencias
 * configuradas, devuelve la MISMA política sin tocarla (se comporta igual que hoy). Fail-open: si la
 * lectura de preferencias falla, no altera la política (no se deja de notificar por un problema de datos).
 *
 * RESPALDO TRANSACCIONAL: si el cliente rechazó TODOS los canales de la cascada, igual se conserva el
 * PRIMER canal original (el push por topic del envío, sin PII) para no perder el hito transaccional del
 * pedido; las preferencias podan los canales de respaldo, no silencian la entrega del propio pedido.
 */
final readonly class ChannelPreferences
{
    public function __construct(
        private ChannelPreferenceRepository $preferences,
    ) {}

    public function apply(CascadePolicy $policy, ?string $customerKey): CascadePolicy
    {
        if ($customerKey === null || $customerKey === '') {
            return $policy;
        }

        try {
            $disabled = $this->preferences->disabledChannelsFor($customerKey);
        } catch (Throwable) {
            return $policy;
        }

        $pruned = $policy->withoutChannels($disabled);
        if ($pruned !== null) {
            return $pruned;
        }

        // Rechazó todos los canales: se conserva el primero original (entrega transaccional mínima).
        return CascadePolicy::of([$policy->first()], $policy->escalateWhen);
    }
}
