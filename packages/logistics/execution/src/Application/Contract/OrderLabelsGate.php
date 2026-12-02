<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Contract;

/**
 * Puerta (solo lectura) hacia el contexto de etiquetas: ¿el pedido del envío tiene al menos una etiqueta
 * emitida? La ejecución la usa al despachar para AVISAR (y, si se configura, bloquear) cuando un envío sale
 * sin etiqueta. Execution no conoce el dominio de labels: lo lee por este puerto y por primitivos.
 */
interface OrderLabelsGate
{
    /**
     * ¿El pedido del envío tiene alguna etiqueta emitida? Tolerante: ante indisponibilidad de la tabla de
     * etiquetas devuelve true (no se asume «falta» por un problema de infraestructura; el aviso/bloqueo es
     * una guarda adicional, no debe dispararse por un error de lectura).
     */
    public function hasLabelsForShipment(string $shipmentId): bool;
}
