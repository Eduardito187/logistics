<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Execution\Application\Contract\OrderLabelsGate;
use Throwable;

/**
 * Lee si el pedido de un envío tiene etiquetas emitidas, por el query builder (solo lectura, sin acoplar el
 * dominio de labels). Cruza `labels_emitted.order_id` con el `order_reference`/`external_id` del envío (misma
 * convención que el enricher de etiquetas).
 *
 * Fail-OPEN a propósito: ante cualquier error (tabla ausente, contexto caído) devuelve true. El aviso/bloqueo
 * de despacho sin etiqueta es una guarda adicional; un problema leyendo la tabla NO debe marcar «sin etiqueta»
 * ni, peor, trabar una salida.
 */
final readonly class DbOrderLabelsGate implements OrderLabelsGate
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function hasLabelsForShipment(string $shipmentId): bool
    {
        if (trim($shipmentId) === '') {
            return true;
        }

        try {
            return $this->connection->table('labels_emitted as l')
                ->join('shipments as s', function ($join): void {
                    $join->on('l.order_id', '=', 's.order_reference')
                        ->orOn('l.order_id', '=', 's.external_id');
                })
                ->where('s.id', $shipmentId)
                ->exists();
        } catch (Throwable) {
            return true;
        }
    }
}
