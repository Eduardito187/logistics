<?php

declare(strict_types=1);

namespace App\Support\Cockpit;

use App\Support\Cockpit\Concerns\ReadsCockpitAggregates;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Presentation\Filament\Concerns\ScopesToUserCity;
use Throwable;

/**
 * Línea de tiempo (Gantt) del DESPACHO del día: un CARRIL por conductor/vehículo, con las paradas de su
 * ruta ubicadas sobre un eje horario común (por su ETA). Hace visible el FLUJO del día —quién sale, cuándo,
 * cuántas paradas, qué pasó— que el pipeline kanban no muestra. Es la pieza que faltaba de la Fase 3.
 *
 * SOLO lectura y tolerante (cada consulta en su try/catch; tabla ausente → vacío). NUNCA expone UUIDs: el
 * carril se identifica por la PLACA del vehículo y el NOMBRE del conductor; la parada, por su referencia de
 * pedido / cliente. Los ids solo arman el enlace al hub.
 *
 * Alcance por ciudad: un usuario acotado (planificador con ciudad) solo ve las rutas de su ciudad (camión con
 * base en ella, o con alguna parada que lleva un pedido suyo). Para administrador y supervisor las consultas
 * quedan iguales.
 */
final class DispatchTimeline
{
    use ReadsCockpitAggregates;
    use ScopesToUserCity;

    /** Ventana horaria por defecto cuando no hay ETAs (06:00–20:00). */
    private const int DEFAULT_START_HOUR = 6;

    private const int DEFAULT_END_HOUR = 20;

    /** Máximo de carriles a pintar. */
    private const int MAX_LANES = 24;

    /**
     * Carriles del día (uno por ruta/conductor) + la ventana horaria del eje.
     *
     * @return array{
     *   date: string,
     *   window: array{start: string, end: string, ticks: list<array{label: string, left: float}>},
     *   lanes: list<array{vehicle_id: ?string, vehicle: string, driver: string, stop_count: int, stops: list<array{ref: string, shipment_id: ?string, eta: string, left: float, status: string, tone: string}>}>
     * }
     */
    public function board(?string $date = null): array
    {
        $day = $this->resolveDate($date);
        $routes = $this->routesFor($day);

        // Ventana del eje: del min al max ETA del día (redondeado a la hora), o la ventana por defecto.
        [$start, $end] = $this->axisWindow($day);

        // Batch anti N+1: en vez de una consulta de placa, una de chofer y una de paradas POR carril
        // (~72 queries con 24 carriles), se juntan los ids y se resuelven en bloque con tres consultas
        // whereIn (placa, chofer, paradas) que devuelven mapas id→label / route_id→paradas.
        [$routeIds, $vehicleIds, $driverIds] = $this->collectRouteRefs($routes);

        $vehicleLabels = $this->vehicleLabels($vehicleIds);
        $driverLabels = $this->driverLabels($driverIds);
        $stopsByRoute = $this->stopsByRoute($routeIds, $start, $end);

        $lanes = [];
        foreach ($routes as $route) {
            $lanes[] = $this->buildLane($route, $vehicleLabels, $driverLabels, $stopsByRoute);
        }

        return [
            'date' => $day,
            'window' => [
                'start' => $start->format('H:i'),
                'end' => $end->format('H:i'),
                'ticks' => $this->ticks($start, $end),
            ],
            'lanes' => $lanes,
        ];
    }

