<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Console;

use Illuminate\Console\Command;
use Logistics\Warehouse\Application\Service\AutoSlottingAutoApplier;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseNodeLayoutRecord;

/**
 * Auto-apply del auto-slotting bajo umbral de confianza (B2). Pensado para el scheduler (p. ej. de madrugada),
 * pero OPT-IN: si el flag `WAREHOUSE_AUTO_SLOTTING_AUTOAPPLY` está apagado (estado por defecto), el comando no
 * mueve NADA y lo informa. Mueve stock real solo cuando el dueño lo enciende explícitamente.
 *
 * Con un `--node` acota a ese nodo; sin él recorre todos los nodos que tienen layout 3D (los únicos que pueden
 * producir un plan). Reusa el lote idempotente de la aprobación humana: reaplicar no mueve stock dos veces.
 */
final class AutoApplySlottingCommand extends Command
{
    protected $signature = 'warehouse:slotting:auto-apply
        {--node= : Limita a un nodo (UUID); por defecto todos los que tienen layout}';

    protected $description = 'Aplica reslots de auto-slotting bajo umbral de confianza (opt-in; por defecto apagado)';

    public function handle(AutoSlottingAutoApplier $applier): int
    {
        if (!$applier->enabled()) {
            $this->warn('Auto-apply de slotting APAGADO (WAREHOUSE_AUTO_SLOTTING_AUTOAPPLY=false). No se movió nada.');

            return self::SUCCESS;
        }

        $totalApplied = 0;
        $totalSkipped = 0;
        $totalMeters = 0.0;

        foreach ($this->nodes() as $nodeId) {
            $result = $applier->runForNode($nodeId);
            $totalApplied += $result->applied;
            $totalSkipped += $result->skipped;
            $totalMeters = round($totalMeters + $result->metersSaved, 2);
        }

        $this->info("Auto-apply listo. Aplicados: {$totalApplied}, omitidos: {$totalSkipped}, metros ahorrados: {$totalMeters}.");

        return self::SUCCESS;
    }

    /**
     * Nodos a procesar: el de `--node` si se dio, si no todos los que tienen layout 3D (pueden producir plan).
     *
     * @return list<string>
     */
    private function nodes(): array
    {
        $node = $this->option('node');
        if (is_string($node) && trim($node) !== '') {
            return [trim($node)];
        }

        $nodes = [];
        foreach (WarehouseNodeLayoutRecord::query()->pluck('node_id') as $value) {
            if (is_string($value) && trim($value) !== '') {
                $nodes[] = trim($value);
            }
        }

        return $nodes;
    }
}
