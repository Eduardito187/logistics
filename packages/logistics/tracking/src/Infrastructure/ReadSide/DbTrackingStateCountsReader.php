<?php

declare(strict_types=1);

namespace Logistics\Tracking\Infrastructure\ReadSide;

use Illuminate\Database\ConnectionResolverInterface;
use Logistics\Tracking\Application\Contract\TrackingStateCountsReader;
use stdClass;
use Throwable;

/**
 * Conteos vivos por estado visible sobre `tracking_shipments`, con el query builder: una sola agrupación
 * `GROUP BY status`. La columna `status` está indexada, así que el conteo es barato aun con millones de
 * filas.
 *
 * TOLERANTE: ante cualquier fallo (o tabla ausente) devuelve un mapa vacío; el handler asume 0 por estado.
 */
final readonly class DbTrackingStateCountsReader implements TrackingStateCountsReader
{
    public function __construct(
        private ConnectionResolverInterface $connections,
    ) {}

    public function countsByStatus(): array
    {
        try {
            $rows = $this->connections->connection()->table('tracking_shipments')
                ->groupBy('status')
                ->selectRaw('status, COUNT(*) AS total')
                ->get();
        } catch (Throwable) {
            return [];
        }

        $counts = [];
        foreach ($rows as $row) {
            if (!$row instanceof stdClass) {
                continue;
            }
            // El estado se guarda ya en mayúsculas (valor del enum); normalizamos por las dudas.
            $counts[strtoupper((string) $row->status)] = (int) $row->total;
        }

        return $counts;
    }
}
