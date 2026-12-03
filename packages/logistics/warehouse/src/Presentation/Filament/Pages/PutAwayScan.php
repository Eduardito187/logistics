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
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\ProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Put-away (scan)" (grupo Network): ubicar stock recibido escaneando el CÓDIGO DE FÁBRICA del
 * producto (F10.1). Una acción de cabecera abre el formulario de escaneo (código de barras, nodo, ubicación
 * destino y cantidad) y despacha PutAwayScannedStock al bus CQRS, con Notification del resultado (muestra el
 * producto resuelto como «Nombre (SKU)», nunca "bulto").
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Nodo por nombre y ubicación por
 * código (selects buscables con datos reales), nunca UUID a la vista.
 */
final class PutAwayScan extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-down-on-square';

    protected string $view = 'logistics-warehouse::filament.pages.put-away-scan';

    public static function getNavigationGroup(): string
    {
        return __('Network');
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
                ->modalHeading(__('Put away received stock'))
                ->modalSubmitActionLabel(__('Put away'))
                ->schema([
                    TextInput::make('barcode')
                        ->label(__('Factory barcode'))
                        ->helperText(__('Scan the product barcode printed by the manufacturer.'))
                        ->required()
                        ->autofocus(),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->options(WarehouseNodeNames::map())
                        ->searchable()
                        ->required()
                        ->native(false)
                        ->live(),
                    Select::make('location_id')
                        ->label(__('Destination location'))
                        ->options(fn (Get $get): array => self::locationOptions(self::asString($get('node_id'))))
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('quantity')
                        ->label(__('Quantity'))
                        ->numeric()
                        ->minValue(1)
                        ->required(),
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
     * Opciones id→código de ubicaciones ACTIVAS, acotadas a un nodo si se eligió. Lectura directa (mismo
     * package); nunca muestra el UUID.
     *
     * @return array<string, string>
     */
    private static function locationOptions(string $nodeId): array
    {
        $options = [];
        try {
            $query = DB::table('warehouse_locations')->where('active', true);
            if ($nodeId !== '') {
                $query->where('node_id', $nodeId);
            }
            foreach ($query->orderBy('code')->limit(500)->get(['id', 'code']) as $row) {
                $options[(string) $row->id] = (string) $row->code;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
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
