<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Application\ReadModel\CycleCountView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Cycle count" (grupo «Move goods»): registrar un conteo cíclico (lectura física) de un SKU en una
 * ubicación (F10.2). Una acción de cabecera abre el formulario (ubicación, SKU, cantidad contada) y despacha
 * RecordCycleCount al bus CQRS; el cuerpo muestra una tabla de los conteos recientes (ListCycleCounts) con el
 * producto «Nombre (SKU)», la ubicación (código) y las cantidades sistema/contada/delta.
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; el conteo (ajusta
 * inventario) lo registra solo quien puede ajustar inventario (administrador + almacenero). El conteo queda
 * firmado por el usuario autenticado (W-044), nunca null.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). SKU y ubicación son selects BUSCABLES
 * con datos reales y búsqueda SERVER-SIDE (W-043/W-046), nunca un campo libre ni 500 opciones en memoria;
 * nunca se muestra el UUID (el SKU se ve como «Nombre (SKU)» y la ubicación por su código).
 */
final class CycleCount extends Page
{
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el maestro completo en memoria). */
    private const int SEARCH_LIMIT = 25;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected string $view = 'logistics-warehouse::filament.pages.cycle-count';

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
        return 32;
    }

    public static function getNavigationLabel(): string
    {
        return __('Cycle count');
    }

    public function getTitle(): string
    {
        return __('Cycle count');
    }

    /**
     * Acción de cabecera: formulario de conteo cíclico. Solo visible para quien puede ajustar inventario.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordCount')
                ->label(__('Record count'))
                ->icon('heroicon-o-clipboard-document-check')
                ->visible(static fn (): bool => self::canAdjustInventory())
                ->modalHeading(__('Record cycle count'))
                ->modalSubmitActionLabel(__('Record'))
                ->schema([
                    Select::make('location_id')
                        ->label(__('Location'))
                        // Búsqueda server-side por código (W-046): no carga el maestro completo en memoria.
                        ->getSearchResultsUsing(static fn (string $search): array => self::locationSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => self::locationLabel($value))
                        ->searchable()
                        ->required()
                        ->native(false),
                    Select::make('sku')
                        ->label(__('Product'))
                        ->helperText(__('Search the product being counted by name or SKU.'))
                        // SKU como select buscable con datos reales (W-043), no un TextInput libre.
                        ->getSearchResultsUsing(static fn (string $search): array => self::skuSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => $value !== null ? WarehouseProductNames::label($value) : null)
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('counted_quantity')
                        ->label(__('Counted quantity'))
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->recordCount($data);
                }),
        ];
    }

    /**
     * Datos de la vista: los conteos recientes ya en forma de fila para la tabla.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => $this->recentCounts(),
        ];
    }

    /**
     * Despacha el conteo (firmado por el usuario autenticado) y notifica el resultado.
     *
     * @param array<string, mixed> $data
     */
    private function recordCount(array $data): void
    {
        // Doble puerta: además de ocultar la acción, se re-verifica el permiso al ejecutar (defensa en profundidad).
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $locationId = trim(self::asString($data['location_id'] ?? ''));
        $sku = trim(self::asString($data['sku'] ?? ''));
        $counted = (int) ($data['counted_quantity'] ?? 0);

        try {
            app(CommandBus::class)->dispatch(new RecordCycleCount(
                locationId: $locationId,
                sku: $sku,
                countedQuantity: $counted,
                // Firma del conteo: el usuario autenticado del admin (W-044), nunca null en uso real.
                countedBy: self::currentActor(),
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Cycle count failed'))->body($e->getMessage())->danger()->send();

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Cycle count failed'))->danger()->send();

            return;
        }

        Notification::make()
            ->title(__('Cycle count recorded'))
            ->body(__('Counted :quantity of :product', ['quantity' => $counted, 'product' => WarehouseProductNames::label($sku)]))
            ->success()
            ->send();
    }

    /**
     * Filas de los conteos recientes: producto legible, ubicación por código, sistema/contada/delta. Tolerante
     * a fallos de lectura.
     *
     * @return list<array{product: string, location: string, system: int, counted: int, delta: int, counted_at: string}>
     */
    private function recentCounts(): array
    {
        try {
            /** @var list<CycleCountView> $views */
            $views = app(QueryBus::class)->ask(new ListCycleCounts(limit: 50));
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'product' => WarehouseProductNames::label($view->sku),
                'location' => $view->locationCode !== '' ? $view->locationCode : __('Unknown location'),
                'system' => $view->systemQuantity,
                'counted' => $view->countedQuantity,
                'delta' => $view->delta,
                'counted_at' => $view->countedAt,
            ];
        }

        return $rows;
    }

    /**
     * Identificador del usuario autenticado para firmar el conteo (id del admin), o null si no hay sesión.
     */
    private static function currentActor(): ?string
    {
        $id = Auth::id();

        return $id !== null ? (string) $id : null;
    }

    /**
     * Resultados de búsqueda de ubicaciones ACTIVAS por código (server-side). id→código; nunca el UUID.
     *
     * @return array<string, string>
     */
    private static function locationSearch(string $search): array
    {
        $search = trim($search);
        $options = [];
        try {
            $query = DB::table('warehouse_locations')->where('active', true);
            if ($search !== '') {
                $query->where('code', 'ilike', '%'.$search.'%');
            }
            foreach ($query->orderBy('code')->limit(self::SEARCH_LIMIT)->get(['id', 'code']) as $row) {
                $options[(string) $row->id] = (string) $row->code;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }

    /**
     * Etiqueta (código) de una ubicación por su id, para que el select muestre el valor ya elegido.
     */
    private static function locationLabel(?string $locationId): ?string
    {
        if ($locationId === null || $locationId === '') {
            return null;
        }

        try {
            $code = DB::table('warehouse_locations')->where('id', $locationId)->value('code');
        } catch (Throwable) {
            return null;
        }

        return is_string($code) ? $code : null;
    }

    /**
     * Resultados de búsqueda de SKUs con stock vigente por código (server-side), etiquetados «Nombre (SKU)».
     *
     * @return array<string, string>
     */
    private static function skuSearch(string $search): array
    {
        $search = trim($search);
        $options = [];
        try {
            $query = DB::table('warehouse_location_inventory')->where('quantity', '>', 0);
            if ($search !== '') {
                $query->where('sku', 'ilike', '%'.$search.'%');
            }
            $skus = $query->orderBy('sku')->distinct()->limit(self::SEARCH_LIMIT)->pluck('sku');
        } catch (Throwable) {
            return [];
        }

        foreach ($skus as $sku) {
            $options[(string) $sku] = WarehouseProductNames::label((string) $sku);
        }

        return $options;
    }

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
