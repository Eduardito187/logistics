<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Snapshot;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\EloquentWarehouseQueryStore;

/**
 * Constructor de SNAPSHOTS diarios de saldo por `(node_id, location_id, sku)` (W-030).
 *
 * Materializa, para un día de corte D y un nodo, el saldo acumulado EXACTO (suma de `delta` con
 * `occurred_at` dentro de ese día o anteriores) de cada `(ubicación, SKU)` con saldo distinto de cero. El
 * lado de lectura reconstruye entonces la ocupación a un instante T como snapshot(D*) + deltas posteriores,
 * sin escanear el ledger entero (ver {@see EloquentWarehouseQueryStore}).
 *
 * IDEMPOTENTE: el ledger es append-only, así que el saldo acumulado hasta un día pasado NO cambia; reconstruir
 * el mismo día produce el mismo conjunto y el upsert por clave natural lo deja igual. MEMORIA ACOTADA: agrega
 * en SQL y streamea el resultado por nodo con `cursor()`, volcando el upsert en lotes (nunca carga el ledger
 * completo en memoria). Octane-safe: sin estado estático.
 */
final class WarehouseStockSnapshotBuilder
{
    private const string SNAPSHOTS_TABLE = 'warehouse_stock_snapshots';

    private const string LEDGER_TABLE = 'warehouse_stock_movements';

    /** Filas por lote de upsert (acota el bloqueo y la memoria del vuelco). */
    private const int UPSERT_CHUNK = 1000;

    /**
     * Construye el snapshot del día `$date` para TODOS los nodos con movimientos. Devuelve el total de filas
     * de saldo escritas. Procesa nodo por nodo para acotar la memoria.
     */
    public function snapshotAllNodes(Carbon $date): int
    {
        $written = 0;
        foreach ($this->nodesWithMovements($date) as $nodeId) {
            $written += $this->snapshotNode($nodeId, $date);
        }

        return $written;
    }

    /**
     * Construye (upsert) el snapshot del día `$date` para un nodo: saldo acumulado por `(ubicación, SKU)` con
     * `occurred_at` <= cierre de ese día. Devuelve la cantidad de filas de saldo escritas (saldo != 0).
     */
    public function snapshotNode(string $nodeId, Carbon $date): int
    {
        $snapshotDate = $date->toDateString();
        // Cierre del día (exclusivo): inicio del día siguiente. Incluye todo `occurred_at` del día o anteriores.
        $endExclusive = $date->copy()->startOfDay()->addDay();
        $now = Carbon::now();

        $saldos = DB::table(self::LEDGER_TABLE)
            ->where('node_id', $nodeId)
            ->where('occurred_at', '<', $endExclusive)
            ->groupBy('location_id', 'sku')
            ->havingRaw('SUM(delta) <> 0')
            ->select(['location_id', 'sku', DB::raw('SUM(delta) AS balance')])
            ->cursor();

        $written = 0;
        $batch = [];
        foreach ($saldos as $row) {
            $batch[] = [
                'id' => Uuid::generate()->value,
                'node_id' => $nodeId,
                'location_id' => (string) $row->location_id,
                'sku' => (string) $row->sku,
                'snapshot_date' => $snapshotDate,
                'balance' => (int) $row->balance,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= self::UPSERT_CHUNK) {
                $this->flush($batch);
                $written += count($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->flush($batch);
            $written += count($batch);
        }

        return $written;
    }

    /**
     * Nodos distintos con al menos un movimiento hasta el cierre del día `$date`. Lista deduplicada. Pública
     * para que el comando de backfill pueda previsualizar (dry-run) sin escribir.
     *
     * @return list<string>
     */
    public function nodesWithMovements(Carbon $date): array
    {
        $endExclusive = $date->copy()->startOfDay()->addDay();

        $rows = DB::table(self::LEDGER_TABLE)
            ->where('occurred_at', '<', $endExclusive)
            ->distinct()
            ->pluck('node_id');

        return array_values(array_map(static fn (mixed $id): string => (string) $id, $rows->all()));
    }

    /**
     * Vuelca un lote de saldos con upsert por la clave natural `(node_id, location_id, sku, snapshot_date)`:
     * inserta los nuevos y actualiza el saldo de los ya presentes (idempotente).
     *
     * @param list<array{id: string, node_id: string, location_id: string, sku: string, snapshot_date: string, balance: int, created_at: Carbon, updated_at: Carbon}> $batch
     */
    private function flush(array $batch): void
    {
        DB::table(self::SNAPSHOTS_TABLE)->upsert(
            $batch,
            ['node_id', 'location_id', 'sku', 'snapshot_date'],
            ['balance', 'updated_at'],
        );
    }
}
