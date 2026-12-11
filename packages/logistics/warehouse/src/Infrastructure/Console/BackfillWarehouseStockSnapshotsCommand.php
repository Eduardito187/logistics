<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Logistics\Warehouse\Infrastructure\Snapshot\WarehouseStockSnapshotBuilder;

/**
 * BACKFILL idempotente del snapshot de saldo del WMS (W-030): siembra el corte BASE a un día dado (por defecto
 * ayer) para todos los nodos con historial, de modo que el time-travel a partir de ese día ya se acelere sin
 * esperar a que el scheduler acumule cortes diarios. El cálculo del corte es cumulativo (toma el ledger completo
 * hasta el cierre del día), así que una sola corrida deja un baseline completo por nodo.
 *
 * Idempotente: el corte de un día pasado es estable (ledger append-only); correrlo de nuevo no cambia nada
 * (upsert por clave natural). Simulación por defecto; `--force` aplica. Acota a un nodo con `--node`.
 */
final class BackfillWarehouseStockSnapshotsCommand extends Command
{
    protected $signature = 'warehouse:snapshots:backfill
        {--date= : Día de corte del baseline (Y-m-d); por defecto ayer}
        {--node= : Limita a un nodo (UUID); por defecto todos}
        {--force : Aplica los cambios (sin esto es simulación)}';

    protected $description = 'Siembra el snapshot base de saldo del WMS para acelerar el time-travel del gemelo 3D';

    public function handle(WarehouseStockSnapshotBuilder $builder): int
    {
        $date = $this->resolveDate();
        $force = $this->option('force') === true;
        $node = $this->option('node');
        $node = is_string($node) && trim($node) !== '' ? trim($node) : null;

        $nodes = $node !== null ? [$node] : $builder->nodesWithMovements($date);
        if ($nodes === []) {
            $this->warn('No hay nodos con movimientos hasta esa fecha: nada que sembrar.');

            return self::SUCCESS;
        }

        $total = count($nodes);

        if (!$force) {
            $this->info("Simulación. Nodos a los que se sembraría el baseline del {$date->toDateString()}: {$total}. Usá --force para aplicar.");

            return self::SUCCESS;
        }

        $written = 0;
        foreach ($nodes as $nodeId) {
            $written += $builder->snapshotNode($nodeId, $date);
        }

        $this->info("Listo. Baseline del {$date->toDateString()} sembrado para {$total} nodo(s). Filas de saldo escritas: {$written}.");

        return self::SUCCESS;
    }

    /**
     * Día de corte del baseline: el de `--date` si es válido, si no AYER.
     */
    private function resolveDate(): Carbon
    {
        $raw = $this->option('date');
        if (is_string($raw) && trim($raw) !== '') {
            return Carbon::parse(trim($raw))->startOfDay();
        }

        return Carbon::yesterday()->startOfDay();
    }
}
