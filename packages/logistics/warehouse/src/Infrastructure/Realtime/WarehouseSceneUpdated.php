<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Realtime;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Logistics\Shared\Presentation\Realtime\RealtimeChannels;

/**
 * Evento de BROADCAST: cambió la escena del gemelo de un nodo (bins/stock/picking). Para el visor 3D y los
 * mapas, que se actualizan sin recargar (RT-001).
 *
 * Viaja por los canales del tema `warehouse` que cubren al nodo: `warehouse.all` (oficina) y
 * `warehouse.node.<uuid>` (quien opera ese nodo), siempre privados. Es solo la SEÑAL para que el cliente
 * vuelva a pedir la escena (o el chunk afectado): el contenido NUNCA viaja por el socket (igual que el resto
 * del tiempo real de la plataforma). Se difunde por la COLA (`ShouldBroadcast`) y con un solo intento:
 * best-effort; si el servidor de sockets no está, la señal se pierde sin reintentos (el cliente conserva su
 * refresco por tiempo como respaldo).
 *
 * Carga: `{"node_id": "<uuid>", "reason": "<evento origen>"}`.
 */
final class WarehouseSceneUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    /** Nombre del evento en el cliente (desacoplado del FQCN). */
    public const string NAME = WarehouseRealtime::EVENT;

    /** Tope de canales por evento (límite del protocolo Pusher). */
    public const int MAX_CHANNELS = 100;

    /** Un solo intento: es best-effort. */
    public int $tries = 1;

    public int $timeout = 15;

    public function __construct(
        public readonly string $nodeId,
        public readonly string $reason,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [];
        $names = RealtimeChannels::forEntity(WarehouseRealtime::TOPIC, ['node' => $this->nodeId]);
        foreach (array_slice($names, 0, self::MAX_CHANNELS) as $channel) {
            if ($channel !== '') {
                $channels[] = new PrivateChannel($channel);
            }
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    /**
     * @return array{node_id: string, reason: string}
     */
    public function broadcastWith(): array
    {
        return ['node_id' => $this->nodeId, 'reason' => $this->reason];
    }

    /** Cola del trabajo de difusión: la misma de los avisos (su nombre real sale de la config). */
    public function broadcastQueue(): string
    {
        return (string) config('observability.metrics.queues.notifications', 'notifications');
    }
}
