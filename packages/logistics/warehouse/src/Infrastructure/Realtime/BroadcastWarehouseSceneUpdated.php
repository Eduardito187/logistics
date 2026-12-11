<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Realtime;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Emite `warehouse.scene_updated` para un nodo cuya escena cambió, fuera del request (cola `notifications`) y
 * tras la ventana anti-ráfaga. Así la señal sale una vez que el cambio ya está confirmado y la próxima
 * lectura de escena del cliente lo ve.
 *
 * - Un solo intento: best-effort; un error queda en el log y no se reintenta.
 * - Sin transporte de tiempo real no hace nada.
 */
final class BroadcastWarehouseSceneUpdated implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly string $nodeId,
        public readonly string $reason,
    ) {
        $this->onQueue((string) config('observability.metrics.queues.notifications', 'notifications'));
    }

    public function handle(): void
    {
        if (!WarehouseRealtime::enabled()) {
            return;
        }

        try {
            WarehouseSceneUpdated::dispatch($this->nodeId, $this->reason);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
