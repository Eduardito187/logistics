<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Logistics\Settings\Presentation\Filament\Pages\Configuration;
use Logistics\Telemetry\Presentation\Filament\Pages\LiveFleetMap;
use Throwable;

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
     * Las tarjetas de tarea que el usuario PUEDE ver, ya resueltas a {label, description, icon, tone, url}.
     * Cada candidata apunta a una clase (página o recurso de Filament); se incluye solo si la clase existe y
     * el usuario puede acceder (gating por rol/permiso automático). El orden es el del flujo del día.
     *
     * @return list<array{label: string, description: string, icon: string, tone: string, url: string}>
     */
    public function cards(): array
    {
        // [clase, label, descripción, ícono, tono]. El tono pinta el acento de la tarjeta (primario = acción
        // principal del día; los demás, neutros). Cada clase se traduce a una URL si el usuario tiene acceso.
        $candidates = [
            // Las tres tareas del día llevan a su ASISTENTE GUIADO (una decisión por pantalla), no al cockpit
            // denso: es el camino para quien recién empieza. Los cockpits completos siguen a un clic desde el
            // menú y desde la tarjeta «Full dashboard». Cada asistente se auto-filtra por su propio canAccess().
            [DispatchGuide::class, __('Dispatch orders'), __('Send the ready orders out, one simple step at a time.'), 'heroicon-o-truck', 'primary'],
            [PlanGuide::class, __('Plan the day'), __('Build the day\'s delivery route, one step at a time.'), 'heroicon-o-calendar-days', 'neutral'],
            [ReceiveGuide::class, __('Receive goods'), __('Receive merchandise step by step, one screen at a time.'), 'heroicon-o-inbox-arrow-down', 'neutral'],
            [LiveFleetMap::class, __('Live map'), __('Where every truck is, right now.'), 'heroicon-o-map', 'neutral'],
            [CustomersDirectory::class, __('Customers'), __('Find a customer and see their orders.'), 'heroicon-o-user-group', 'neutral'],
            [OrderPipeline::class, __('Orders'), __('Follow orders from start to delivery.'), 'heroicon-o-shopping-bag', 'neutral'],
            [Warehouse3DTwin::class, __('Warehouse in 3D'), __('Design and view the warehouse layout.'), 'heroicon-o-cube', 'neutral'],
            [KpiDashboard::class, __('How are we doing?'), __('The key numbers at a glance.'), 'heroicon-o-chart-bar', 'neutral'],
            [ControlTower::class, __('Full dashboard'), __('The complete operations control tower.'), 'heroicon-o-signal', 'neutral'],
            [Configuration::class, __('Settings'), __('Platform options and setup.'), 'heroicon-o-cog-6-tooth', 'neutral'],
        ];

        $cards = [];
        foreach ($candidates as [$class, $label, $description, $icon, $tone]) {
            $url = $this->urlIfAllowed($class);
            if ($url === null) {
                continue;
            }
            $cards[] = [
                'label' => $label,
                'description' => $description,
                'icon' => $icon,
                'tone' => $tone,
                'url' => $url,
            ];
        }

        return $cards;
    }

    /**
     * URL de una página/recurso de Filament SOLO si el usuario puede acceder; null si la clase no existe, no
     * tiene `canAccess()` que pase, o su ruta no está registrada. Tolerante: nunca rompe el landing.
     *
     * @param class-string $class
     */
    private function urlIfAllowed(string $class): ?string
    {
        try {
            if (!class_exists($class)) {
                return null;
            }
            if (method_exists($class, 'canAccess') && !$class::canAccess()) {
                return null;
            }

            /** @var string $url */
            $url = $class::getUrl();

            return $url;
        } catch (Throwable) {
            return null;
        }
    }
}
