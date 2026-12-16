<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Filament\Concerns\BuildsTaskCards;
use App\Filament\Support\PendingWorkCounts;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;

/**
 * «Modo simple» — la entrada por defecto del panel (ruta '/'): una pantalla de inicio pensada para que
 * CUALQUIERA, incluso quien nunca usó una computadora, sepa qué hacer. En vez de un menú con 113 opciones,
 * muestra el saludo y unas pocas TARJETAS GRANDES por TAREA ("Despachar pedidos", "Recibir mercadería",
 * "Ver el mapa…"), cada una con ícono y texto llano, que llevan directo a la pantalla correcta.
 *
 * Las tarjetas se AUTO-FILTRAN por permiso: cada una apunta a una página/recurso real y solo aparece si el
 * usuario puede acceder a ese destino (`canAccess()`). Así un administrador ve muchas y un supervisor de
 * tienda ve solo las suyas, sin configurar nada. El tablero completo (Torre de Control) queda a un clic,
 * como una tarjeta más. Solo presentación: no toca dominio; resuelve URLs de Filament de forma tolerante.
 */
final class SimpleStart extends Page
{
    use BuildsTaskCards;

    // Entrada por defecto del panel (servida en /admin): primer destino tras el login.
    protected static string $routePath = '/';

    // Primerísimo en la navegación (encima de la Torre de Control, sort -2).
    protected static ?int $navigationSort = -3;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.pages.simple-start';

    public static function getNavigationLabel(): string
    {
        return __('Home');
    }

    public function getTitle(): string
    {
        return __('Home');
    }

    // El saludo propio hace de encabezado; se suprime el header por defecto de la página.
    public function getHeading(): string
    {
        return '';
    }

    /** Cualquier cuenta que pueda entrar al admin ve el Modo simple. */
    public static function canAccess(): bool
    {
        return Auth::user() instanceof User;
    }

    /** Saludo por hora del día. */
    public function greeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => __('Good morning'),
            $hour < 19 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    /** Primer nombre del usuario para el saludo (vacío → sin nombre). */
    public function greetingName(): string
    {
        $user = Auth::user();
        $name = $user instanceof User ? trim((string) $user->name) : '';

        return $name === '' ? '' : explode(' ', $name)[0];
    }

    /**
     * Las tarjetas de tarea que el usuario PUEDE ver, ya resueltas a {label, description, icon, tone, url, badge}.
     * Cada candidata apunta a una clase (página o recurso de Filament); se incluye solo si la clase existe y
     * el usuario puede acceder (gating por rol/permiso automático, en el trait).
     *
     * El ORDEN sale del rol (Ola 7): el campo que recibe ve Recibir/Despachar primero; el que reparte, el Mapa
     * primero; admin y planificación, el orden del flujo del día. Es solo un preset de urgencia SOBRE el gating
     * que ya existe (no muestra nada que el rol no pueda abrir). Las tareas núcleo suman su conteo de pendientes
     * (señal viva cacheada, {@see PendingWorkCounts}) como badge, para decir de un vistazo dónde hay trabajo.
     *
     * @return list<array{label: string, description: ?string, icon: ?string, url: string, tone: string, badge: ?string, badgeTone: string}>
     */
    public function cards(): array
    {
        // Señal viva: conteos baratos y cacheados (nunca rompen la home). Se arman como badge solo si hay > 0.
        $dispatchReady = PendingWorkCounts::dispatchReady();
        $incoming = PendingWorkCounts::incomingToReceive();

        $candidates = [
            // Las tres tareas del día llevan a su ASISTENTE GUIADO (una decisión por pantalla), no al cockpit
            // denso: es el camino para quien recién empieza. Los cockpits completos siguen a un clic desde el
            // menú y desde la tarjeta «Full dashboard». Cada asistente se auto-filtra por su propio canAccess().
            ['key' => 'dispatch', 'class' => DispatchGuide::class, 'label' => __('Dispatch orders'), 'description' => __('Send the ready orders out, one simple step at a time.'), 'icon' => 'heroicon-o-truck', 'tone' => 'primary', 'badge' => $dispatchReady > 0 ? __(':count ready', ['count' => $dispatchReady]) : null, 'badgeTone' => 'primary'],
            ['key' => 'plan', 'class' => PlanGuide::class, 'label' => __('Plan the day'), 'description' => __('Build the day\'s delivery route, one step at a time.'), 'icon' => 'heroicon-o-calendar-days'],
            ['key' => 'receive', 'class' => ReceiveGuide::class, 'label' => __('Receive goods'), 'description' => __('Receive merchandise step by step, one screen at a time.'), 'icon' => 'heroicon-o-inbox-arrow-down', 'badge' => $incoming > 0 ? __(':count incoming', ['count' => $incoming]) : null, 'badgeTone' => 'primary'],
            ['key' => 'map', 'class' => LiveFleetMap::class, 'label' => __('Live map'), 'description' => __('Where every truck is, right now.'), 'icon' => 'heroicon-o-map'],
            ['key' => 'customers', 'class' => CustomersDirectory::class, 'label' => __('Customers'), 'description' => __('Find a customer and see their orders.'), 'icon' => 'heroicon-o-user-group'],
            ['key' => 'orders', 'class' => OrderPipeline::class, 'label' => __('Orders'), 'description' => __('Follow orders from start to delivery.'), 'icon' => 'heroicon-o-shopping-bag'],
            ['key' => 'network', 'class' => NetworkHub::class, 'label' => __('The network'), 'description' => __('Stores, distribution centers and pickup points.'), 'icon' => 'heroicon-o-building-storefront'],
            ['key' => 'warehouse3d', 'class' => Warehouse3DTwin::class, 'label' => __('Warehouse in 3D'), 'description' => __('Design and view the warehouse layout.'), 'icon' => 'heroicon-o-cube'],
            ['key' => 'kpi', 'class' => KpiDashboard::class, 'label' => __('How are we doing?'), 'description' => __('The key numbers at a glance.'), 'icon' => 'heroicon-o-chart-bar'],
            ['key' => 'control_tower', 'class' => ControlTower::class, 'label' => __('Full dashboard'), 'description' => __('The complete operations control tower.'), 'icon' => 'heroicon-o-signal'],
            ['key' => 'settings', 'class' => Configuration::class, 'label' => __('Settings'), 'description' => __('Platform options and setup.'), 'icon' => 'heroicon-o-cog-6-tooth'],
        ];

        return $this->resolveTaskCards($this->orderByRole($candidates));
    }

