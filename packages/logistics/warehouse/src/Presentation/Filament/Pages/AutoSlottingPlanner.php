<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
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
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\ApproveSlottingMoves;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\ApproveSlottingMovesHandler;
use Logistics\Warehouse\Application\Command\ApproveSlottingMoves\SlottingMoveApproval;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\AutoSlottingPlanView;
use Logistics\Warehouse\Application\Query\GetAutoSlottingPlan\GetAutoSlottingPlan;
use Logistics\Warehouse\Application\Query\GetSlottingSavings\GetSlottingSavings;
use Logistics\Warehouse\Application\Query\GetSlottingSavings\SlottingSavingsView;
use Logistics\Warehouse\Domain\ValueObject\SlottingMove;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Throwable;

/**
 * Página "Auto-slotting plan" (grupo «Move goods», AI-001): CIERRA EL LAZO del auto-slotting. Elegido un nodo,
 * muestra el plan sugerido por {@see GetAutoSlottingPlan} (el "antes → después" de cada movimiento con su
 * ganancia en metros al frente de picking/muelle y su confianza), deja SELECCIONAR los movimientos a aplicar y,
 * con "Apply selected", los APRUEBA EN LOTE con {@see ApproveSlottingMoves} (aprobación humana). Ese lote
 * ejecuta cada reslot como put-away real idempotente (clave estable: reaprobar no mueve stock dos veces) y mide
 * el ahorro. Muestra el ahorro medido del nodo ({@see GetSlottingSavings}). Hasta ahora el plan solo SUGERÍA;
 * esta página cierra el lazo (B2).
 *
 * La cantidad que se mueve de cada sugerencia es el saldo DISPONIBLE del SKU en el bin de origen (la fila
 * canónica sin seguimiento de lote), que resuelve el handler en vivo (fuente autoritativa); la vista solo muestra
 * un estimado para previsualizar. Tras aplicar, el plan se recalcula (los movimientos ya hechos dejan de sugerirse).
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
    use TuckedUnderHub;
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
     * APRUEBA EN LOTE los movimientos marcados (B2): recalcula el plan FRESCO (nunca confía en más que la clave
     * que llega del cliente), arma un {@see ApproveSlottingMoves} con las propuestas aún vigentes seleccionadas
     * y lo ejecuta con {@see ApproveSlottingMovesHandler} (aprobación humana, `source=manual`). El handler
     * ejecuta cada reslot como put-away real idempotente (clave estable: reaprobar no mueve stock dos veces) y
     * mide el ahorro. Notifica con aplicados/omitidos y metros ahorrados. Tolerante a fallos: uno que falla no
     * corta el lote.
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

        // Plan fresco indexado por clave: solo se aprueba lo que SIGUE sugiriéndose (evita aplicar algo obsoleto).
        $byKey = [];
        foreach ($this->planMoves() as $move) {
            $byKey[$move['key']] = $move;
        }

        // Propuestas seleccionadas que siguen vigentes → DTO de aprobación. La CANTIDAD la resuelve el handler
        // desde el saldo disponible vivo (autoritativo), no se confía a la vista.
        $approvals = [];
        foreach ($selected as $key) {
            $move = $byKey[$key] ?? null;
            if ($move === null) {
                continue;
            }

            $approvals[] = new SlottingMoveApproval(
                moveKey: $key,
                sku: $move['sku'],
                originLocationId: $move['from_location_id'],
                destinationLocationId: $move['to_location_id'],
                distanceBeforeM: $move['from_distance_m'],
                distanceAfterM: $move['to_distance_m'],
                gainM: $move['gain_m'],
                confidence: $move['confidence'],
            );
        }

        // Selección consumida; el plan se recalcula en el próximo render (los reslots hechos ya no aparecen).
        $this->selected = [];

        if ($approvals === []) {
            Notification::make()
                ->title(__('Nothing applied'))
                ->body(__('The selected moves are no longer suggested.'))
                ->warning()
                ->send();

            return;
        }

        $handler = app(ApproveSlottingMovesHandler::class);
        try {
            $handler->handle(new ApproveSlottingMoves(
                nodeId: (string) ($this->nodeId ?? ''),
                moves: $approvals,
                source: ApproveSlottingMoves::SOURCE_MANUAL,
            ));
        } catch (Throwable) {
            Notification::make()->title(__('Could not apply the selected moves.'))->danger()->send();

            return;
        }

        if ($handler->lastApplied() > 0) {
            Notification::make()
                ->title(__('Re-slotting applied'))
                ->body(__(':applied move(s) applied, :skipped skipped, :meters m saved.', [
                    'applied' => $handler->lastApplied(),
                    'skipped' => $handler->lastSkipped(),
                    'meters' => round($handler->lastMetersSaved(), 1),
                ]))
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
            'savings' => $this->measuredSavings(),
        ];
    }

    /**
     * Ahorro MEDIDO del nodo elegido (B2): metros al frente de picking de los reslots ya aplicados, más las
     * unidades y la cantidad de movimientos. Es la evidencia del lazo cerrado (aceptación B2: ganancia > 0).
     * Ceros si no hay nodo o si aún no se aplicó nada. Tolerante a fallos de lectura.
     *
     * @return array{moves_applied: int, units_moved: int, meters_saved: float}
     */
    private function measuredSavings(): array
    {
        $nodeId = $this->nodeId !== null ? trim($this->nodeId) : '';
        if ($nodeId === '') {
            return ['moves_applied' => 0, 'units_moved' => 0, 'meters_saved' => 0.0];
        }

        try {
            $view = app(QueryBus::class)->ask(new GetSlottingSavings($nodeId));
        } catch (Throwable) {
            return ['moves_applied' => 0, 'units_moved' => 0, 'meters_saved' => 0.0];
        }

        if (!$view instanceof SlottingSavingsView) {
            return ['moves_applied' => 0, 'units_moved' => 0, 'meters_saved' => 0.0];
        }

        return [
            'moves_applied' => $view->movesApplied,
            'units_moved' => $view->unitsMoved,
            'meters_saved' => $view->metersSaved,
        ];
    }

    /**
     * Lee el plan de auto-slotting del nodo y devuelve sus movimientos como VOs de dominio (vacío si no hay plan
     * o si falla la lectura). Se trabaja sobre los VOs y no sobre `toArray()` para derivar la clave estable y la
     * confianza del auto-apply SIN exponerlas en el contrato de API. Aislado de planMoves.
     *
     * @return list<SlottingMove>
     */
    private function fetchMoves(string $nodeId): array
    {
        try {
            $plan = app(QueryBus::class)->ask(new GetAutoSlottingPlan($nodeId, self::PLAN_LIMIT));
        } catch (Throwable) {
            return [];
        }

        return $plan instanceof AutoSlottingPlanView ? $plan->moves : [];
    }

    /**
     * Movimientos del plan de auto-slotting del nodo elegido, enriquecidos para la vista: etiqueta de producto
     * «Nombre (SKU)», codes legibles de origen/destino, distancias a la salida, ganancia en metros y la cantidad
     * a mover (saldo vigente del SKU en el bin de origen). Cada uno con una clave estable para la selección. Los
     * ids de ubicación y el SKU viajan en la fila SOLO para despachar el comando; la vista nunca los muestra.
     * Memoizado por request; vacío si no hay nodo. Tolerante a fallos de lectura.
     *
     * @return list<array{key: string, sku: string, product: string, rotation_class: string, from_location_id: string, from_code: string, from_path: string, from_distance_m: ?float, to_location_id: string, to_code: string, to_path: string, to_distance_m: ?float, gain_m: float, confidence: float, reason: string, quantity: int}>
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
            $fromId = $move->fromLocationId;
            $sku = $move->sku;
            $rows[] = [
                // Clave estable de la propuesta: la calcula el ReadModel (fuente única; idéntica a la que
                // deduplica el auto-apply en el registro de aplicaciones). Interna, no se muestra.
                'key' => AutoSlottingPlanView::moveKey($move),
                'sku' => $sku,
                'product' => $move->productLabel,
                'rotation_class' => $move->rotationClass,
                'from_location_id' => $fromId,
                'from_code' => $move->fromCode,
                'from_path' => $move->fromPathLabel,
                'from_distance_m' => $move->fromDistanceToExit === null ? null : round($move->fromDistanceToExit, 1),
                'to_location_id' => $move->toLocationId,
                'to_code' => $move->toCode,
                'to_path' => $move->toPathLabel,
                'to_distance_m' => $move->toDistanceToExit === null ? null : round($move->toDistanceToExit, 1),
                'gain_m' => $move->gainScore,
                'confidence' => $move->confidence(),
                'reason' => $move->reason,
                'quantity' => $quantities[$fromId.'|'.$sku] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Saldo vigente (fila sin seguimiento de lote) del SKU en cada bin de origen del plan, en una sola consulta.
     * Devuelve el mapa "<location_id>|<sku>" → cantidad. Tolerante a fallos: mapa vacío si la tabla no existe.
     *
     * @param  list<SlottingMove> $moves
     * @return array<string, int>
     */
    private function originQuantities(array $moves): array
    {
        $originIds = [];
        $skus = [];
        foreach ($moves as $move) {
            $originIds[$move->fromLocationId] = true;
            $skus[$move->sku] = true;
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