    /**
     * Junta los ids de ruta, vehículo y conductor de las rutas del día para resolverlos en lote (anti N+1).
     *
     * @param  list<\stdClass>                                          $routes
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private function collectRouteRefs(array $routes): array
    {
        $routeIds = [];
        $vehicleIds = [];
        $driverIds = [];
        foreach ($routes as $route) {
            $routeIds[] = (string) $route->id;
            if (is_string($route->vehicle_id) && $route->vehicle_id !== '') {
                $vehicleIds[] = $route->vehicle_id;
            }
            if (is_string($route->driver_id) && $route->driver_id !== '') {
                $driverIds[] = $route->driver_id;
            }
        }

        return [$routeIds, $vehicleIds, $driverIds];
    }

    /**
     * Arma un carril (vehículo, conductor, paradas) con los mapas ya resueltos en lote. Nunca expone UUIDs:
     * usa placa y nombre, con textos por defecto si falta la asignación.
     *
     * @param  array<string, string>                                                                                                                                                                       $vehicleLabels
     * @param  array<string, string>                                                                                                                                                                       $driverLabels
     * @param  array<string, list<array{ref: string, shipment_id: ?string, eta: string, left: float, status: string, tone: string}>>                                                                       $stopsByRoute
     * @return array{vehicle_id: ?string, vehicle: string, driver: string, stop_count: int, stops: list<array{ref: string, shipment_id: ?string, eta: string, left: float, status: string, tone: string}>}
     */
    private function buildLane(\stdClass $route, array $vehicleLabels, array $driverLabels, array $stopsByRoute): array
    {
        $vehicleId = is_string($route->vehicle_id) && $route->vehicle_id !== '' ? $route->vehicle_id : null;
        $driverId = is_string($route->driver_id) && $route->driver_id !== '' ? $route->driver_id : null;
        $stops = $stopsByRoute[(string) $route->id] ?? [];

        return [
            'vehicle_id' => $vehicleId,
            'vehicle' => $vehicleId !== null && isset($vehicleLabels[$vehicleId]) ? $vehicleLabels[$vehicleId] : __('Unassigned vehicle'),
            'driver' => $driverId !== null && isset($driverLabels[$driverId]) ? $driverLabels[$driverId] : __('No driver'),
            'stop_count' => count($stops),
            'stops' => $stops,
        ];
    }

    /** Fecha a mostrar: la pedida, o la más reciente con rutas, o hoy. */
    private function resolveDate(?string $date): string
    {
        if (is_string($date) && trim($date) !== '') {
            return trim($date);
        }

        try {
            $latest = $this->scopedRoutes(DB::table('execution_driver_routes'), 'execution_driver_routes')->max('route_date');
            if (is_string($latest) && $latest !== '') {
                return substr($latest, 0, 10);
            }
        } catch (Throwable) {
            // cae a hoy
        }

        return now()->toDateString();
    }

