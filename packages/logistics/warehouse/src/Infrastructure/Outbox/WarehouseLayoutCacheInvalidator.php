<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Outbox;

use Logistics\Outbox\Application\Contract\OutboxObserver;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;

/**
 * Observador del outbox que INVALIDA la caché del layout 3D (W-068) cuando un hecho cambia el layout de un
 * nodo: sube la "generación" del nodo, con lo que su entrada cacheada deja de consultarse y se recalcula en
 * la próxima apertura del visor. Reacciona a los eventos que alteran la ocupación o la geometría de los bins.
 *
 * Es OBSERVADOR (no reactor): corre DESPUÉS de persistir el desenlace del mensaje, aislado en try/catch por el
 * relay; nunca cambia el despacho, los reintentos ni el dead-letter. IDEMPOTENTE: subir la generación de más
 * (p. ej. en un reintento del mismo mensaje) solo cuesta un recálculo, nunca una lectura obsoleta. Liviano: no
 * hace I/O externo, solo un incremento en el store de caché.
 */
final readonly class WarehouseLayoutCacheInvalidator implements OutboxObserver
{
    /** Hechos que cambian la ocupación o la geometría de los bins de un nodo (y por tanto su layout 3D). */
    private const array LAYOUT_EVENTS = [
        'warehouse.product_located',
        'warehouse.location_inventory_adjusted',
        'warehouse.pick_confirmed',
        'warehouse.location_geometry_assigned',
        'warehouse.location_created',
    ];

    public function __construct(
        private WarehouseLayoutCache $cache,
    ) {}

    public function observe(OutboxMessage $message): void
    {
        if (!in_array($message->eventName(), self::LAYOUT_EVENTS, true)) {
            return;
        }

        $nodeId = $message->payload()['node_id'] ?? null;
        if (!is_string($nodeId) || $nodeId === '') {
            return;
        }

        $this->cache->bump($nodeId);
    }
}
