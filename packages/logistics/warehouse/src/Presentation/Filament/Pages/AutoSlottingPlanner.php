<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMove;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\AutoSlottingPlanView;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlan;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Throwable;

/**
 * Página "Auto-slotting plan" (grupo «Move goods», AI-001): CIERRA EL LAZO del auto-slotting. Elegido un nodo,
 * muestra el plan sugerido por {@see GetAutoSlottingPlan} (el "antes → después" de cada movimiento con su
 * ganancia en metros al frente de picking/muelle), deja SELECCIONAR los movimientos a aplicar y, con "Apply
 * selected", despacha un {@see ApplySlottingMove} por cada uno vía el CommandBus. Hasta ahora el plan solo
 * SUGERÍA; esta página lo ejecuta.
 *
 * La cantidad que se mueve de cada sugerencia es el saldo vigente del SKU en el bin de origen (la fila canónica
 * sin seguimiento de lote), leído en vivo; así el reslot adelanta ese stock completo al bin más cercano. Tras
 * aplicar, el plan se recalcula (los movimientos ya hechos dejan de sugerirse).
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; aplicar un reslot (ajusta
 * inventario) lo hace solo quien puede ajustar inventario. Texto visible en inglés (regla 5); comentarios en
 * español (regla 6). Nodo por NOMBRE (select buscable con datos reales); producto SIEMPRE «Nombre (SKU)» y bins
 * por su código. Nunca UUID a la vista (los ids viajan solo como clave interna de selección).
 */
