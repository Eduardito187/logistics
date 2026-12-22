<?php

declare(strict_types=1);

namespace Logistics\Telemetry\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use DateTimeImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Telemetry\Application\Command\AcknowledgeAlert\AcknowledgeAlert;
use Logistics\Telemetry\Application\Query\GetLiveFleetPositions\GetLiveFleetPositions;
use Logistics\Telemetry\Application\Query\GetVehicleTrack\GetVehicleTrack;
use Logistics\Telemetry\Application\Query\ListAlerts\ListAlerts;
use Logistics\Telemetry\Application\ReadModel\AlertView;
use Logistics\Telemetry\Application\ReadModel\PingView;
use Logistics\Telemetry\Application\ReadModel\VehicleLiveView;
use Logistics\Telemetry\Domain\ValueObject\AlertSeverity;
use Logistics\Telemetry\Domain\ValueObject\AlertType;
use Logistics\Telemetry\Presentation\Filament\Support\VehiclePlates;

/**
 * Cockpit de telemetría "operaciones-primero": a la izquierda el mapa en vivo de toda la flota sobre
 * OpenStreetMap (Leaflet, sin API key) y a la derecha un panel de EXCEPCIONES accionables (vehículos
 * inactivos/ralentí, alertas de telemetría sin reconocer y posibles mal usos). Cada alerta trae una
 * acción inline "Acknowledge" que despacha el Command de reconocimiento; clic en cualquier fila hace
 * drill-down centrando el mapa en la unidad y dibujando su recorrido del día.
 *
 * Nota de arquitectura: TODOS los datos de lectura salen del lado CQRS (QueryBus → GetLiveFleetPositions
 * / GetVehicleTrack / ListAlerts → ReadModels), nunca de Eloquent ni del dominio directo; las acciones de
 * negocio (acknowledge) despachan al CommandBus. El refresco es por polling desde el navegador, que vuelve
 * a llamar a los métodos Livewire; no hay I/O externo síncrono en el request. Las lecturas toleran tablas
 * ausentes (devuelven vacío en vez de romper). Ningún UUID visible: la placa se resuelve con VehiclePlates
 * y los campos vacíos caen a '—'. Texto visible en inglés (regla 5); comentarios en español (regla 6).
 */
final class LiveFleetMap extends Page
{
    use OfficeOnly;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-map';

    protected string $view = 'logistics-telemetry::filament.pages.live-fleet-map';

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «Live fleet map» del hub
    // «Fleet & people» y la tarjeta «Live map» de la pantalla de inicio. Sigue accesible por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public static function getNavigationSort(): int
    {
        return 1;
    }

    public static function getNavigationLabel(): string
    {
        return __('Live fleet map');
    }

    public function getTitle(): string
    {
        return __('Live fleet map');
    }

    /**
     * Posición en vivo de cada vehículo como primitivos, lista para el mapa. Se expone como método
     * público para que el polling del navegador (`$wire.positions()`) la vuelva a pedir sin recargar.
     * Tolera tablas ausentes: si la lectura falla, devuelve una flota vacía en vez de romper la página.
     *
     * @return list<array{vehicle_id: string, lat: float, lng: float, speed_kph: float|null, heading: int|null, ignition: bool|null, moving: bool, route_id: string|null, recorded_at: string}>
     */
    public function positions(): array
    {
        // Solo posiciones RECIENTES (últimas 48 h): una flota "en vivo" no debe mostrar ni encuadrar el
        // mapa sobre un vehículo visto hace días (posición en vivo stale de una siembra vieja).
        $cutoff = new DateTimeImmutable('-48 hours');

        $rows = array_map(
            static fn (VehicleLiveView $view): array => $view->toArray(),
            $this->livePositions(),
        );

        return array_values(array_filter($rows, static function (array $row) use ($cutoff): bool {
            try {
                return new DateTimeImmutable($row['recorded_at']) >= $cutoff;
            } catch (\Throwable) {
                return true;
            }
        }));
    }

