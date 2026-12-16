<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Cockpit "Stock velocity (ABC)" (grupo Operations): tablero de SOLO lectura que deriva, del ledger de
 * movimientos, la salida por SKU en un rango y su clasificación ABC (Pareto). No es un CRUD ni una
 * proyección persistida: la clasificación se calcula on-demand por el QueryBus (GetSkuVelocity).
 *
 * El rango de fechas y el almacén se eligen por una acción de cabecera (filtro); por defecto, los últimos
 * 30 días y todos los almacenes. Texto visible en inglés (regla 5); comentarios en español (regla 6). El
 * almacén se elige por nombre (select buscable con datos reales), nunca por UUID.
 */
final class StockVelocityDashboard extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected string $view = 'logistics-inventory::filament.pages.stock-velocity-dashboard';

    /** Fecha inicial del rango (Y-m-d). Null se resuelve a hace 30 días al consultar. */
    public ?string $from = null;

    /** Fecha final del rango (Y-m-d). Null se resuelve a hoy al consultar. */
    public ?string $to = null;

    /** Almacén elegido (id); null = todos los almacenes. Se muestra por nombre, nunca el UUID. */
    public ?string $warehouseId = null;

    public function mount(): void
    {
        // Rango por defecto: últimos 30 días (coincide con el default del query handler).
        $this->from = date('Y-m-d', strtotime('-30 days'));
        $this->to = date('Y-m-d');
    }

    // Tucado: se alcanza desde el hub de sección WarehouseHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationSort(): int
    {
        return 21;
    }

    public static function getNavigationLabel(): string
    {
        return __('Stock velocity (ABC)');
    }

    public function getTitle(): string
    {
        return __('Stock velocity (ABC)');
    }

    /**
     * Acción de cabecera "Filters": elige el rango de fechas y, opcionalmente, un almacén (por nombre).
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('filters')
                ->label(__('Filters'))
                ->icon('heroicon-o-funnel')
                ->color('gray')
                ->modalHeading(__('Velocity filters'))
                ->modalSubmitActionLabel(__('Apply'))
                ->fillForm(fn (): array => [
                    'from' => $this->from,
                    'to' => $this->to,
                    'warehouse_id' => $this->warehouseId,
                ])
                ->schema([
                    DatePicker::make('from')
                        ->label(__('From'))
                        ->native(false)
                        ->default(date('Y-m-d', strtotime('-30 days')))
                        ->required(),
                    DatePicker::make('to')
                        ->label(__('To'))
                        ->native(false)
                        ->default(date('Y-m-d'))
                        ->required(),
                    Select::make('warehouse_id')
                        ->label(__('Warehouse'))
                        ->native(false)
                        ->searchable()
                        ->placeholder(__('All warehouses'))
                        ->options(fn (): array => self::warehouseOptions()),
                ])
                ->action(function (array $data): void {
                    $this->from = substr((string) $data['from'], 0, 10);
                    $this->to = substr((string) $data['to'], 0, 10);
                    $warehouse = $data['warehouse_id'] ?? null;
                    $this->warehouseId = is_string($warehouse) && $warehouse !== '' ? $warehouse : null;
                }),
        ];
    }

    /**
     * Datos de la vista: filas de velocidad ya clasificadas (ABC) y las etiquetas del filtro vigente.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => $this->velocityRows(),
            'from' => $this->from,
            'to' => $this->to,
            'warehouseLabel' => $this->warehouseId === null
                ? __('All warehouses')
                : (self::warehouseOptions()[$this->warehouseId] ?? __('Unknown warehouse')),
        ];
    }

    /**
     * Filas de velocidad por SKU con su clase ABC y el color del badge. Tolerante a fallos de lectura.
     *
     * @return list<array{sku: string, outflow_qty: int, movements: int, abc_class: string, abc_color: string, share_pct: float}>
     */
    private function velocityRows(): array
    {
        try {
            /** @var list<SkuVelocityView> $views */
            $views = app(QueryBus::class)->ask(new GetSkuVelocity(
                from: $this->from,
                to: $this->to,
                warehouseId: $this->warehouseId,
            ));
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'sku' => $view->sku,
                'outflow_qty' => $view->outflowQty,
                'movements' => $view->movements,
                'abc_class' => $view->abcClass,
                'abc_color' => self::abcColor($view->abcClass),
                'share_pct' => $view->sharePct,
            ];
        }

        return $rows;
    }

    /**
     * Color del badge por clase ABC: A (más valiosa) destaca, C es neutra.
     */
    private static function abcColor(string $abcClass): string
    {
        return match ($abcClass) {
            'A' => 'success',
            'B' => 'warning',
            default => 'gray',
        };
    }

    /**
     * Opciones id→nombre de almacenes (network_nodes) para el select del filtro. Lectura cross-context
     * read-only (sin dep composer), tolerante a tabla ausente; nunca muestra el UUID.
     *
     * @return array<string, string>
     */
    private static function warehouseOptions(): array
    {
        $options = [];
        try {
            foreach (DB::table('network_nodes')->orderBy('name')->get(['id', 'name']) as $row) {
                $options[(string) $row->id] = (string) $row->name;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }
}
