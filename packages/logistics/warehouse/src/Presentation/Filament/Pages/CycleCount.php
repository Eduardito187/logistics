<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Application\ReadModel\CycleCountView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Cycle count" (grupo Network): registrar un conteo cíclico (lectura física) de un SKU en una
 * ubicación (F10.2). Una acción de cabecera abre el formulario (ubicación, SKU, cantidad contada) y despacha
 * RecordCycleCount al bus CQRS; el cuerpo muestra una tabla de los conteos recientes (ListCycleCounts) con el
 * producto «Nombre (SKU)», la ubicación (código) y las cantidades sistema/contada/delta.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Ubicación por código (select buscable
 * con datos reales), nunca UUID a la vista.
 */
final class CycleCount extends Page
{
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected string $view = 'logistics-warehouse::filament.pages.cycle-count';

    public static function getNavigationGroup(): string
    {
        return __('Network');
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
     * Acción de cabecera: formulario de conteo cíclico.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordCount')
                ->label(__('Record count'))
                ->icon('heroicon-o-clipboard-document-check')
                ->modalHeading(__('Record cycle count'))
                ->modalSubmitActionLabel(__('Record'))
                ->schema([
                    Select::make('location_id')
                        ->label(__('Location'))
                        ->options(fn (): array => self::locationOptions())
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('sku')
                        ->label(__('SKU'))
                        ->helperText(__('Product SKU being counted.'))
                        ->required(),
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
     * Despacha el conteo y notifica el resultado.
     *
     * @param array<string, mixed> $data
     */
    private function recordCount(array $data): void
    {
        $locationId = trim(self::asString($data['location_id'] ?? ''));
        $sku = trim(self::asString($data['sku'] ?? ''));
        $counted = (int) ($data['counted_quantity'] ?? 0);

        try {
            app(CommandBus::class)->dispatch(new RecordCycleCount(
                locationId: $locationId,
                sku: $sku,
                countedQuantity: $counted,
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
     * Opciones id→código de ubicaciones ACTIVAS. Lectura directa (mismo package); nunca muestra el UUID.
     *
     * @return array<string, string>
     */
    private static function locationOptions(): array
    {
        $options = [];
        try {
            foreach (DB::table('warehouse_locations')->where('active', true)->orderBy('code')->limit(500)->get(['id', 'code']) as $row) {
                $options[(string) $row->id] = (string) $row->code;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
