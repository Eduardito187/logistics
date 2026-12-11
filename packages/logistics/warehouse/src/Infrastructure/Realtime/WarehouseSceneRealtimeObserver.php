<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Realtime;

use Illuminate\Support\Facades\Cache;
use Logistics\Outbox\Application\Contract\OutboxObserver;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Warehouse\Infrastructure\Outbox\WarehouseLayoutCacheInvalidator;
use Throwable;

/**
 * Observador del outbox (RT-001): cuando pasa un hecho que cambia la ESCENA del gemelo de un nodo (ocupación,
 * geometría o picking de sus bins), encola la señal de tiempo real `warehouse.scene_updated` para ese nodo.
 * Mismo patrón que {@see WarehouseLayoutCacheInvalidator}: reacciona
 * a los mismos hechos que invalidan la caché de layout, así la señal y la caché quedan en fase (al llegar la
 * señal, la caché ya está invalidada y la próxima lectura de escena es fresca).
 *
 * Es OBSERVADOR (no reactor): corre DESPUÉS de persistir el desenlace del mensaje, aislado en try/catch por el
 * relay; nunca cambia el despacho, los reintentos ni el dead-letter. Solo ENCOLA
 * {@see BroadcastWarehouseSceneUpdated}; no consulta la base ni habla con el servidor de sockets. Anti-ráfaga
 * POR NODO: varios hechos seguidos del mismo nodo se avisan una sola vez por ventana corta. Verlo más de una
 * vez (reintentos del outbox) es inocuo: la señal es «volvé a pedir la escena». Sin transporte de tiempo real
 * no hace nada. Octane-safe: `final readonly`, sin estado, se instancia por request.
 */
final readonly class WarehouseSceneRealtimeObserver implements OutboxObserver
{
    /**
     * Hechos que cambian la ocupación/geometría/picking de los bins de un nodo (y por tanto su escena 3D).
     * `warehouse.stock_transferred` se trata aparte (afecta a DOS nodos).
     *
     * @var list<string>
     */
    public const EVENTS = [
        'warehouse.product_located',
        'warehouse.location_inventory_adjusted',
        'warehouse.pick_reserved',
        'warehouse.pick_confirmed',
        'warehouse.pick_reservation_released',
        'warehouse.cycle_count_recorded',
        'warehouse.location_geometry_assigned',
        'warehouse.location_created',
    ];

    private const string TRANSFER_EVENT = 'warehouse.stock_transferred';

    private const string KEY_PREFIX = 'warehouse:realtime:scene-signal:';

    public function observe(OutboxMessage $message): void
    {
        try {
            if (!WarehouseRealtime::enabled()) {
                return;
            }

            $eventName = $message->eventName();
            foreach ($this->nodesFor($eventName, $message->payload()) as $nodeId) {
                $this->signal($nodeId, $eventName);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Nodos a avisar por el hecho: el `node_id` del payload para los hechos de un solo nodo; origen y destino
     * para la transferencia; ninguno si el hecho no cambia la escena.
     *
     * @param  array<string, mixed> $payload
     * @return list<string>
     */
    private function nodesFor(string $eventName, array $payload): array
    {
        if ($eventName === self::TRANSFER_EVENT) {
            $nodes = [];
            foreach (['origin_node_id', 'destination_node_id'] as $field) {
                $nodeId = self::str($payload[$field] ?? null);
                if ($nodeId !== null && !in_array($nodeId, $nodes, true)) {
                    $nodes[] = $nodeId;
                }
            }

            return $nodes;
        }

        if (!in_array($eventName, self::EVENTS, true)) {
            return [];
        }

        $nodeId = self::str($payload['node_id'] ?? null);

        return $nodeId === null ? [] : [$nodeId];
    }

    private function signal(string $nodeId, string $reason): void
    {
        $window = WarehouseRealtime::debounceSeconds();

        // Dentro de la ventana ya hay una señal en camino para este nodo.
        if (!Cache::add(self::KEY_PREFIX.$nodeId, true, $window)) {
            return;
        }

        BroadcastWarehouseSceneUpdated::dispatch($nodeId, $reason)->delay($window);
    }

    private static function str(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
