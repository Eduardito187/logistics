<?php

declare(strict_types=1);

use App\Http\Controllers\App\DriverAuthController;
use App\Http\Controllers\App\DriverDeliveryController;
use App\Http\Controllers\App\DriverRouteController;
use App\Http\Controllers\App\HomeController;
use App\Http\Controllers\App\TrackController;
use App\Http\Controllers\Cockpit\LabelPrintController;
use App\Http\Controllers\Cockpit\LabelScanController;
use App\Http\Controllers\Cockpit\NotificationsController;
use App\Http\Controllers\Cockpit\SearchController;
use App\Http\Controllers\Embed\NetworkEmbedController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Rutas web
|--------------------------------------------------------------------------
| ADMIN INTERNO = Filament (/admin), gateado por rol. APP ORIENTADA AL CLIENTE / CAMPO = Vue + Inertia
| (bajo /app), que se reintroduce por olas (híbrido). Primera superficie: «Seguí tu pedido» (rastreo
| público por token, sin PII). El resto de /app sin ruta propia aún cae al admin por compatibilidad.
*/

// Endpoint JSON del command palette (⌘K) del admin: búsqueda transversal por fetch mismo-origen.
// Sesión web + autenticado; el alcance por rol (oficina = admin/supervisor) lo aplica el controlador.
Route::middleware(['web', 'auth'])->get('/cockpit/search', SearchController::class)->name('cockpit.search');

// Centro de NOTIFICACIONES del header (campana): alertas de telemetría + documentos por vencer, unificados.
// Mismo-origen, sesión web, gating de oficina en el controlador.
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/cockpit/notifications', [NotificationsController::class, 'index'])->name('cockpit.notifications');
    Route::post('/cockpit/notifications/ack/{alert}', [NotificationsController::class, 'acknowledge'])->name('cockpit.notifications.ack');
    // Resuelve una etiqueta escaneada desde la web (QR firmado o Code128/código único → mismo bulto).
    Route::get('/cockpit/label/resolve', LabelScanController::class)->name('cockpit.label.resolve');
    // Hoja imprimible de etiquetas (una o varias, normal o pegatinas): registra quién imprimió.
    Route::get('/cockpit/labels/print', LabelPrintController::class)->name('cockpit.labels.print');
});

// Demos de desarrollo de los núcleos de visualización (roadmap 3D, Ola 0): validación visual del motor 3D
// reutilizable, el núcleo de mapas MapLibre y la librería de gráficos ECharts. SOLO en local (nunca en
// producción): no exponen datos ni PII.
if (app()->environment('local')) {
    Route::view('/dev/three-core', 'dev.three-core-demo')->name('dev.three-core');
    Route::view('/dev/map-core', 'dev.map-core-demo')->name('dev.map-core');
    Route::view('/dev/charts', 'dev.charts-demo')->name('dev.charts');
    // Roadmap 3D ola 3: escena de stress para medir fps (E3D-013) y demo de dataviz avanzada (VZ-006..010).
    Route::view('/dev/three-benchmark', 'dev.three-benchmark-demo')->name('dev.three-benchmark');
    Route::view('/dev/charts-advanced', 'dev.charts-advanced-demo')->name('dev.charts-advanced');
    // Roadmap 3D ola 3: demo de inmersión XR (VR walk-through / AR tablet / picking AR), feature-detectada.
    Route::view('/dev/xr', 'dev.xr-demo')->name('dev.xr');
}

// Embed PÚBLICO y agregado de la red (EX-003): iframe anónimo y framable desde cualquier origen, sin PII.
// Mismo patrón que el embed de tracking (/track/embed/{ref}): anónimo, de solo lectura, cacheable. El propio
// controlador fija `Content-Security-Policy: frame-ancestors *`, `X-Robots-Tag: noindex` y el caché; un `ref`
// fuera de la allowlist (network | states) responde 404 genérico. Se despoja la pila con estado (sesión,
// cookies, Inertia) para que sea cookieless; rate limit por IP porque es público. El `ref` es el TIPO de
// vista, no un secreto.
Route::get('/embed/network/{ref}', NetworkEmbedController::class)
    ->where('ref', '[a-z-]+')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([
        StartSession::class,
        AddQueuedCookiesToResponse::class,
        ShareErrorsFromSession::class,
        HandleInertiaRequests::class,
    ])
    ->name('embed.network');

Route::get('/', static fn () => redirect('/admin'));

// App Vue+Inertia — landing público del cliente (cara del servicio) + «Seguí tu pedido» (PÚBLICO por
// token, sin auth, sin PII). Deben ir ANTES del catch-all de /app para no ser capturadas por la
// redirección de compatibilidad.
Route::get('/app', HomeController::class)->name('app.home');
Route::get('/app/track/{token}', TrackController::class)->name('app.track');

// App de CAMPO del chofer (Vue+Inertia). Login propio (público) + pantallas protegidas por sesión.
Route::get('/app/login', [DriverAuthController::class, 'show'])->name('app.login');
Route::post('/app/login', [DriverAuthController::class, 'login']);
Route::middleware('auth')->group(function (): void {
    Route::post('/app/logout', [DriverAuthController::class, 'logout'])->name('app.logout');
    Route::get('/app/driver', DriverRouteController::class)->name('app.driver');
    // Inicio de ruta: marca la salida de todos los envíos del chofer → «en camino».
    Route::post('/app/driver/route/start', [DriverRouteController::class, 'start'])->name('app.driver.start');
    Route::post('/app/driver/stops/{shipment}/deliver', [DriverDeliveryController::class, 'confirm'])->name('app.driver.deliver');
});

// Compatibilidad: enlaces/marcadores antiguos de la SPA (/app...) sin ruta propia → panel admin.
Route::get('/app/{any?}', static fn () => redirect('/admin'))->where('any', '.*');