    /**
     * Panel de excepciones accionables: alertas de telemetría sin reconocer (posibles mal usos) y
     * vehículos inactivos (detenidos o en ralentí). Se expone como método público para que el polling
     * del navegador (`$wire.exceptions()`) lo refresque. Cada dato en primitivos, placas ya resueltas.
     *
     * @return array{alerts: list<array{id: string, vehicle_id: string, vehicle: string, type: string, severity: string, severity_label: string, severity_color: string, age_minutes: int, lat: float|null, lng: float|null}>, idle: list<array{vehicle_id: string, vehicle: string, state: string, idling: bool, age_minutes: int, lat: float, lng: float, speed_kph: float|null}>}
     */
    public function exceptions(): array
    {
        return [
            'alerts' => $this->unacknowledgedAlerts(),
            'idle' => $this->idleVehicles(),
        ];
    }

    /**
     * Reconoce (acknowledge) una alerta de telemetría despachando el Command al CommandBus CQRS (nunca se
     * escribe el record de lectura directo). Actor = email del usuario del admin. Devuelve las excepciones
     * frescas para que el panel se repinte sin recargar. Mismo patrón que TelemetryAlertResource.
     *
     * @return array{alerts: list<array{id: string, vehicle_id: string, vehicle: string, type: string, severity: string, severity_label: string, severity_color: string, age_minutes: int, lat: float|null, lng: float|null}>, idle: list<array{vehicle_id: string, vehicle: string, state: string, idling: bool, age_minutes: int, lat: float, lng: float, speed_kph: float|null}>}
     */
    public function acknowledge(string $alertId): array
    {
        app(CommandBus::class)->dispatch(new AcknowledgeAlert(
            alertId: $alertId,
            by: (string) auth()->user()?->email,
        ));

        Notification::make()
            ->title(__('Alert acknowledged'))
            ->success()
            ->send();

        return $this->exceptions();
    }

    /**
     * Día operativo al que se ancla el drill-down de un vehículo. El navegador manda la fecha (`Y-m-d`) de
     * la ÚLTIMA posición del camión: así el clic muestra la ruta/paradas/recorrido del día en que realmente
     * se lo vio, no el del reloj del servidor. Antes se usaba siempre "hoy" y un camión visto ayer (el mapa
     * lista posiciones de hasta 48 h) quedaba sin ruta ni paradas al hacerle clic. Fecha inválida → hoy.
     */
    private function operatingDay(?string $day): DateTimeImmutable
    {
        if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
            if ($parsed !== false && $parsed->format('Y-m-d') === $day) {
                return $parsed;
            }
        }

