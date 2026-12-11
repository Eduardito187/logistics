<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Logistics\Warehouse\Infrastructure\Snapshot\WarehouseStockSnapshotBuilder;

/**
 * Construye el SNAPSHOT diario de saldo por `(node_id, location_id, sku)` (W-030). Pensado para el scheduler
 * (una vez al día, de madrugada): materializa el corte del día indicado (por defecto AYER, ya cerrado) para
 * que el time-travel del gemelo 3D reconstruya la ocupación como snapshot + deltas, sin escanear todo el
 * ledger.
 *
 * Idempotente: el ledger es append-only, así que el corte de un día pasado no cambia; reconstruir el mismo día
 * deja las mismas filas (upsert por clave natural). Acota a un nodo con `--node`.
 */
final class BuildWarehouseStockSnapshotsCommand extends Command
{
    protected $signature = 'warehouse:snapshots:build
        {--date= : Día de corte (Y-m-d); por defecto ayer}
        {--node= : Limita a un nodo (UUID); por defecto todos}';

    protected $description = 'Materializa el snapshot diario de saldo del WMS para el time-travel del gemelo 3D';

    public function handle(WarehouseStockSnapshotBuilder $builder): int
    {
        $date = $this->resolveDate();
        $node = $this->option('node');
        $node = is_string($node) && trim($node) !== '' ? trim($node) : null;

        if ($node !== null) {
            $written = $builder->snapshotNode($node, $date);
        } else {
            $written = $builder->snapshotAllNodes($date);
        }

        $this->info("Snapshot del {$date->toDateString()} listo. Filas de saldo escritas: {$written}.");

        return self::SUCCESS;
    }

    /**
     * Día de corte: el de `--date` si es válido, si no AYER (el último día completo cerrado).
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