    /**
     * Reordena las candidatas poniendo PRIMERO las tareas que el rol prioriza; el resto conserva el orden del
     * flujo del día. No cambia el gating: cada tarjeta igual se filtra por su propio `canAccess()` en el trait,
     * así reordenar nunca muestra algo que el rol no pueda abrir. Preset vacío = orden del flujo (sin reordenar).
     *
     * @param  list<array<string, mixed>> $candidates
     * @return list<array<string, mixed>>
     */
    private function orderByRole(array $candidates): array
    {
        $priority = $this->priorityKeysForRole();
        if ($priority === []) {
            return $candidates;
        }

        $ranked = [];
        $rest = [];
        foreach ($candidates as $candidate) {
            $key = is_string($candidate['key'] ?? null) ? $candidate['key'] : '';
            $rank = array_search($key, $priority, true);
            if ($rank !== false) {
                $ranked[$rank] = $candidate;
            } else {
                $rest[] = $candidate;
            }
        }

        ksort($ranked);

        return array_values([...$ranked, ...$rest]);
    }

    /**
     * Claves de tarea que cada familia de rol ve primero (preset de urgencia). Sale del rol, sin configurar nada.
     * Lista vacía = orden del flujo del día (admin / planificación, que ven todo en el orden de hoy).
     *
     * @return list<string>
     */
    private function priorityKeysForRole(): array
    {
        $user = Auth::user();
        if (!$user instanceof User) {
            return [];
        }

        $roles = array_map(static fn (Role $role): string => $role->value, $user->roles());

        // Admin y planificación ven todo en el orden del flujo del día (no se reordena).
        if (array_intersect($roles, [Role::Admin->value, Role::Planificador->value]) !== []) {
            return [];
        }

        // Campo/oficina que RECIBE (tienda, almacén, preparación, supervisor de tienda): recibir y despachar primero.
        if (array_intersect($roles, [Role::Tienda->value, Role::Almacenero->value, Role::Preparador->value, Role::Supervisor->value]) !== []) {
            return ['receive', 'dispatch'];
        }

        // Campo que REPARTE (chofer, tripulante, transportista): el mapa primero, luego despachar.
        if (array_intersect($roles, [Role::Chofer->value, Role::Tripulante->value, Role::Transportista->value]) !== []) {
            return ['map', 'dispatch'];
        }

        return [];
    }
}
