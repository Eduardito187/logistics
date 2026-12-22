<?php

declare(strict_types=1);

namespace Logistics\Notifications\Domain\Contract;

use Logistics\Notifications\Domain\ValueObject\Channel;

/**
 * Puerta de persistencia de las PREFERENCIAS de canal por cliente (I4): qué canales rechazó (opt-out) un
 * cliente. El dominio la define; la implementación Eloquent vive en Infrastructure.
 *
 * El modelo es opt-out explícito y TRANSPARENTE por defecto: si un cliente no tiene ninguna fila, no hay
 * canales deshabilitados y la cascada se comporta igual que hoy. La clave del cliente (`customerKey`) es
 * el identificador que declara el canal/origen del aviso (p. ej. `customer_id`); nunca sale del envío.
 */
interface ChannelPreferenceRepository
{
    /**
     * Canales que el cliente RECHAZÓ (opt-out). Lista vacía si el cliente no configuró preferencias
     * (comportamiento por defecto: todos los canales habilitados). Tolerante: ante error de lectura
     * devuelve lista vacía para no alterar el envío (fail-open hacia "sin preferencias").
     *
     * @return list<Channel>
     */
    public function disabledChannelsFor(string $customerKey): array;

    /**
     * Fija la preferencia del cliente para un canal: opt-out (rechazado) u opt-in (habilitado). Upsert
     * por (customerKey, channel).
     */
    public function setPreference(string $customerKey, Channel $channel, bool $optedOut): void;

    /**
     * Mapa canal → opt-out del cliente (solo los canales que configuró). Para el panel/app de preferencias.
     *
     * @return array<string, bool>
     */
    public function preferencesFor(string $customerKey): array;
}
