<?php

declare(strict_types=1);

namespace Logistics\Labels\Infrastructure\ReadModel;

use Illuminate\Database\Connection;
use Logistics\Labels\Application\Contract\MissingLabelOrdersReader;
use Throwable;

/**
 * Lee por el query builder (solo lectura, tolerante, sin acoplar dominios) los pedidos ACTIVOS autorizados
 * para despacho pero SIN etiquetas emitidas.
 *
 * Autorizado = el envío tiene una parada vigente en la ruta de un camión (no RESCHEDULED) o una entrega en
 * curso (ni DELIVERED ni FAILED). Activo = el envío no está en estado terminal (DELIVERED/FAILED/CANCELLED):
 * emitir etiquetas de un pedido ya cerrado no aporta. «Sin etiquetas» = no hay fila en `labels_emitted` cuyo
 * `order_id` matchee el `order_reference` NI el `external_id` del envío (misma convención que el enricher).
 *
 * Devuelve la referencia que entiende EmitOrderLabels: `order_reference` (agrega hermanos de multishipping)
 * y, si falta, `external_id`. Ante cualquier error (tabla de otro contexto ausente), devuelve [] en vez de
 * romper: es una red de seguridad, no debe tumbar el cron.
 */
final readonly class DbMissingLabelOrdersReader implements MissingLabelOrdersReader
{
    /** Estado de la parada que la saca de la ruta sin atenderse (espejo de RouteStopStatus). */
    private const string STOP_RESCHEDULED = 'RESCHEDULED';

    /** @var list<string> Estados terminales del envío: no necesitan etiqueta retroactiva. */
    private const array SHIPMENT_TERMINAL = ['DELIVERED', 'FAILED', 'CANCELLED'];

    /** @var list<string> Estados terminales de la entrega: ya no está «en curso». */
    private const array DELIVERY_TERMINAL = ['DELIVERED', 'FAILED'];

    public function __construct(
        private Connection $connection,
    ) {}

    public function ordersNeedingLabels(int $limit): array
    {
        try {
            $query = $this->connection->table('shipments as s')
                ->whereNotIn('s.status', self::SHIPMENT_TERMINAL)
                ->where(function ($q): void {
                    // En la ruta de un camión (parada vigente)…
                    $q->whereExists(function ($sub): void {
                        $sub->from('execution_driver_route_stops as st')
                            ->whereColumn('st.shipment_id', 's.id')
                            ->where('st.status', '!=', self::STOP_RESCHEDULED);
                    })
                        // …o con una entrega en curso.
                        ->orWhereExists(function ($sub): void {
                            $sub->from('execution_deliveries as d')
                                ->whereColumn('d.shipment_id', 's.id')
                                ->whereNotIn('d.status', self::DELIVERY_TERMINAL);
                        });
                })
                // Sin ninguna etiqueta emitida para el pedido (por order_reference o external_id).
                ->whereNotExists(function ($sub): void {
                    $sub->from('labels_emitted as l')
                        ->where(function ($m): void {
                            $m->whereColumn('l.order_id', 's.order_reference')
                                ->orWhereColumn('l.order_id', 's.external_id');
                        });
                })
                ->selectRaw('DISTINCT COALESCE(NULLIF(s.order_reference, \'\'), s.external_id) as order_ref')
                ->whereNotNull('s.external_id');

            if ($limit > 0) {
                $query->limit($limit);
            }

            $refs = [];
            foreach ($query->pluck('order_ref') as $ref) {
                if (is_string($ref) && $ref !== '') {
                    $refs[] = $ref;
                }
            }

            return $refs;
        } catch (Throwable) {
            return [];
        }
    }
}
