<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Support\Cockpit\TransportBoard;
use BackedEnum;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;

/**
 * Cockpit de GESTIÓN DE TRANSPORTE (TMS — ROADMAP 3.4): una sola vista que unifica el transporte de flota
 * PROPIA y el TERCERIZADO con sus viajes (tracks), su estado y su costo del período, y los totales
 * combinados. CONSOLIDA lo que ya existe (fleetops para costos propios y liquidaciones de tercero,
 * carriers para los viajes tercerizados) sin reconstruir nada: toda la lectura la compone TransportBoard.
 *
 * Página cockpit (`.distrack-cockpit`), SOLO lectura (sin comandos), alcance de oficina (admin/supervisor).
 * Texto visible en inglés (regla 5); nunca UUID en pantalla (vehículo por placa, transportista por nombre).
 */
final class TransportManagement extends Page
{
    use TuckedUnderHub;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    // En Flota, junto al tablero de salud de flota (costos y tracks de transporte).
    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.transport-management';

    /** Ventana del período en días (botones 7 / 30 / 90); solo reselecciona la lectura, no muta nada. */
    public int $days = 30;

    // Fuera del menú: su hogar es el hub «Fleet & people» (FleetHub), que lo ofrece como tarjeta. No es
    // un ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public static function getNavigationLabel(): string
    {
        return __('Transport management');
    }

    public function getTitle(): string
    {
        return __('Transport management');
    }

    // El encabezado propio del cockpit hace de título; se suprime el header por defecto de la página.
    public function getHeading(): string
    {
        return '';
    }

    /** Fija la ventana del período (solo valores previstos; cualquier otro cae a 30). */
    public function setPeriod(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    /**
     * Tablero unificado de transporte (propio + tercero) del período, en primitivos y tolerante.
     *
     * @return array{period: array{days: int, from: string, to: string}, own: array<string, mixed>, carrier: array<string, mixed>, totals: array<string, mixed>}
     */
    #[Computed]
    public function board(): array
    {
        return app(TransportBoard::class)->overview($this->days);
    }
}
