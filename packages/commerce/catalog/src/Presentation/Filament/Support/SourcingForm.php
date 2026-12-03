<?php

declare(strict_types=1);

namespace Commerce\Catalog\Presentation\Filament\Support;

use Commerce\Catalog\Application\Command\SetProductBarcodes\SetProductBarcodes;
use Commerce\Catalog\Application\Command\SetProductPriority\SetProductPriority;
use Commerce\Catalog\Application\Command\SetProductSupplier\SetProductSupplier;
use Commerce\Catalog\Domain\ValueObject\PackLevel;
use Commerce\Catalog\Domain\ValueObject\ProductPriority;
use Commerce\Catalog\Infrastructure\Persistence\Eloquent\Model\ProductRecord;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Exception\DomainException;

/**
 * Piezas de admin para el sourcing del producto (OLA I): códigos de barras de fábrica (GTIN/EAN, F4.1),
 * referencia de proveedor (F4.2) y prioridad operativa (hot | normal, F3). Análogo a {@see PhysicalSpecForm}:
 * toda mutación va por el bus CQRS (SetProductBarcodes / SetProductSupplier / SetProductPriority); nunca se
 * escribe el record. Texto visible en inglés; comentarios en español.
 */
final class SourcingForm
{
    /**
     * Campos editables de sourcing (códigos de barras + proveedor + prioridad). Se usan tanto en el alta
     * como en la acción modal del producto.
     *
     * @return list<Repeater|TextInput|Select>
     */
    public static function fields(): array
    {
        return [
            Repeater::make('barcodes')
                ->label(__('Factory barcodes (GTIN/EAN)'))
                ->helperText(__('Factory barcodes printed on the product. Leave the SKU empty to use the canonical SKU.'))
                ->schema([
                    TextInput::make('gtin')
                        ->label(__('GTIN / EAN'))
                        ->required()
                        ->regex('/^\d+$/')
                        ->helperText(__('8, 12, 13 or 14 digits.'))
                        ->maxLength(14),
                    Select::make('pack_level')
                        ->label(__('Pack level'))
                        ->required()
                        ->native(false)
                        ->default(PackLevel::Each->value)
                        ->options(self::packLevelOptions()),
                    TextInput::make('sku')
                        ->label(__('SKU'))
                        ->placeholder(__('Canonical SKU'))
                        ->maxLength(255),
                ])
                ->columns(3)
                ->addActionLabel(__('Add barcode'))
                ->reorderable(false)
                ->columnSpanFull(),
            TextInput::make('supplier_code')
                ->label(__('Supplier code'))
                ->maxLength(64),
            TextInput::make('supplier_name')
                ->label(__('Supplier name'))
                ->maxLength(255),
            Select::make('priority')
                ->label(__('Priority'))
                ->native(false)
                ->default(ProductPriority::Normal->value)
                ->options(self::priorityOptions()),
        ];
    }

    /**
     * Acción "Sourcing" sobre un producto (fila de la tabla o cabecera del hub): códigos de barras,
     * proveedor y prioridad.
     */
    public static function productAction(): Action
    {
        return Action::make('sourcing')
            ->label(__('Sourcing'))
            ->icon('heroicon-o-qr-code')
            ->color('gray')
            ->modalHeading(__('Sourcing'))
            ->modalDescription(__('Factory barcodes, supplier reference and operational priority.'))
            ->modalSubmitActionLabel(__('Save'))
            ->fillForm(static fn (Model $record): array => self::fillFrom($record))
            ->schema(self::fields())
            ->action(static function (Model $record, array $data): void {
                if (!$record instanceof ProductRecord) {
                    return;
                }

                self::dispatchSafely((string) $record->getKey(), $data);
            });
    }

    /**
     * Despacha los tres comandos de sourcing para un producto por su id. Usada por la acción modal y por el
     * alta (CreateProduct).
     *
     * @param array<string, mixed> $data
     */
    public static function dispatchSafely(string $productId, array $data): void
    {
        try {
            $bus = app(CommandBus::class);
            $bus->dispatch(new SetProductBarcodes(
                productId: $productId,
                barcodes: self::barcodesFrom($data),
            ));
            $bus->dispatch(new SetProductSupplier(
                productId: $productId,
                code: self::stringOrNull($data['supplier_code'] ?? null),
                name: self::stringOrNull($data['supplier_name'] ?? null),
            ));
            $bus->dispatch(new SetProductPriority(
                productId: $productId,
                priority: self::stringOrNull($data['priority'] ?? null) ?? ProductPriority::Normal->value,
            ));
        } catch (DomainException) {
            // El mensaje del dominio está en español: en el admin se muestra un texto propio en inglés.
            Notification::make()
                ->title(__('Invalid sourcing data'))
                ->body(__('Check that every barcode is a valid GTIN (8, 12, 13 or 14 digits with a correct check digit) and not duplicated.'))
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('Sourcing saved'))
            ->success()
            ->send();
    }

    /**
     * Cantidad de códigos de barras de un record (para la columna de la tabla).
     */
    public static function barcodeCount(Model $record): int
    {
        $barcodes = $record->getAttribute('barcodes');

        return is_array($barcodes) ? count($barcodes) : 0;
    }

    /**
     * Etiqueta legible de la prioridad (hot | normal).
     */
    public static function priorityLabel(?string $value): string
    {
        return (ProductPriority::tryFromLoose($value) ?? ProductPriority::default())->label();
    }

    /**
     * Color del badge según la prioridad: el producto caliente resalta.
     */
    public static function priorityColor(?string $value): string
    {
        return (ProductPriority::tryFromLoose($value) ?? ProductPriority::default()) === ProductPriority::Hot
            ? 'danger'
            : 'gray';
    }

    /**
     * @return array<string, string>
     */
    private static function packLevelOptions(): array
    {
        $options = [];
        foreach (PackLevel::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function priorityOptions(): array
    {
        $options = [];
        foreach (ProductPriority::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * Estado inicial del formulario modal a partir del record.
     *
     * @return array<string, mixed>
     */
    private static function fillFrom(Model $record): array
    {
        $barcodes = $record->getAttribute('barcodes');

        return [
            'barcodes' => is_array($barcodes) ? array_values($barcodes) : [],
            'supplier_code' => $record->getAttribute('supplier_code'),
            'supplier_name' => $record->getAttribute('supplier_name'),
            'priority' => self::stringOrNull($record->getAttribute('priority')) ?? ProductPriority::Normal->value,
        ];
    }

    /**
     * Normaliza la lista de códigos del formulario al shape del comando SetProductBarcodes.
     *
     * @param  array<string, mixed>                                        $data
     * @return list<array{gtin: string, pack_level: string, sku: ?string}>
     */
    private static function barcodesFrom(array $data): array
    {
        $rows = is_array($data['barcodes'] ?? null) ? $data['barcodes'] : [];
        $barcodes = [];
        foreach ($rows as $row) {
            if (!is_array($row) || self::stringOrNull($row['gtin'] ?? null) === null) {
                continue;
            }
            $barcodes[] = [
                'gtin' => (string) $row['gtin'],
                'pack_level' => self::stringOrNull($row['pack_level'] ?? null) ?? PackLevel::Each->value,
                'sku' => self::stringOrNull($row['sku'] ?? null),
            ];
        }

        return $barcodes;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
