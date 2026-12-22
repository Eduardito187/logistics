<?php

declare(strict_types=1);

namespace App\Providers;

use App\Features\FeatureFlags;
use App\Outbox\DailyKpisCacheInvalidator;
use App\Outbox\DashboardRealtimeObserver;
use App\Outbox\InboxRealtimeObserver;
use App\Outbox\PickingRealtimeObserver;
use App\Outbox\StoreRealtimeObserver;
use App\Support\Staff\StaffCity;
use App\Tracking\TelemetryPublicEtaReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Logistics\Execution\Infrastructure\Realtime\LoadingUpdatedObserver;
use Logistics\Execution\Infrastructure\Realtime\RouteUpdatedObserver;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Telemetry\Application\Contract\ShipmentEtaProjectionReader;
use Logistics\Telemetry\Infrastructure\Realtime\AlertsUpdatedObserver;
use Logistics\Tracking\Application\Contract\PublicEtaReader;
use Logistics\Tracking\Infrastructure\Realtime\TrackingUpdatedObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Feature flags runtime in-house (ADR 013): singleton. Octane-safe (sin estáticas memoizadoras;
        // el cacheo vive en la caché de la aplicación, no en el objeto).
        $this->app->singleton(FeatureFlags::class);

        $this->bindPublicTrackingEta();
    }

    /**
     * ETA predictiva en la página pública (L1). El contexto de seguimiento liga por defecto un lector nulo
     * (payload con ETA en null). Solo cuando `TRACKING_PUBLIC_ETA_ENABLED` está encendido, el composition
     * root lo sustituye por el adaptador que lee la ETA ya calculada por telemetry (Track C / C3) — cruce de
     * dos contextos, por eso vive en `app/`. La provenance "predictiva" depende del flag de tráfico de C3.
     */
    private function bindPublicTrackingEta(): void
    {
        if (!(bool) config('logistics-tracking.public_eta.enabled', false)) {
            return;
        }

        $this->app->bind(PublicEtaReader::class, static fn ($app): TelemetryPublicEtaReader => new TelemetryPublicEtaReader(
            $app->make(ShipmentEtaProjectionReader::class),
            (int) config('logistics-tracking.public_eta.window_minutes', 15),
            (bool) config('logistics-telemetry.eta.traffic_aware', false),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->guardProductionRealtimeSecret();
        $this->syncStaffCityWithNodeDepartment();
        $this->observeInboxRealtime();
        $this->observeRouteRealtime();
        $this->observeTrackingRealtime();
        $this->observeLoadingRealtime();
        $this->observeTelemetryAlertsRealtime();
        $this->observeOperationsRealtime();
        $this->invalidateKpisCacheOnOutbox();
    }

    /**
     * Invalidación de la caché de KPIs del día (frente B2 de concurrencia): cada hecho que mueve un KPI
     * (entregas, fallos, reprogramaciones, armado/cierre de ruta) sube la generación del día y deja frías
     * las entradas de esa fecha, de cualquier alcance. Observador del outbox: nunca altera el despacho.
     */
    private function invalidateKpisCacheOnOutbox(): void
    {
        $this->addOutboxObserver(DailyKpisCacheInvalidator::class);
    }

    /**
     * Tiempo real de la carga del camión: cada hecho que cambia lo que se carga o la lista de entregas del
     * vehículo avisa `loading.updated` al andén de la ciudad, la oficina y el chofer del camión.
     */
    private function observeLoadingRealtime(): void
    {
        $this->addOutboxObserver(LoadingUpdatedObserver::class);
    }

    /**
     * Tiempo real de las alertas de telemetría: una alerta nueva o reconocida avisa `alerts.updated` al tema
     * operations (oficina y planificador de su ciudad).
     */
    private function observeTelemetryAlertsRealtime(): void
    {
        $this->addOutboxObserver(AlertsUpdatedObserver::class);
    }

    /**
     * Tiempo real de los tableros operativos: cada hecho que cambia la lista de preparación, la bandeja de una
     * tienda o una métrica del tablero del día avisa por sockets (`picking.updated` / `store.updated` /
     * `dashboard.updated`). Observadores del outbox: nunca alteran el despacho ni los reintentos.
     */
    private function observeOperationsRealtime(): void
    {
        $this->addOutboxObserver(PickingRealtimeObserver::class);
        $this->addOutboxObserver(StoreRealtimeObserver::class);
        $this->addOutboxObserver(DashboardRealtimeObserver::class);
    }

    /**
     * Candado de seguridad: en PRODUCCIÓN nunca se difunde por sockets con las credenciales públicas de
     * desarrollo. Si el transporte en vivo está activo (`pusher`) pero la clave o el secreto siguen siendo los
     * defaults conocidos (`dismaclocalkey` / `dismaclocalsecret`), apaga el broadcasting (fail-safe: la app
     * sigue en pie y las pantallas vuelven a su refresco normal) y deja un error crítico en el log. Con el
     * secreto por defecto, cualquiera podría firmar canales privados y leer/enviar lo que no le corresponde.
     *
     * Fuera de producción no aplica: dev usa esos defaults a propósito.
     */
    private function guardProductionRealtimeSecret(): void
    {
        $disable = self::realtimeUsesPublicDefaultsInProduction(
            $this->app->environment('production'),
            (string) config('broadcasting.default'),
            (string) config('broadcasting.connections.pusher.key'),
            (string) config('broadcasting.connections.pusher.secret'),
        );

        if (!$disable) {
            return;
        }

        // Fail-safe: sin credenciales propias no se emite nada por sockets (ni se firma ningún canal).
        config(['broadcasting.default' => 'null']);
        Log::critical('Broadcasting deshabilitado en producción: PUSHER_APP_KEY/SECRET son los defaults públicos. Definir credenciales propias para habilitar el tiempo real.');
    }

    /**
     * ¿El tiempo real está activo en producción con las credenciales públicas de desarrollo? Solo entonces se
     * apaga (con el secreto por defecto, cualquiera firmaría canales privados). Predicado puro, para poder
     * probarlo sin arrancar la aplicación.
     */
    public static function realtimeUsesPublicDefaultsInProduction(bool $isProduction, string $default, string $key, string $secret): bool
    {
        return $isProduction
            && $default === 'pusher'
            && ($key === 'dismaclocalkey' || $secret === 'dismaclocalsecret');
    }

    /**
     * Tiempo real de la bandeja interna: las alertas de flota y los documentos por vencer avisan a la
     * oficina por sockets. Se suma como observador del outbox (nunca altera el despacho ni los reintentos).
     */
    private function observeInboxRealtime(): void
    {
        $this->addOutboxObserver(InboxRealtimeObserver::class);
    }

    /**
     * Tiempo real de la hoja de ruta del chofer: cada hecho que la cambia (parada entregada o fallida,
     * paradas sumadas o quitadas, ruta iniciada o cerrada, cambio de camión) avisa `route.updated` al
     * chofer y a sus ayudantes por su canal personal.
     */
    private function observeRouteRealtime(): void
    {
        $this->addOutboxObserver(RouteUpdatedObserver::class);
    }

    /**
     * Tiempo real del seguimiento del pedido: cada cambio de estado visible (incluidos cancelado,
     * reprogramado y devuelto), el avance por producto y la ruta que lo transporta avisan `tracking.updated`
     * por el canal del pedido y el tema `tracking` de su ciudad.
     */
    private function observeTrackingRealtime(): void
    {
        $this->addOutboxObserver(TrackingUpdatedObserver::class);
    }

    /**
     * Suma un observador del outbox si todavía no está (nunca altera el despacho ni los reintentos).
     *
     * @param class-string $observer
     */
    private function addOutboxObserver(string $observer): void
    {
        $observers = array_values((array) config('logistics-outbox.observers', []));
        if (!in_array($observer, $observers, true)) {
            $observers[] = $observer;
            config(['logistics-outbox.observers' => $observers]);
        }
    }

    /**
     * Si cambia el departamento de un nodo, su personal pasa a ser de esa ciudad (regla: quien pertenece a
     * un nodo es de la ciudad de ese nodo). Se engancha acá, en el anfitrión, para que el contexto de red
     * no conozca la tabla `users`. Si el nodo queda sin departamento, la ciudad del personal se conserva.
     */
    private function syncStaffCityWithNodeDepartment(): void
    {
        NodeRecord::saved(static function (NodeRecord $node): void {
            if (!$node->wasChanged('department')) {
                return;
            }

            $city = StaffCity::code($node->department);
            if ($city === null) {
                return;
            }

            DB::table('users')
                ->where('node_id', $node->id)
                ->where(static function ($query) use ($city): void {
                    $query->whereNull('city')->orWhere('city', '!=', $city);
                })
                ->update(['city' => $city, 'updated_at' => now()]);
        });
    }
}
