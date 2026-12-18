<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Console;

use Illuminate\Console\Command;
use Logistics\Inventory\Application\Query\GetAvailableToPromise\GetAvailableToPromise;
use Logistics\Inventory\Application\ReadModel\AvailableToPromiseView;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrder;
use Logistics\Replenishment\Domain\Contract\ReorderRuleRepository;
use Logistics\Replenishment\Domain\Contract\SupplyOrderRepository;
use Logistics\Replenishment\Domain\Event\ReorderRunCompleted;
use Logistics\Replenishment\Domain\Service\ReorderGate;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Auto-reposición por UMBRAL (B3, NO forecast): recorre las reglas de punto de reorden activas, lee el
 * disponible real (ATP = no reservado) de cada nodo en inventory vía QueryBus y, para los SKU que están a o
 * por debajo del punto de reorden, genera una orden de abastecimiento en BORRADOR (el humano aprueba). Al
 * terminar una corrida real emite UN evento resumen que notifications consume para avisar al supervisor.
 *
 * Simulación por defecto (dry-run): solo `--force` ejecuta de verdad. `--node=` acota a un nodo destino.
 * Idempotente: no genera un segundo borrador del mismo SKU al mismo destino el mismo día.
 */
final class AutoReorderCommand extends Command
{
    protected $signature = 'logistics:replenishment:auto-reorder
        {--force : Ejecuta de verdad (sin esto es dry-run/simulación)}
        {--node= : Solo las reglas de este nodo destino (uuid); vacío = todos}
        {--dry-run : Fuerza la simulación aunque se pase --force}';

    protected $description = 'Genera borradores de reposición para los nodos cuyo disponible cayó al punto de reorden (B3). Simulación por defecto; idempotente; el humano aprueba.';

    public function handle(
        QueryBus $queries,
        CommandBus $commands,
        ReorderRuleRepository $rules,
        SupplyOrderRepository $orders,
        RecordDomainEvents $events,
    ): int {
        $gate = new ReorderGate;

        $nodeOption = $this->option('node');
        $node = is_string($nodeOption) && trim($nodeOption) !== '' ? trim($nodeOption) : null;

        $apply = (bool) $this->option('force') && (bool) $this->option('dry-run') === false;
        $runDate = now()->toDateString();

        $defaultOrigin = config('replenishment.default_origin_node_id');
        $defaultOrigin = is_string($defaultOrigin) && trim($defaultOrigin) !== '' ? trim($defaultOrigin) : null;

        $active = $rules->activeRules($node);
        if ($active === []) {
            $this->info('No hay reglas de reorden activas: nada que evaluar.');

            return self::SUCCESS;
        }

        // Caché por destino de los SKU que ya tienen borrador hoy (idempotencia); una query por destino.
        /** @var array<string, array<string, bool>> $draftedToday */
        $draftedToday = [];

        $belowThreshold = 0;
        $suggested = 0;

        foreach ($active as $rule) {
            $atp = $queries->ask(new GetAvailableToPromise($rule->nodeId, $rule->sku));
            $available = $atp instanceof AvailableToPromiseView ? $atp->availableToPromise : 0;

            $decision = $gate->evaluate($rule, $available);
            if (!$decision->shouldReorder) {
                continue;
            }
            $belowThreshold++;

            $origin = $this->resolveOrigin($rule, $defaultOrigin);
            if ($origin === null) {
                continue;
            }

            if ($this->alreadyDraftedToday($draftedToday, $rule, $runDate, $orders)) {
                continue;
            }

            $this->renderSuggestion($rule, $available, $decision->suggestedQuantity, $apply);

            if ($apply) {
                $commands->dispatch(new CreateSupplyOrder(
                    originNodeId: $origin,
                    destinationNodeId: $rule->nodeId,
                    lines: [['sku' => $rule->sku, 'quantity' => $decision->suggestedQuantity]],
                ));
            }

            $draftedToday[$rule->nodeId][$rule->sku] = true;
            $suggested++;
        }

        $this->info(($apply ? 'Corrida' : 'Simulación').": {$suggested} borrador(es) de reposición, {$belowThreshold} SKU bajo umbral.");

        if ($apply) {
            // Una corrida REAL siempre emite un resumen (aunque no sugiera nada); la simulación no notifica.
            $events->record(
                [new ReorderRunCompleted(Uuid::generate()->value, $runDate, $node, $suggested, $belowThreshold)],
                'replenishment.reorder_run',
            );
        } else {
            $this->comment('Dry-run: no se creó nada ni se notificó. Pasá --force para ejecutar.');
        }

        return self::SUCCESS;
    }

    /**
     * Resuelve el nodo de origen de la reposición (origen de la regla → CD por defecto). Devuelve null,
     * avisando el motivo, si no hay origen o si coincide con el destino: la regla se cuenta como bajo umbral
     * pero no genera borrador.
     */
    private function resolveOrigin(ReorderRule $rule, ?string $defaultOrigin): ?string
    {
        $origin = $rule->originNodeId ?? $defaultOrigin;
        if ($origin === null) {
            $this->warn("  - {$rule->sku} @ {$rule->nodeId}: bajo umbral pero sin nodo de origen (regla ni default); se omite.");

            return null;
        }
        if ($origin === $rule->nodeId) {
            $this->warn("  - {$rule->sku} @ {$rule->nodeId}: el origen coincide con el destino; se omite.");

            return null;
        }

        return $origin;
    }

    /**
     * Idempotencia: true (y lo informa) si el SKU ya tiene un borrador abierto hacia su nodo destino hoy. La
     * lista de SKU ya borrados se cachea por destino (una sola consulta por destino y corrida).
     *
     * @param array<string, array<string, bool>> $draftedToday
     */
    private function alreadyDraftedToday(array &$draftedToday, ReorderRule $rule, string $runDate, SupplyOrderRepository $orders): bool
    {
        if (!isset($draftedToday[$rule->nodeId])) {
            $draftedToday[$rule->nodeId] = array_fill_keys(
                $orders->openDraftSkusForDestinationOn($rule->nodeId, $runDate),
                true,
            );
        }
        if (isset($draftedToday[$rule->nodeId][$rule->sku])) {
            $this->line("  - {$rule->sku} @ {$rule->nodeId}: ya tiene borrador hoy; se omite (idempotente).");

            return true;
        }

        return false;
    }

    /**
     * Imprime una línea de la sugerencia (crear o simular) de un SKU bajo umbral.
     */
    private function renderSuggestion(ReorderRule $rule, int $available, int $quantity, bool $apply): void
    {
        $verb = $apply ? 'Repone' : 'Repondría';
        $this->line("  - {$rule->sku} @ {$rule->nodeId}: disponible {$available} ≤ punto {$rule->reorderPoint}; {$verb} {$quantity} hasta {$rule->reorderUpTo}.");
    }
}
