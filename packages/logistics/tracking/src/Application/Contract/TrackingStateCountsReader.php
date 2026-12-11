<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Contract;

/**
 * Lado de LECTURA (CQRS) de los conteos vivos por estado visible del seguimiento. La implementación vive en
 * Infrastructure y agrupa `tracking_shipments` por `status` con el query builder.
 *
 * TOLERANTE: ante cualquier fallo (o tabla ausente) devuelve un mapa vacío, para que el diagrama de flujo de
 * estados del admin nunca reciba una excepción.
 */
interface TrackingStateCountsReader
{
    /**
     * Conteo de envíos por código de estado visible (p. ej. ['ON_THE_WAY' => 12, 'DELIVERED' => 340]).
     * Solo incluye los estados con al menos un envío; el resto se asume 0.
     *
     * @return array<string, int>
     */
    public function countsByStatus(): array;
}
