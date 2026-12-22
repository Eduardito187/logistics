<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;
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
 * producto (F10.1), con un flujo SCAN-FIRST de cuerpo persistente: el foco vive en un input de escaneo que, al
 * Enter del lector, resuelve el código a SKU (ResolveBarcode), preselecciona el mejor bin (SuggestBinForPutAway)
 * mostrando su razón, deja ajustar la cantidad, despacha PutAwayScannedStock y suma la línea a un FEED vivo de la
 * sesión; el foco vuelve al input sin cerrar nada. El nodo se elige UNA vez y se RECUERDA entre escaneos.
 *
 * Se conserva una acción de cabecera ("Scan & put away") con el formulario completo —selects buscables
 * server-side— como camino alternativo para elegir un bin a mano; el flujo primario es el cuerpo.
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; el put-away (ajusta
 * inventario) lo hace solo quien puede ajustar inventario (administrador + almacenero).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Nodo por nombre y ubicación por
 * código (selects buscables con datos reales, búsqueda SERVER-SIDE — W-046), nunca UUID a la vista.
 */
final class PutAwayScan extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;
    use TuckedUnderHub;
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el maestro completo en memoria). */
    private const int SEARCH_LIMIT = 25;

    /** Máximo de líneas que conserva el feed vivo de la sesión (lo más reciente primero). */
    private const int FEED_LIMIT = 30;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-down-on-square';

    protected string $view = 'logistics-warehouse::filament.pages.put-away-scan';

    /** Nodo de trabajo, elegido una vez y recordado entre escaneos (nunca UUID a la vista: se muestra por nombre). */
    public ?string $nodeId = null;

    /** Código de barras escaneado pendiente de ubicar. */
    public string $scanBarcode = '';

    /** Cantidad a ubicar del escaneo actual. */
    public int $scanQuantity = 1;

    /** SKU resuelto del código escaneado (null = aún sin resolver o no mapeado). */
    public ?string $resolvedSku = null;

    /** Etiqueta «Nombre (SKU)» del producto resuelto. */
    public ?string $resolvedProduct = null;

    /** Bin sugerido por el slotting para el escaneo actual (id interno, no se muestra). */
    public ?string $suggestedLocationId = null;

    /** Código legible del bin sugerido. */
    public ?string $suggestedBinCode = null;

    /** Razón (en inglés) de la sugerencia de bin. */
    public ?string $suggestedReason = null;

    /** Verdadero cuando el último escaneo no está mapeado a ningún SKU (muestra el atajo de registro). */
    public bool $barcodeUnmapped = false;

    /**
     * Feed vivo de los put-aways de esta sesión, lo más reciente primero.
     *
     * @var list<array{product: string, quantity: int, bin: string, at: string}>
     */
    public array $feed = [];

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
     * Acciones de cabecera: formulario completo de escaneo (bin a mano) y registro de un código no mapeado.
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
            Action::make('registerBarcode')
                ->label(__('Register barcode'))
                ->icon('heroicon-o-plus-circle')
                ->color('gray')
                ->visible(static fn (): bool => self::canAdjustInventory())
                ->modalHeading(__('Map barcode to product'))
                ->modalSubmitActionLabel(__('Register'))
                // Prellena el código del último escaneo sin resolver, para no reescribirlo.
                ->fillForm(fn (): array => ['barcode' => $this->scanBarcode, 'node_id' => $this->nodeId])
                ->schema([
                    TextInput::make('barcode')
                        ->label(__('Factory barcode'))
                        ->required(),
                    Select::make('sku')
                        ->label(__('Product'))
                        ->helperText(__('Search the product this barcode belongs to by name or SKU.'))
                        ->getSearchResultsUsing(static fn (string $search): array => self::skuSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => $value !== null ? WarehouseProductNames::label($value) : null)
                        ->searchable()
                        ->required()
                        ->native(false),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->options(WarehouseNodeNames::map())
                        ->searchable()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $this->registerBarcode($data);
                }),
        ];
    }

    /**
     * Resuelve el código escaneado (ResolveBarcode) y preselecciona el bin sugerido (SuggestBinForPutAway), sin
     * cerrar nada. Si el código no está mapeado, marca el estado para mostrar el atajo de registro. Tolerante a
     * fallos: nunca rompe la página. El foco vuelve por evento de navegador desde la vista.
     */
    public function resolveScan(): void
    {
        $this->resetResolved();

        $barcode = trim($this->scanBarcode);
        $nodeId = trim(self::asString($this->nodeId));
        if ($nodeId === '') {
            Notification::make()->title(__('Choose a node first.'))->warning()->send();
            $this->dispatch('putaway-focus-node');

            return;
        }
        if ($barcode === '') {
            $this->dispatch('putaway-focus-scan');

            return;
        }

        $sku = null;
        try {
            $resolved = app(QueryBus::class)->ask(new ResolveBarcode($barcode));
            $sku = is_string($resolved) && $resolved !== '' ? $resolved : null;
        } catch (Throwable) {
            $sku = null;
        }

        if ($sku === null) {
            // Código sin mapear: no perdemos la sesión; se ofrece el atajo a RegisterProductBarcode.
            $this->barcodeUnmapped = true;
            $this->dispatch('putaway-focus-scan');

            return;
        }

        $this->resolvedSku = $sku;
        $this->resolvedProduct = WarehouseProductNames::label($sku);

        $quantity = $this->scanQuantity > 0 ? $this->scanQuantity : 1;
        $suggestion = self::suggestForSku($sku, $nodeId, $quantity);
        if ($suggestion !== null) {
            $this->suggestedLocationId = $suggestion->locationId;
            $this->suggestedBinCode = $suggestion->code;
            $this->suggestedReason = $suggestion->reason;
        }

        // Resuelto: el foco pasa a la cantidad para confirmar con un segundo Enter.
        $this->dispatch('putaway-focus-quantity');
    }

    /**
     * Despacha el put-away del escaneo resuelto contra el bin sugerido y suma la línea al feed vivo. Reenfoca el
     * input de escaneo sin cerrar nada.
     */
    public function putAwayScanned(): void
    {
        // Doble puerta: además de ocultar la acción, se re-verifica el permiso al ejecutar (defensa en profundidad).
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $barcode = trim($this->scanBarcode);
        $nodeId = trim(self::asString($this->nodeId));
        $locationId = trim(self::asString($this->suggestedLocationId));
        $quantity = $this->scanQuantity > 0 ? $this->scanQuantity : 0;

        if ($this->resolvedSku === null || $barcode === '') {
            Notification::make()->title(__('Scan a product barcode first.'))->warning()->send();
            $this->dispatch('putaway-focus-scan');

            return;
        }
        if ($locationId === '') {
            // Sin bin sugerido: dirigir al formulario completo (acción de cabecera) para elegir uno a mano.
            Notification::make()
                ->title(__('No bin suggestion'))
                ->body(__('Use "Scan & put away" above to choose a destination location manually.'))
                ->warning()
                ->send();

            return;
        }
        if ($quantity < 1) {
            Notification::make()->title(__('Enter a quantity of at least 1.'))->warning()->send();
            $this->dispatch('putaway-focus-quantity');

            return;
        }

        try {
            app(CommandBus::class)->dispatch(new PutAwayScannedStock(
                barcode: $barcode,
                nodeId: $nodeId,
                locationId: $locationId,
                quantity: $quantity,
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Put-away failed'))->body($e->getMessage())->danger()->send();
            $this->dispatch('putaway-focus-scan');

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Put-away failed'))->danger()->send();
            $this->dispatch('putaway-focus-scan');

            return;
        }

        $product = $this->resolvedProduct ?? WarehouseProductNames::label($this->resolvedSku);
        $bin = $this->suggestedBinCode ?? self::locationLabel($locationId) ?? '';

        // Línea nueva al frente del feed; se acota el largo para no crecer sin límite en la sesión.
        array_unshift($this->feed, [
            'product' => $product,
            'quantity' => $quantity,
            'bin' => $bin,
            'at' => Carbon::now()->format('H:i:s'),
        ]);
        $this->feed = array_slice($this->feed, 0, self::FEED_LIMIT);

        Notification::make()
            ->title(__('Stock put away'))
            ->body(__(':quantity units of :product', ['quantity' => $quantity, 'product' => $product]))
            ->success()
            ->send();

        // Listo para el próximo escaneo: se limpia el renglón y el foco vuelve al lector.
        $this->scanBarcode = '';
        $this->scanQuantity = 1;
        $this->resetResolved();
        $this->dispatch('putaway-focus-scan');
    }

    /**
     * Da de alta el mapeo código→SKU desde el atajo inline y reanuda la resolución del escaneo pendiente.
     *
     * @param array<string, mixed> $data
     */
    private function registerBarcode(array $data): void
    {
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $barcode = trim(self::asString($data['barcode'] ?? ''));
        $sku = trim(self::asString($data['sku'] ?? ''));
        $node = trim(self::asString($data['node_id'] ?? ''));

        try {
            app(CommandBus::class)->dispatch(new RegisterProductBarcode(
                barcode: $barcode,
                sku: $sku,
                nodeId: $node !== '' ? $node : null,
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Could not register barcode'))->body($e->getMessage())->danger()->send();

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Could not register barcode'))->danger()->send();

            return;
        }

        Notification::make()->title(__('Barcode registered'))->success()->send();

        // Reanuda el flujo: con el código ya mapeado, se vuelve a resolver el escaneo pendiente.
        $this->scanBarcode = $barcode;
        $this->resolveScan();
    }

    /**
     * Despacha el put-away del formulario completo (bin a mano) y notifica el resultado (producto resuelto como
     * «Nombre (SKU)»).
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

    /** Limpia el estado de resolución del escaneo actual (sin tocar nodo ni feed). */
    private function resetResolved(): void
    {
        $this->resolvedSku = null;
        $this->resolvedProduct = null;
        $this->suggestedLocationId = null;
        $this->suggestedBinCode = null;
        $this->suggestedReason = null;
        $this->barcodeUnmapped = false;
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

        // Nombres resueltos EN LOTE para el set de resultados (un solo WHERE IN), nunca un WHERE por SKU.
        $skuList = array_values(array_map('strval', $skus->all()));
        $labels = WarehouseProductNames::labels($skuList);
        foreach ($skuList as $sku) {
            $options[$sku] = $labels[$sku] ?? $sku;
        }

        return $options;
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

        return self::suggestForSku($sku, $nodeId, $quantity);
    }

    /**
     * Mejor bin sugerido por el slotting para un SKU ya resuelto, o null si no hay candidato. Tolerante a fallos.
     */
    private static function suggestForSku(string $sku, string $nodeId, int $quantity): ?BinSuggestionView
    {
        if ($sku === '' || $nodeId === '' || $quantity < 1) {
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