    /**
     * Rutas del día (máx MAX_LANES), ordenadas por vehículo para un tablero estable.
     *
     * @return list<\stdClass>
     */
    private function routesFor(string $day): array
    {
        try {
            return array_values($this->scopedRoutes(DB::table('execution_driver_routes'), 'execution_driver_routes')
                ->whereDate('route_date', $day)
                ->orderBy('vehicle_id')
                ->limit(self::MAX_LANES)
                ->get(['id', 'vehicle_id', 'driver_id'])
                ->all());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Acota una consulta sobre las rutas del chofer (leídas como `$routes`: la tabla o su alias) a la ciudad
     * del usuario. Sin usuario acotado devuelve la consulta tal cual.
     */
    private function scopedRoutes(Builder $query, string $routes): Builder
    {
        self::scopeTripsToUserCity($query, $routes.'.id', $routes.'.vehicle_id', 'execution_driver_route_stops', 'route_id');

        return $query;
    }

    /**
     * Paradas de VARIAS rutas ubicadas en el eje por su ETA, agrupadas por ruta: una sola consulta whereIn
     * en lugar de una por carril. Devuelve un mapa route_id → paradas; las rutas sin paradas quedan ausentes
     * (el carril resuelve con `?? []`).
     *
     * @param  list<string>                                                                                                          $routeIds
     * @return array<string, list<array{ref: string, shipment_id: ?string, eta: string, left: float, status: string, tone: string}>>
     */
    private function stopsByRoute(array $routeIds, Carbon $start, Carbon $end): array
    {
        $ids = array_values(array_unique($routeIds));
        if ($ids === []) {
            return [];
        }

        try {
            // Diferencias por TIMESTAMP (segundos epoch): evita el signo de Carbon 3 en diffInSeconds.
            $span = max(1, $end->getTimestamp() - $start->getTimestamp());
            $map = [];
            foreach (DB::table('execution_driver_route_stops')
                ->whereIn('route_id', $ids)
                ->orderBy('route_id')
                ->orderBy('sequence')
                ->get(['route_id', 'shipment_id', 'order_reference', 'customer_name', 'eta', 'status', 'sequence']) as $row) {
                $eta = $this->parseEta($row->eta);
                $left = $eta === null ? 0.0 : round(min(100, max(0, ($eta->getTimestamp() - $start->getTimestamp()) / $span * 100)), 2);
                $status = is_string($row->status) ? $row->status : '';
                $map[(string) $row->route_id][] = [
                    'ref' => $this->stopRef($row),
                    'shipment_id' => is_string($row->shipment_id) ? $row->shipment_id : null,
                    'eta' => $eta?->format('H:i') ?? '—',
                    'left' => $left,
                    'status' => $status,
                    'tone' => $this->toneFor($status),
                ];
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /** Referencia legible de la parada (pedido o cliente); nunca un UUID. */
    private function stopRef(\stdClass $row): string
    {
        $ref = is_string($row->order_reference) && trim($row->order_reference) !== '' ? trim($row->order_reference) : null;
        $customer = is_string($row->customer_name) && trim($row->customer_name) !== '' ? trim($row->customer_name) : null;

        return $ref ?? $customer ?? '—';
    }

    /** Tono del bloque por estado de la parada. */
    private function toneFor(string $status): string
    {
        $s = strtolower($status);

        return match (true) {
            str_contains($s, 'deliver'), str_contains($s, 'settled'), str_contains($s, 'done') => 'done',
            str_contains($s, 'fail') => 'late',
            str_contains($s, 'skip'), str_contains($s, 'defer') => 'warn',
            default => 'agent',
        };
    }

    /**
     * Ventana del eje: del min al max ETA del día (a la hora), o la ventana por defecto si no hay ETAs.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function axisWindow(string $day): array
    {
        $default = [
            Carbon::parse($day)->setTime(self::DEFAULT_START_HOUR, 0),
            Carbon::parse($day)->setTime(self::DEFAULT_END_HOUR, 0),
        ];

        try {
            // Paradas con ETA de las rutas del día (las del alcance del usuario): una consulta nueva por agregado.
            $etas = fn (): Builder => $this->scopedRoutes(
                DB::table('execution_driver_route_stops as s')->join('execution_driver_routes as r', 'r.id', '=', 's.route_id'),
                'r',
            )->whereDate('r.route_date', $day)->whereNotNull('s.eta');
            $min = $etas()->min('s.eta');
            $max = $etas()->max('s.eta');

            $start = is_string($min) ? $this->parseEta($min)?->startOfHour() : null;
            $end = is_string($max) ? $this->parseEta($max)?->addHour()->startOfHour() : null;

            if ($start !== null && $end !== null && $end->greaterThan($start)) {
                return [$start, $end];
            }
        } catch (Throwable) {
            // cae a la ventana por defecto
        }

        return $default;
    }

    /**
     * Marcas horarias del eje (una por hora), con su posición en %.
     *
     * @return list<array{label: string, left: float}>
     */
    private function ticks(Carbon $start, Carbon $end): array
    {
        $span = max(1, $end->getTimestamp() - $start->getTimestamp());
        $ticks = [];
        $cursor = $start->copy();
        $guard = 0;
        while ($cursor->lessThanOrEqualTo($end) && $guard < 48) {
            $ticks[] = [
                'label' => $cursor->format('H:i'),
                'left' => round(($cursor->getTimestamp() - $start->getTimestamp()) / $span * 100, 2),
            ];
            $cursor->addHour();
            $guard++;
        }

        return $ticks;
    }

    private function parseEta(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Placas por id de vehículo (una consulta whereIn). Nunca expone el UUID.
     *
     * @param  list<string>          $vehicleIds
     * @return array<string, string>
     */
    private function vehicleLabels(array $vehicleIds): array
    {
        $ids = array_values(array_unique($vehicleIds));
        if ($ids === []) {
            return [];
        }

        try {
            $map = [];
            foreach (DB::table('fleet_vehicles')->whereIn('id', $ids)->get(['id', 'plate']) as $row) {
                if (is_string($row->plate) && $row->plate !== '') {
                    $map[(string) $row->id] = $row->plate;
                }
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Nombres por id de conductor (una consulta whereIn). Nunca expone el UUID.
     *
     * @param  list<string>          $driverIds
     * @return array<string, string>
     */
    private function driverLabels(array $driverIds): array
    {
        $ids = array_values(array_unique($driverIds));
        if ($ids === []) {
            return [];
        }

        try {
            $map = [];
            foreach (DB::table('fleet_drivers')->whereIn('id', $ids)->get(['id', 'name']) as $row) {
                if (is_string($row->name) && $row->name !== '') {
                    $map[(string) $row->id] = $row->name;
                }
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }
}