final class AutoSlottingPlanner extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;
    use WarehouseKeeperOnly;

    /** Tope de sugerencias que pide el plan (las de mayor ganancia primero). */
    private const int PLAN_LIMIT = 25;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-sparkles';

    protected string $view = 'logistics-warehouse::filament.pages.auto-slotting-planner';

    /** Nodo elegido para el plan; null = aún sin elegir. Se muestra por nombre, nunca el UUID. */
    public ?string $nodeId = null;

    /**
     * Claves (estables) de los movimientos marcados para aplicar en lote.
     *
     * @var list<string>
     */
    public array $selected = [];

    // Tucado: se alcanza desde el hub de sección WarehouseHub, no desde el menú global (lo cablea el coordinador).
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
        return __('Auto-slotting plan');
    }

    public function getTitle(): string
    {
        return __('Auto-slotting plan');
    }

    /** Nombre del nodo elegido para el encabezado, o texto neutro si todavía no hay nodo. */
    public function selectedNodeLabel(): string
    {
        return $this->nodeId !== null && $this->nodeId !== ''
            ? WarehouseNodeNames::label($this->nodeId)
            : __('No node selected');
    }

    /**
     * Acción de cabecera "Choose node": elige el nodo (buscable por nombre, datos reales) cuyo plan se arma.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('chooseNode')
                ->label(__('Choose node'))
                ->icon('heroicon-o-building-storefront')
                ->modalHeading(__('Pick a node'))
                ->modalSubmitActionLabel(__('Show plan'))
                ->fillForm(fn (): array => ['node_id' => $this->nodeId])
                ->schema([
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->options(fn (): array => WarehouseNodeNames::map())
                        ->searchable()
                        ->required()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $node = trim(self::asString($data['node_id'] ?? ''));
                    $this->nodeId = $node !== '' ? $node : null;
                    // El plan es de otro nodo: la selección previa ya no aplica.
                    $this->selected = [];
                }),
        ];
    }

    /**
     * Aplica en lote los movimientos marcados: recalcula el plan FRESCO (nunca confía en más que la clave que
     * llega del cliente) y despacha un {@see ApplySlottingMove} por cada sugerencia aún vigente que esté
     * seleccionada. Cuenta aplicados/omitidos y notifica. Tolerante a fallos: un movimiento que falla no corta
     * el lote.
     */
    public function applySelected(): void
    {
        // Doble puerta: además de ocultar el botón, se re-verifica el permiso al ejecutar (defensa en profundidad).
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $selected = array_values(array_unique(array_map(self::asString(...), $this->selected)));
        if ($selected === []) {
            Notification::make()->title(__('Select at least one move to apply.'))->warning()->send();

            return;
        }

        // Plan fresco indexado por clave: solo se aplica lo que SIGUE sugiriéndose (evita aplicar algo obsoleto).
        $byKey = [];
        foreach ($this->planMoves() as $move) {
            $byKey[$move['key']] = $move;
        }

        $applied = 0;
        $skipped = 0;
        foreach ($selected as $key) {
            $move = $byKey[$key] ?? null;
            if ($move === null || $move['quantity'] < 1) {
                $skipped++;

                continue;
            }

            try {
                app(CommandBus::class)->dispatch(new ApplySlottingMove(
                    nodeId: (string) ($this->nodeId ?? ''),
                    sku: $move['sku'],
                    originLocationId: $move['from_location_id'],
                    destinationLocationId: $move['to_location_id'],
                    quantity: $move['quantity'],
                ));
                $applied++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        // Selección consumida; el plan se recalcula en el próximo render (los reslots hechos ya no aparecen).
        $this->selected = [];

        if ($applied > 0) {
            Notification::make()
                ->title(__('Re-slotting applied'))
                ->body(__(':applied move(s) applied, :skipped skipped.', ['applied' => $applied, 'skipped' => $skipped]))
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('Nothing applied'))
            ->body(__('The selected moves are no longer suggested.'))
            ->warning()
            ->send();
    }

    /**
     * Datos de la vista: el nodo elegido (por nombre), si hay nodo, los movimientos del plan enriquecidos con la
     * cantidad a mover y si se puede aplicar (permiso de escritura).
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'hasNode' => $this->nodeId !== null && $this->nodeId !== '',
            'selectedNodeLabel' => $this->selectedNodeLabel(),
            'moves' => $this->planMoves(),
            'canApply' => self::canAdjustInventory(),
        ];
    }

    /**
     * Lee el plan de auto-slotting del nodo y devuelve sus movimientos crudos (vacío si no hay plan o si
     * falla la lectura). Aislado de planMoves para separar la obtención de la presentación enriquecida.
     *
     * @return list<array{sku: string, product: string, rotation_class: string, from: array{location_id: string, code: string, path: string, distance_m: ?float}, to: array{location_id: string, code: string, path: string, distance_m: ?float}, gain_m: float, reason: string}>
     */
    private function fetchMoves(string $nodeId): array
    {
        try {
            $plan = app(QueryBus::class)->ask(new GetAutoSlottingPlan($nodeId, self::PLAN_LIMIT));
        } catch (Throwable) {
            return [];
        }

        return $plan instanceof AutoSlottingPlanView ? $plan->toArray()['moves'] : [];
    }

    /**
     * Movimientos del plan de auto-slotting del nodo elegido, enriquecidos para la vista: etiqueta de producto
     * «Nombre (SKU)», codes legibles de origen/destino, distancias a la salida, ganancia en metros y la cantidad
     * a mover (saldo vigente del SKU en el bin de origen). Cada uno con una clave estable para la selección. Los
     * ids de ubicación y el SKU viajan en la fila SOLO para despachar el comando; la vista nunca los muestra.
     * Memoizado por request; vacío si no hay nodo. Tolerante a fallos de lectura.
     *
     * @return list<array{key: string, sku: string, product: string, rotation_class: string, from_location_id: string, from_code: string, from_path: string, from_distance_m: ?float, to_location_id: string, to_code: string, to_path: string, to_distance_m: ?float, gain_m: float, reason: string, quantity: int}>
     */
    #[Computed]
    public function planMoves(): array
    {
        $nodeId = $this->nodeId !== null ? trim($this->nodeId) : '';
        if ($nodeId === '') {
            return [];
        }

        $moves = $this->fetchMoves($nodeId);
        if ($moves === []) {
            return [];
        }

        // Cantidad a mover por sugerencia: saldo vigente del SKU en el bin de ORIGEN (fila canónica sin lote),
        // resuelto EN LOTE (una sola consulta sobre los bins de origen), nunca un SELECT por fila.
        $quantities = $this->originQuantities($moves);

        $rows = [];
        foreach ($moves as $move) {
            $fromId = $move['from']['location_id'];
            $sku = $move['sku'];
            $rows[] = [
                // Clave estable del movimiento (origen→destino del SKU): interna, no se muestra.
                'key' => hash('sha256', $sku.'|'.$fromId.'|'.$move['to']['location_id']),
                'sku' => $sku,
                'product' => $move['product'],
                'rotation_class' => $move['rotation_class'],
                'from_location_id' => $fromId,
                'from_code' => $move['from']['code'],
                'from_path' => $move['from']['path'],
                'from_distance_m' => $move['from']['distance_m'],
                'to_location_id' => $move['to']['location_id'],
                'to_code' => $move['to']['code'],
                'to_path' => $move['to']['path'],
                'to_distance_m' => $move['to']['distance_m'],
                'gain_m' => $move['gain_m'],
                'reason' => $move['reason'],
                'quantity' => $quantities[$fromId.'|'.$sku] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Saldo vigente (fila sin seguimiento de lote) del SKU en cada bin de origen del plan, en una sola consulta.
     * Devuelve el mapa "<location_id>|<sku>" → cantidad. Tolerante a fallos: mapa vacío si la tabla no existe.
     *
     * @param  list<array{sku: string, from: array{location_id: string}}> $moves
     * @return array<string, int>
     */
    private function originQuantities(array $moves): array
    {
        $originIds = [];
        $skus = [];
        foreach ($moves as $move) {
            $originIds[$move['from']['location_id']] = true;
            $skus[$move['sku']] = true;
        }

        $map = [];
        try {
            $rows = DB::table('warehouse_location_inventory')
                ->whereIn('location_id', array_keys($originIds))
                ->whereIn('sku', array_keys($skus))
                ->whereNull('lot')
                ->whereNull('serial')
                ->get(['location_id', 'sku', 'quantity']);
            foreach ($rows as $row) {
                $map[(string) $row->location_id.'|'.(string) $row->sku] = (int) $row->quantity;
            }
        } catch (Throwable) {
            return [];
        }

        return $map;
    }

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
