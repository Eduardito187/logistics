<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento de BROADCAST: se publicó un mensaje directo en un hilo del que esta persona es participante.
 *
 * Viaja por el canal privado del usuario (`private-user.{id}`, el mismo que `inbox.updated`, autorizado en
 * routes/channels.php solo al propio usuario) con el nombre estable `staff.message` y la carga MÍNIMA
 * `{thread_id}`. Es solo el AVISO de que el hilo cambió: la app vuelve a pedir el hilo y la bandeja. El
 * contenido del mensaje NUNCA viaja por el socket (igual que el aviso interno), para no filtrar PII.
 *
 * Se difunde por la COLA (`ShouldBroadcast`, nunca `ShouldBroadcastNow`): nada de I/O externo en el request.
 * Un solo intento a propósito (best-effort). Con `BROADCAST_CONNECTION=null|log` no emite.
 */
final class StaffMessagePosted implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    /** Nombre del evento en el cliente (desacoplado del FQCN). */
    public const NAME = 'staff.message';

    /** Intentos del trabajo de difusión: uno, es best-effort. */
    public int $tries = 1;

    /** Tope en segundos del trabajo de difusión. */
    public int $timeout = 15;

    public function __construct(
        public readonly int $userId,
        public readonly string $threadId,
    ) {}

    /**
     * Nombre del canal SIN el prefijo `private-` (el que se declara en routes/channels.php).
     */
    public static function channelName(int $userId): string
    {
        return 'user.'.$userId;
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelName($this->userId))];
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    /**
     * @return array{thread_id: string}
     */
    public function broadcastWith(): array
    {
        return ['thread_id' => $this->threadId];
    }

    /**
     * Cola del trabajo de difusión: la misma de los avisos (su nombre real sale de la config).
     */
    public function broadcastQueue(): string
    {
        return (string) config('observability.metrics.queues.notifications', 'notifications');
    }
}
