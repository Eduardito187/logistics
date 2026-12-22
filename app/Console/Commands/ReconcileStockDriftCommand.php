<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Cockpit\StockReconciliationBoard;
use App\Support\Events\StockDriftDetected;
use DateTimeZone;
use Illuminate\Console\Command;
use Logistics\Network\Application\Query\ListNodes\ListNodesQuery;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\Clock\Clock;

/**
 * Barrido programado de reconciliación físico↔lógico de stock que avisa SOLO ante divergencia (drift).
 *
 * Cruza, por nodo, el conteo FÍSICO del WMS (por ubicación) con el on-hand LÓGICO del inventario (por
 * dueño) reutilizando EXACTAMENTE la lógica de lectura del tablero del cockpit ({@see StockReconciliationBoard},
 * ambos lados por el QueryBus; no reimplementa SQL). Cuenta cuántos SKUs divergen más allá del umbral
 * tolerado y, si hay alguno, emite UN evento de resumen por nodo al outbox para que notificaciones avise
 * al supervisor. NUNCA ajusta stock: solo detecta y avisa (la corrección es una decisión humana).
 *
 * Anti-ruido: si un nodo no tiene divergencias, no emite nada (no ensucia el outbox). Devuelve un código de
 * salida distinto de cero cuando encuentra drift (mismo patrón que outbox:health / warehouse:health), para
 * que el scheduler/monitoreo lo capte.
 */
final class ReconcileStockDriftCommand extends Command
{
    protected $signature = 'logistics:inventory:reconcile-stock-drift
        {--node= : Limita el barrido a un nodo (UUID); por defecto, todos los nodos de la red}
        {--threshold=0 : Tolerancia: solo cuenta como divergencia un SKU con |físico - lógico| MAYOR a este valor}
        {--json : Emite el resultado como una línea JSON en vez de una tabla}';

    protected $description = 'Reconcile physical vs logical stock per node and alert via the outbox only when drift is found';

    /** Tipo de agregado emisor de los eventos de drift hacia el outbox. */
    private const AGGREGATE_TYPE = 'inventory.stock_drift';

    public function handle(QueryBus $queries, StockReconciliationBoard $board, RecordDomainEvents $record, Clock $clock): int
    {
        $json = (bool) $this->option('json');
        $threshold = max(0, (int) $this->option('threshold'));
        $detectedAt = $clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');

        $nodeIds = $this->nodeIds($queries);

        $rows = [];
        $driftNodes = 0;
        foreach ($nodeIds as $nodeId) {
            $result = $board->reconcile($nodeId);
            if ($result['has_node'] !== true) {
                continue;
            }

            $checkedSkus = count($result['rows']);
            $discrepancies = $this->countDiscrepancies($result['rows'], $threshold);

            if ($discrepancies > 0) {
                $record->record(
                    [new StockDriftDetected($nodeId, $discrepancies, $checkedSkus, $detectedAt)],
                    self::AGGREGATE_TYPE,
                );
                $driftNodes++;
            }

            $rows[] = [
                'node_id' => $nodeId,
                'checked_skus' => $checkedSkus,
                'discrepancies' => $discrepancies,
                'emitted' => $discrepancies > 0,
            ];
        }

        return $this->report($rows, $driftNodes, $json);
    }

    /**
     * Ids de los nodos a barrer: el `--node` dado, o todos los nodos de la red (vía QueryBus, sin SQL).
     *
     * @return list<string>
     */
    private function nodeIds(QueryBus $queries): array
    {
        $node = $this->option('node');
        if (is_string($node) && trim($node) !== '') {
            return [trim($node)];
        }

        /** @var mixed $result */
        $result = $queries->ask(new ListNodesQuery);
        if (!is_iterable($result)) {
            return [];
        }

        $ids = [];
        foreach ($result as $item) {
            $id = is_object($item) && property_exists($item, 'id') ? $item->id : null;
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Cuenta los SKUs que divergen más allá del umbral: estado distinto de `match` y |delta| mayor al
     * umbral. Reutiliza las filas ya clasificadas por el tablero (no reclasifica).
     *
     * @param list<array{sku: string, logical: int, physical: int, delta: int, status: string, tone: string}> $rows
     */
    private function countDiscrepancies(array $rows, int $threshold): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if ($row['status'] !== 'match' && abs($row['delta']) > $threshold) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Imprime el resultado (tabla o JSON) y devuelve el código de salida: !=0 si hubo drift en algún nodo.
     *
     * @param list<array{node_id: string, checked_skus: int, discrepancies: int, emitted: bool}> $rows
     */
    private function report(array $rows, int $driftNodes, bool $json): int
    {
        if ($json) {
            $this->line((string) json_encode([
                'drift_nodes' => $driftNodes,
                'nodes' => $rows,
            ], JSON_THROW_ON_ERROR));

            return $driftNodes > 0 ? self::FAILURE : self::SUCCESS;
        }

        $tableRows = [];
        foreach ($rows as $row) {
            $tableRows[] = [
                $row['node_id'],
                (string) $row['checked_skus'],
                (string) $row['discrepancies'],
                $row['emitted'] ? 'yes' : 'no',
            ];
        }
        $this->table(['Node', 'Checked SKUs', 'Discrepancies', 'Alerted'], $tableRows);

        if ($driftNodes === 0) {
            $this->info('No stock drift detected.');

            return self::SUCCESS;
        }

        $this->error(sprintf('Stock drift detected in %d node(s); supervisor alerted via the outbox.', $driftNodes));

        return self::FAILURE;
    }
}