        return new DateTimeImmutable('today');
    }

    /**
     * Recorrido (track) GPS del vehículo durante su día operativo (ver operatingDay), para dibujarlo al
     * hacer clic en su marcador o en una fila del panel de excepciones.
     *
     * @return list<array{lat: float, lng: float, speed_kph: float|null, heading: int|null, recorded_at: string}>
     */
    public function vehicleTrack(string $vehicleId, ?string $day = null): array
    {
        $start = $this->operatingDay($day);
        $from = $start->format(DATE_ATOM);
        $to = $start->modify('+1 day')->format(DATE_ATOM);

        /** @var QueryBus $queryBus */
        $queryBus = app(QueryBus::class);

        try {
            /** @var list<PingView> $pings */
            $pings = $queryBus->ask(new GetVehicleTrack($vehicleId, $from, $to));
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (PingView $ping): array => $ping->toArray(), $pings);
    }

    /**
     * Ruta PLANIFICADA del vehículo para su día operativo, como polilínea PEGADA A CALLES (geometría del plan, ya
     * calculada por el motor de rutas en el servidor). Se dibuja al hacer clic en el camión: así la ruta se
     * ve realista sobre las calles, sin depender de que el navegador pueda matchear el GPS contra OSRM.
     * Lectura directa del read-side de planning (tolerante: [] si no hay plan o geometría).
     *
     * @return list<array{lat: float, lng: float}>
     */
    public function vehicleRoute(string $vehicleId, ?string $day = null): array
    {
        try {
            $today = $this->operatingDay($day)->format('Y-m-d');
            /** @var object{route_geometry: string|null}|null $plan */
            $plan = DB::table('planning_plans')
                ->where('vehicle_id', $vehicleId)
                ->whereDate('plan_date', $today)
                ->orderByDesc('updated_at')
                ->first(['route_geometry']);

            $raw = is_object($plan) && is_string($plan->route_geometry ?? null) ? $plan->route_geometry : null;
            if ($raw === null || $raw === '') {
                return [];
            }

            /** @var array{coordinates?: list<array{0: float, 1: float}>}|null $geo */
            $geo = json_decode($raw, true);
            $coords = is_array($geo) && isset($geo['coordinates']) && is_array($geo['coordinates']) ? $geo['coordinates'] : [];

            $out = [];
            foreach ($coords as $c) {
                // GeoJSON viene [lng, lat]; Leaflet quiere [lat, lng].
                if (is_array($c) && isset($c[0], $c[1]) && is_numeric($c[0]) && is_numeric($c[1])) {
                    $out[] = ['lat' => (float) $c[1], 'lng' => (float) $c[0]];
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Paradas del día operativo del vehículo (los pedidos a entregar), con su posición, nº de pedido y cliente y si
     * ya fueron ENTREGADAS. Se dibujan numeradas sobre el mapa para ver DÓNDE reparte, no solo la línea de
     * la ruta. Lectura directa del read-side de ejecución (tolerante: [] si no hay ruta hoy).
     *
     * @return list<array{sequence: int, order: string, customer: string, lat: float, lng: float, done: bool}>
     */
    public function vehicleStops(string $vehicleId, ?string $day = null): array
    {
        try {
            $today = $this->operatingDay($day)->format('Y-m-d');
            $routeId = DB::table('execution_driver_routes')
                ->where('vehicle_id', $vehicleId)
                ->whereDate('route_date', $today)
                ->orderByDesc('updated_at')
                ->value('id');

            if (!is_string($routeId) || $routeId === '') {
                return [];
            }

            /** @var Collection<int, \stdClass> $rows */
            $rows = DB::table('execution_driver_route_stops')
                ->where('route_id', $routeId)
                ->whereNotNull('lat')
                ->whereNotNull('lng')
                ->orderBy('sequence')
                ->get(['sequence', 'order_reference', 'customer_name', 'lat', 'lng', 'status', 'settled_at']);

            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'sequence' => (int) ($r->sequence ?? 0),
                    'order' => is_string($r->order_reference ?? null) ? $r->order_reference : '',
                    'customer' => is_string($r->customer_name ?? null) ? $r->customer_name : '',
                    'lat' => (float) $r->lat,
                    'lng' => (float) $r->lng,
                    // Entregada = estado COMPLETED o con hora de cierre.
                    'done' => ($r->status ?? null) === 'COMPLETED' || ($r->settled_at ?? null) !== null,
                ];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Línea de tiempo del día para el TIME-LAPSE (MP-009): salidas, entregas e incidentes como eventos
     * fechados, más la traza GPS muestreada de cada vehículo para moverlo por el mapa al reproducir la
     * jornada. Se expone como método público para que el navegador la pida bajo demanda (`$wire.replay()`),
     * no en cada polling. Acotada a la flota visible y con muestreo, para no volcar millones de pings.
     *
     * Cada dato en primitivos; placas ya resueltas (sin UUID visible). Tolerante: cada sección cae a vacío si su
     * tabla no existe. Sin PII más allá de la placa y el nº de pedido que ya se muestran en el mapa.
     *
     * @return array{day: string, from: string, to: string, events: list<array{t: string, type: string, vehicle: string, lat: float, lng: float, label: string}>, tracks: list<array{vehicle: string, points: list<array{t: string, lat: float, lng: float}>}>}
     */
    public function replay(?string $day = null): array
    {
        $start = $this->operatingDay($day);
        $from = $start->format(DATE_ATOM);
        $to = $start->modify('+1 day')->format(DATE_ATOM);
        $date = $start->format('Y-m-d');

        // Flota a reproducir: la que se ve en vivo (acotada). Mapa id→placa para no exponer UUID.
        $vehicleIds = [];
        foreach ($this->livePositions() as $view) {
            $vehicleIds[] = $view->toArray()['vehicle_id'];
        }
        $vehicleIds = array_values(array_unique($vehicleIds));

        return [
            'day' => $date,
            'from' => $from,
            'to' => $to,
            'events' => $this->replayEvents($date, $from, $to),
            'tracks' => $this->replayTracks($vehicleIds, $from, $to),
        ];
    }

    /**
     * Eventos fechados del día: entregas (paradas cerradas) e incidentes (alertas de telemetría con punto).
     * Las salidas no se listan como evento aparte porque el inicio de la traza GPS ya las representa.
     *
     * @return list<array{t: string, type: string, vehicle: string, lat: float, lng: float, label: string}>
     */
    private function replayEvents(string $date, string $from, string $to): array
    {
        $events = [];

        // Entregas: paradas cerradas (COMPLETED o con hora de cierre) de las rutas del día.
        try {
            /** @var Collection<int, \stdClass> $rows */
            $rows = DB::table('execution_driver_route_stops as s')
                ->join('execution_driver_routes as r', 'r.id', '=', 's.route_id')
                ->whereDate('r.route_date', $date)
                ->whereNotNull('s.lat')
                ->whereNotNull('s.lng')
                ->where(function ($q): void {
                    $q->where('s.status', 'COMPLETED')->orWhereNotNull('s.settled_at');
                })
                ->orderBy('s.settled_at')
                ->limit(2000)
                ->get(['r.vehicle_id', 's.lat', 's.lng', 's.order_reference', 's.settled_at', 's.updated_at']);

            foreach ($rows as $r) {
                $when = is_string($r->settled_at ?? null) ? $r->settled_at : ($r->updated_at ?? null);
                if (!is_string($when) || $when === '') {
                    continue;
                }
                $order = is_string($r->order_reference ?? null) && $r->order_reference !== '' ? $r->order_reference : '—';
                $events[] = [
                    't' => $when,
                    'type' => 'delivery',
                    'vehicle' => VehiclePlates::label((string) $r->vehicle_id) ?? '—',
                    'lat' => (float) $r->lat,
                    'lng' => (float) $r->lng,
                    'label' => __('Delivered').' · '.$order,
                ];
            }
        } catch (\Throwable) {
            // Sin tabla de ejecución: sin entregas.
        }

        // Incidentes: alertas de telemetría del día que traen punto geográfico.
        try {
            /** @var Collection<int, \stdClass> $rows */
            $rows = DB::table('telemetry_alerts')
                ->whereBetween('occurred_at', [$from, $to])
                ->whereNotNull('lat')
                ->whereNotNull('lng')
                ->orderBy('occurred_at')
                ->limit(2000)
                ->get(['vehicle_id', 'type', 'lat', 'lng', 'occurred_at']);

            foreach ($rows as $r) {
                if (!is_string($r->occurred_at ?? null) || $r->occurred_at === '') {
                    continue;
                }
                $events[] = [
                    't' => $r->occurred_at,
                    'type' => 'incident',
                    'vehicle' => VehiclePlates::label((string) $r->vehicle_id) ?? '—',
                    'lat' => (float) $r->lat,
                    'lng' => (float) $r->lng,
                    'label' => __($this->typeLabel((string) $r->type)),
                ];
            }
        } catch (\Throwable) {
            // Sin tabla de alertas: sin incidentes.
        }

        return $events;
    }

    /**
     * Traza GPS del día por vehículo, muestreada a un tope de puntos para acotar el payload. Un solo
     * recorrido ordenado por tiempo; el cliente interpola entre puntos. Tolerante a tabla ausente.
     *
     * @param  list<string>                                                                         $vehicleIds
     * @return list<array{vehicle: string, points: list<array{t: string, lat: float, lng: float}>}>
     */
    private function replayTracks(array $vehicleIds, string $from, string $to): array
    {
        $tracks = [];
        // Cota dura de vehículos para no disparar demasiadas consultas en una reproducción puntual.
        $vehicleIds = array_slice($vehicleIds, 0, 40);
        $maxPoints = 240;

        foreach ($vehicleIds as $vehicleId) {
            try {
                /** @var Collection<int, \stdClass> $rows */
                $rows = DB::table('telemetry_pings')
                    ->where('vehicle_id', $vehicleId)
                    ->whereBetween('recorded_at', [$from, $to])
                    ->orderBy('recorded_at')
                    ->limit(3000)
                    ->get(['lat', 'lng', 'recorded_at']);
            } catch (\Throwable) {
                // Sin tabla de pings: no hay trazas que reproducir.
                return [];
            }

            $all = [];
            foreach ($rows as $r) {
                if (!is_string($r->recorded_at ?? null) || $r->recorded_at === '') {
                    continue;
                }
                $all[] = ['t' => $r->recorded_at, 'lat' => (float) $r->lat, 'lng' => (float) $r->lng];
            }

            if ($all === []) {
                continue;
            }

            $tracks[] = [
                'vehicle' => VehiclePlates::label($vehicleId) ?? '—',
                'points' => $this->sampleEvenly($all, $maxPoints),
            ];
        }

        return $tracks;
    }

    /**
     * Submuestrea una lista a un máximo de elementos conservando los extremos y el orden (paso uniforme).
     *
     * @param  list<array{t: string, lat: float, lng: float}> $points
     * @return list<array{t: string, lat: float, lng: float}>
     */
    private function sampleEvenly(array $points, int $max): array
    {
        $n = count($points);
        if ($n <= $max || $max < 2) {
            return $points;
        }

        $step = ($n - 1) / ($max - 1);
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $points[(int) round($i * $step)];
        }

        return $out;
    }

    /**
     * Posiciones en vivo de la flota desde el lado de lectura CQRS; lista vacía si la tabla no existe aún.
     *
     * @return list<VehicleLiveView>
     */
    private function livePositions(): array
    {
        /** @var QueryBus $queryBus */
        $queryBus = app(QueryBus::class);

        try {
            /** @var list<VehicleLiveView> $views */
            $views = $queryBus->ask(new GetLiveFleetPositions);

            return $views;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Alertas de telemetría sin reconocer, ordenadas por severidad (crítico primero) y antigüedad. Son
     * las excepciones accionables: cada una lleva su acción inline "Acknowledge". Placas ya resueltas.
     *
     * @return list<array{id: string, vehicle_id: string, vehicle: string, type: string, severity: string, severity_label: string, severity_color: string, age_minutes: int, lat: float|null, lng: float|null}>
     */
    private function unacknowledgedAlerts(): array
    {
        /** @var QueryBus $queryBus */
        $queryBus = app(QueryBus::class);

        try {
            /** @var list<AlertView> $views */
            $views = $queryBus->ask(new ListAlerts(acknowledged: false));
        } catch (\Throwable) {
            return [];
        }

        $rows = array_map(function (AlertView $view): array {
            $meta = $this->severityMeta($view->severity);

            return [
                'id' => $view->id,
                // vehicle_id solo para el drill-down del track en JS; nunca se renderiza (no es UUID visible).
                'vehicle_id' => $view->vehicleId,
                'vehicle' => VehiclePlates::label($view->vehicleId) ?? '—',
                'type' => __($this->typeLabel($view->type)),
                'severity' => $view->severity,
                'severity_label' => __($meta['label']),
                'severity_color' => $meta['color'],
                'severity_rank' => $meta['rank'],
                'age_minutes' => $this->ageMinutes($view->occurredAt),
                'lat' => $view->lat,
                'lng' => $view->lng,
            ];
        }, $views);

        // Lo crítico y lo más viejo primero: ordena por rango de severidad y, a igualdad, por antigüedad.
        usort($rows, static function (array $a, array $b): int {
            return [$a['severity_rank'], -$a['age_minutes']] <=> [$b['severity_rank'], -$b['age_minutes']];
        });

        // El rango de severidad es solo para ordenar; no se expone al cliente.
        return array_map(static function (array $row): array {
            unset($row['severity_rank']);

            return $row;
        }, $rows);
    }

    /**
     * Vehículos inactivos a partir de la posición en vivo: detenidos (motor apagado) o en ralentí
     * (motor encendido sin movimiento, posible mal uso). El ralentí va primero por ser el más sospechoso.
     *
     * @return list<array{vehicle_id: string, vehicle: string, state: string, idling: bool, age_minutes: int, lat: float, lng: float, speed_kph: float|null}>
     */
    private function idleVehicles(): array
    {
        $rows = [];

        foreach ($this->livePositions() as $view) {
            $position = $view->toArray();

            if ($position['moving'] === true) {
                continue;
            }

            // Motor encendido y sin movimiento = ralentí (posible mal uso / descanso no autorizado).
            $idling = $position['ignition'] === true;

            $rows[] = [
                'vehicle_id' => $position['vehicle_id'],
                'vehicle' => VehiclePlates::label($position['vehicle_id']) ?? '—',
                'state' => $idling ? 'idling' : 'stopped',
                'idling' => $idling,
                'age_minutes' => $this->ageMinutes($position['recorded_at']),
                'lat' => $position['lat'],
                'lng' => $position['lng'],
                'speed_kph' => $position['speed_kph'],
            ];
        }

        // Ralentí primero (más sospechoso); a igualdad, el que lleva más tiempo quieto.
        usort($rows, static function (array $a, array $b): int {
            return [$a['idling'] ? 0 : 1, -$a['age_minutes']] <=> [$b['idling'] ? 0 : 1, -$b['age_minutes']];
        });

        return $rows;
    }

    /**
     * Etiqueta humana (inglés) del tipo de alerta; el valor crudo si el enum no lo reconoce.
     */
    private function typeLabel(string $type): string
    {
        return AlertType::tryFromLoose($type)?->label() ?? $type;
    }

    /**
     * Metadatos de severidad para el panel: color del badge, rango de orden (menor = más urgente) y
     * etiqueta humana en inglés.
     *
     * @return array{color: string, rank: int, label: string}
     */
    private function severityMeta(string $severity): array
    {
        return match ($severity) {
            AlertSeverity::Critical->value => ['color' => 'danger', 'rank' => 0, 'label' => 'Critical'],
            AlertSeverity::Warning->value => ['color' => 'warning', 'rank' => 1, 'label' => 'Warning'],
            default => ['color' => 'info', 'rank' => 2, 'label' => 'Info'],
        };
    }

    /**
     * Antigüedad en minutos de un instante ISO 8601 respecto de ahora; 0 si es futuro o no parseable.
     */
    private function ageMinutes(string $iso): int
    {
        try {
            $then = new DateTimeImmutable($iso);
        } catch (\Exception) {
            return 0;
        }

        $seconds = (new DateTimeImmutable('now'))->getTimestamp() - $then->getTimestamp();

        return $seconds > 0 ? intdiv($seconds, 60) : 0;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            // Datos iniciales para el primer pintado; el polling del navegador los refresca luego.
            'positions' => $this->positions(),
            'exceptions' => $this->exceptions(),
            // Mapa id→placa para resolver el popup del marcador sin exponer el UUID (regla: nada de UUID visible).
            'plates' => VehiclePlates::options(),
        ];
    }
}
