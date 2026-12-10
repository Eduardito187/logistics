<?php

declare(strict_types=1);

namespace App\Outbox;

use Illuminate\Support\Carbon;
use Logistics\Outbox\Application\Contract\OutboxObserver;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shipments\Infrastructure\ReadModel\DailyKpisCache;
use Throwable;

/**
 * Observador del outbox: cuando pasa un hecho que mueve un KPI operativo del día, invalida la caché de
 * los KPIs de esa fecha ({@see DailyKpisCache}) subiendo su "generación" (frente B2 — concurrencia).
 *
 * Qué invalida (hechos que cambian las PARADAS del día o sus odómetros, base de los KPIs):
 *  - entregas/fallidas: shipment_delivered / shipment_partially_delivered / delivery_failed /
 *    delivery_failure_resolved / shipment_dropped_at_store;
 *  - reprogramación: shipments.shipment_rescheduled;
 *  - paradas de la ruta: driver_route_assembled / route_stop_attached / route_stop_detached;
 *  - km de la ruta: driver_route_started / driver_route_closed (odómetro de salida/regreso).
 *
 * Fecha (`plan_date`, 'Y-m-d'): la del hecho (`route_date` de la ruta, o la de `occurred_at`); si el
 * hecho no la trae, hoy. La generación es POR DÍA, así que un bump invalida TODOS los alcances
 * (flota/nodo/vehículo/chofer) de esa fecha a la vez, sin borrar por patrón.
 *
 * Observador (no reactor): corre en el worker DESPUÉS de persistir el desenlace del mensaje, aislado en
 * try/catch; nunca cambia el despacho, los reintentos ni el dead-letter, y nunca lanza. Idempotente: ver
 * el mismo evento dos veces solo sube la generación de más (a lo sumo un recálculo extra, nunca una
 * lectura obsoleta). Una reprogramación que mueve de día self-heala el día viejo por el TTL stale corto.
 */
final readonly class DailyKpisCacheInvalidator implements OutboxObserver
{
    /**
     * Hechos que invalidan los KPIs del día.
     *
     * @var list<string>
     */
    public const EVENTS = [
        'execution.shipment_delivered',
        'execution.shipment_partially_delivered',
        'execution.delivery_failed',
        'execution.delivery_failure_resolved',
        'execution.shipment_dropped_at_store',
        'execution.driver_route_assembled',
        'execution.route_stop_attached',
        'execution.route_stop_detached',
        'execution.driver_route_started',
        'execution.driver_route_closed',
        'shipments.shipment_rescheduled',
    ];

    public function __construct(
        private DailyKpisCache $cache,
    ) {}

    public function observe(OutboxMessage $message): void
    {
        try {
            if (!in_array($message->eventName(), self::EVENTS, true)) {
                return;
            }

            $this->cache->bump($this->date($message->payload()));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Fecha 'Y-m-d' del hecho: `route_date` si lo trae; si no, el día de `occurred_at`; si nada se
     * entiende, hoy. (El KPI es por fecha de la ruta del día.)
     *
     * @param array<string, mixed> $payload
     */
    private function date(array $payload): string
    {
        foreach ([$payload['route_date'] ?? null, $payload['occurred_at'] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                try {
                    return Carbon::parse($value)->format('Y-m-d');
                } catch (Throwable) {
                    // Valor ilegible: prueba el siguiente candidato.
                }
            }
        }

        return Carbon::now()->format('Y-m-d');
    }
}
