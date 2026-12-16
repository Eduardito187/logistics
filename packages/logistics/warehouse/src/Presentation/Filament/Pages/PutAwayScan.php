<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAway;
use Logistics\Warehouse\Application\ReadModel\BinSuggestionView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Put-away (scan)" (grupo «Move goods»): ubicar stock recibido escaneando el CÓDIGO DE FÁBRICA del
 * producto (F10.1). Una acción de cabecera abre el formulario de escaneo (código de barras, nodo, ubicación
 * destino y cantidad) y despacha PutAwayScannedStock al bus CQRS, con Notification del resultado (muestra el
 * producto resuelto como «Nombre (SKU)», nunca "bulto").
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; el put-away (ajusta
 * inventario) lo hace solo quien puede ajustar inventario (administrador + almacenero).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Nodo por nombre y ubicación por
 * código (selects buscables con datos reales, búsqueda SERVER-SIDE — W-046), nunca UUID a la vista.
 */
final class PutAwayScan extends Page
{
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el maestro completo en memoria). */
    private const int SEARCH_LIMIT = 25;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-down-on-square';

    protected string $view = 'logistics-warehouse::filament.pages.put-away-scan';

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
        return 31;
    }

    public static function getNavigationLabel(): string
    {
        return __('Put-away (scan)');
    }

    public function getTitle(): string
    {
        return __('Put-away (scan)');
    }

    /**
     * Acción de cabecera: formulario de escaneo y put-away.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('putAway')
                ->label(__('Scan & put away'))
                ->icon('heroicon-o-arrow-down-on-square')
                ->visible(static fn (): bool => self::canAdjustInventory())
                ->modalHeading(__('Put away received stock'))
                ->modalSubmitActionLabel(__('Put away'))
                ->schema([
                    TextInput::make('barcode')
                        ->label(__('Factory barcode'))
                        ->helperText(__('Scan the product barcode printed by the manufacturer.'))
                        ->required()
                        ->autofocus()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::applySuggestion($get, $set)),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->options(WarehouseNodeNames::map())
                        ->searchable()
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::applySuggestion($get, $set)),
                    TextInput::make('quantity')
                        ->label(__('Quantity'))
                        ->numeric()
                        ->minValue(1)
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => self::applySuggestion($get, $set)),
                    Select::make('location_id')
                        ->label(__('Destination location'))
                        // Búsqueda server-side por código, acotada al nodo elegido (W-046): no carga el maestro.
                        ->getSearchResultsUsing(fn (string $search, Get $get): array => self::locationSearch($search, self::asString($get('node_id'))))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => self::locationLabel($value))
                        // El slotting (OLA VI, F11.3) preselecciona el mejor bin; sigue siendo editable a mano.
                        ->helperText(fn (Get $get): string => self::suggestionHint($get))
                        ->searchable()
                        ->required()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $this->putAway($data);
                }),
        ];
    }

    /**
     * Despacha el put-away y notifica el resultado (producto resuelto como «Nombre (SKU)»).
     *
     * @param array<string, mixed> $data
     */
    private function putAway(array $data): void
    {
        // Doble puerta: además de ocultar la acción, se re-verifica el permiso al ejecutar (defensa en profundidad).
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $barcode = trim(self::asString($data['barcode'] ?? ''));
        $nodeId = trim(self::asString($data['node_id'] ?? ''));
        $locationId = trim(self::asString($data['location_id'] ?? ''));
        $quantity = (int) ($data['quantity'] ?? 0);

        try {
            app(CommandBus::class)->dispatch(new PutAwayScannedStock(
                barcode: $barcode,
                nodeId: $nodeId,
                locationId: $locationId,
                quantity: $quantity,
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Put-away failed'))->body($e->getMessage())->danger()->send();

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Put-away failed'))->danger()->send();

            return;
        }

        // Si el código resuelve a un SKU conocido, mostramos el producto legible; si no, el propio código.
        $sku = self::resolveSku($barcode);
        $product = $sku !== null ? WarehouseProductNames::label($sku) : $barcode;

        Notification::make()
            ->title(__('Stock put away'))
            ->body(__(':quantity units of :product', ['quantity' => $quantity, 'product' => $product]))
            ->success()
            ->send();
    }

    /**
     * Resultados de búsqueda id→código de ubicaciones ACTIVAS por código (server-side), acotados a un nodo si
     * se eligió (W-046). Lectura directa (mismo package); nunca muestra el UUID.
     *
     * @return array<string, string>
     */
    private static function locationSearch(string $search, string $nodeId): array
    {
        $search = trim($search);
        $options = [];
        try {
            $query = DB::table('warehouse_locations')->where('active', true);
            if ($nodeId !== '') {
                $query->where('node_id', $nodeId);
            }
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
     * Etiqueta (código) de una ubicación por su id, para que el select muestre el valor ya elegido o el bin
     * preseleccionado por el slotting.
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
     * Preselecciona el bin sugerido por el slotting (OLA VI, F11.3) cuando ya hay código, nodo y cantidad.
     * No pisa una elección manual si no hay sugerencia; el operador siempre puede cambiarla.
     */
    private static function applySuggestion(Get $get, Set $set): void
    {
        $suggestion = self::suggest(
            self::asString($get('barcode')),
            self::asString($get('node_id')),
            (int) ($get('quantity') ?? 0),
        );

        if ($suggestion !== null) {
            $set('location_id', $suggestion->locationId);
        }
    }

    /**
     * Texto de ayuda del select de destino con la sugerencia del slotting ("Suggested bin: <code> —
     * <reason>"), o cadena vacía si todavía no hay datos suficientes o no hay sugerencia.
     */
    private static function suggestionHint(Get $get): string
    {
        $suggestion = self::suggest(
            self::asString($get('barcode')),
            self::asString($get('node_id')),
            (int) ($get('quantity') ?? 0),
        );

        if ($suggestion === null) {
            return '';
        }

        return __('Suggested bin: :code — :reason', ['code' => $suggestion->code, 'reason' => $suggestion->reason]);
    }

    /**
     * Mejor bin sugerido por el slotting para el escaneo actual, o null si falta un dato, el código no
     * resuelve a un SKU o no hay candidato. Tolerante a fallos (nunca rompe el formulario).
     */
    private static function suggest(string $barcode, string $nodeId, int $quantity): ?BinSuggestionView
    {
        $barcode = trim($barcode);
        $nodeId = trim($nodeId);
        if ($barcode === '' || $nodeId === '' || $quantity < 1) {
            return null;
        }

        $sku = self::resolveSku($barcode);
        if ($sku === null) {
            return null;
        }

        try {
            $suggestions = app(QueryBus::class)->ask(new SuggestBinForPutAway($sku, $nodeId, $quantity, 1));
        } catch (Throwable) {
            return null;
        }

        $first = is_array($suggestions) ? ($suggestions[0] ?? null) : null;

        return $first instanceof BinSuggestionView ? $first : null;
    }

    /**
     * SKU al que apunta un código de barras escaneado, o null si no está mapeado. Tolerante a fallos.
     */
    private static function resolveSku(string $barcode): ?string
    {
        try {
            $row = DB::table('warehouse_product_barcodes')
                ->where('barcode', ProductBarcode::normalizeBarcode($barcode))
                ->first(['sku']);
        } catch (Throwable) {
            return null;
        }

        return $row !== null ? (string) $row->sku : null;
    }

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
