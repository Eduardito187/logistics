<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\BuildsTaskCards;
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
     * el usuario puede acceder (gating por rol/permiso automático, en el trait). El orden es el del flujo del día.
     *
     * @return list<array{label: string, description: ?string, icon: ?string, url: string, tone: string, badge: ?string, badgeTone: string}>
     */
    public function cards(): array
    {
        return $this->resolveTaskCards([
            // Las tres tareas del día llevan a su ASISTENTE GUIADO (una decisión por pantalla), no al cockpit
            // denso: es el camino para quien recién empieza. Los cockpits completos siguen a un clic desde el
            // menú y desde la tarjeta «Full dashboard». Cada asistente se auto-filtra por su propio canAccess().
            ['class' => DispatchGuide::class, 'label' => __('Dispatch orders'), 'description' => __('Send the ready orders out, one simple step at a time.'), 'icon' => 'heroicon-o-truck', 'tone' => 'primary'],
            ['class' => PlanGuide::class, 'label' => __('Plan the day'), 'description' => __('Build the day\'s delivery route, one step at a time.'), 'icon' => 'heroicon-o-calendar-days'],
            ['class' => ReceiveGuide::class, 'label' => __('Receive goods'), 'description' => __('Receive merchandise step by step, one screen at a time.'), 'icon' => 'heroicon-o-inbox-arrow-down'],
            ['class' => LiveFleetMap::class, 'label' => __('Live map'), 'description' => __('Where every truck is, right now.'), 'icon' => 'heroicon-o-map'],
            ['class' => CustomersDirectory::class, 'label' => __('Customers'), 'description' => __('Find a customer and see their orders.'), 'icon' => 'heroicon-o-user-group'],
            ['class' => OrderPipeline::class, 'label' => __('Orders'), 'description' => __('Follow orders from start to delivery.'), 'icon' => 'heroicon-o-shopping-bag'],
            ['class' => NetworkHub::class, 'label' => __('The network'), 'description' => __('Stores, distribution centers and pickup points.'), 'icon' => 'heroicon-o-building-storefront'],
            ['class' => Warehouse3DTwin::class, 'label' => __('Warehouse in 3D'), 'description' => __('Design and view the warehouse layout.'), 'icon' => 'heroicon-o-cube'],
            ['class' => KpiDashboard::class, 'label' => __('How are we doing?'), 'description' => __('The key numbers at a glance.'), 'icon' => 'heroicon-o-chart-bar'],
            ['class' => ControlTower::class, 'label' => __('Full dashboard'), 'description' => __('The complete operations control tower.'), 'icon' => 'heroicon-o-signal'],
            ['class' => Configuration::class, 'label' => __('Settings'), 'description' => __('Platform options and setup.'), 'icon' => 'heroicon-o-cog-6-tooth'],
        ]);
    }
}
