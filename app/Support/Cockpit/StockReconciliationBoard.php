<?php

declare(strict_types=1);

namespace App\Support\Cockpit;

use Illuminate\Support\Facades\Cache;
use Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse\ListLogicalOnHandByWarehouse;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode\ListPhysicalOnHandByNode;
use Throwable;

/**
 * Compositor de LECTURA de la reconciliación físico↔lógico de stock (OLA II, F10.2). Cruza, por nodo, el
 * stock FÍSICO por ubicación del WMS (`warehouse`, sumado por SKU) con el stock LÓGICO con dueño/ATP del
 * inventario (`inventory`, sumado por SKU sobre todos los dueños). El mismo nodo es `node_id` en warehouse y
 * `warehouse_id` en inventory (misma UUID de nodo).
 *
 * Es SOLO lectura y tolerante: cada lado por el QueryBus en su try/catch; si un contexto no responde, su
 * columna degrada a vacío sin romper la página. No acopla tablas: consume las queries públicas de cada
 * contexto. Clasifica cada SKU en match / over (sobra físico) / short (falta físico) / missing_physical
 * (hay lógico pero nada ubicado) / missing_logical (hay físico ubicado pero sin lote lógico).
 */
final readonly class StockReconciliationBoard
{
    /**
     * TTL del caché de la reconciliación por nodo, en segundos. Corto a propósito: recomputar el nodo entero
     * (dos consultas de agregación por el QueryBus + el cruce por SKU) en CADA request —y la tabla lo pide
     * varias veces por página— es caro a escala; una ventana de ~45 s da respuesta inmediata sin quedar viejo.
     */
    private const int CACHE_TTL_SECONDS = 45;

    public function __construct(private QueryBus $queries) {}

    /**
     * Reconciliación de un nodo: filas por SKU (lógico, físico, delta, estado) y un resumen por estado.
     *
     * Se cachea la FORMA PRIMITIVA (array) por nodo con TTL corto: la página pagina/filtra en memoria sobre
     * estas filas y las vuelve a pedir en el mismo request, así que recomputar cada vez sería gasto puro.
     *
     * @return array{rows: list<array{sku: string, logical: int, physical: int, delta: int, status: string, tone: string}>, summary: array<string, int>, has_node: bool}
     */
    public function overview(?string $nodeId): array
    {
        if ($nodeId === null || $nodeId === '') {
            return ['rows' => [], 'summary' => $this->emptySummary(), 'has_node' => false];
        }

        /** @var array{rows: list<array{sku: string, logical: int, physical: int, delta: int, status: string, tone: string}>, summary: array<string, int>, has_node: bool} $cached */
        $cached = Cache::remember(
            'cockpit:stock-reconciliation:'.$nodeId,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->reconcile($nodeId),
        );

        return $cached;
    }

    /**
     * Resumen vacío con todas las claves en cero (estructura estable para la tira de resumen).
     *
     * @return array<string, int>
     */
    private function emptySummary(): array
    {
        return [
            'match' => 0,
            'over' => 0,
            'short' => 0,
            'missing_physical' => 0,
            'missing_logical' => 0,
            'total' => 0,
            'discrepancies' => 0,
        ];
    }

    /**
     * Cómputo real de la reconciliación de un nodo, SIN caché. Cruza físico↔lógico por SKU vía QueryBus.
     *
     * Es el método que reutiliza el barrido de drift programado (logistics:inventory:reconcile-stock-drift):
     * necesita datos frescos (no la foto cacheada de la página) para decidir si avisar. `overview()` lo
     * envuelve con el caché corto para el admin.
     *
     * @return array{rows: list<array{sku: string, logical: int, physical: int, delta: int, status: string, tone: string}>, summary: array<string, int>, has_node: bool}
     */
    public function reconcile(string $nodeId): array
    {
        $summary = $this->emptySummary();

        $logical = $this->logical($nodeId);
        $physical = $this->physical($nodeId);

        $skus = array_values(array_unique([...array_keys($logical), ...array_keys($physical)]));
        sort($skus);

        $rows = [];
        foreach ($skus as $sku) {
            $log = $logical[$sku] ?? null;   // ?int on-hand lógico
            $phy = $physical[$sku] ?? null;  // ?int cantidad física
            $logN = $log ?? 0;
            $phyN = $phy ?? 0;
            $delta = $phyN - $logN;          // físico − lógico

            $status = match (true) {
                $phy === null => 'missing_physical',
                $log === null => 'missing_logical',
                $delta === 0 => 'match',
                $delta > 0 => 'over',
                default => 'short',
            };

            $summary[$status]++;
            $summary['total']++;
            if ($status !== 'match') {
                $summary['discrepancies']++;
            }

            $rows[] = [
                'sku' => $sku,
                'logical' => $logN,
                'physical' => $phyN,
                'delta' => $delta,
                'status' => $status,
                'tone' => $this->tone($status),
            ];
        }

        return ['rows' => $rows, 'summary' => $summary, 'has_node' => true];
    }

    /** Tamaño de página del recorrido keyset del on-hand lógico (evita el truncado fijo a 1000 SKUs). */
    private const int LOGICAL_PAGE_SIZE = 1000;

    /** Tope de páginas del recorrido keyset (guarda contra bucle infinito ante datos inesperados). */
    private const int LOGICAL_MAX_PAGES = 1000;

    /**
     * On-hand LÓGICO por SKU del inventario para el almacén (suma de dueños), vía QueryBus. Tolerante.
     *
     * Recorre TODAS las páginas con cursor keyset (`afterSku` = último SKU de la página previa, orden asc
     * garantizado por el ReadStore) hasta que una página devuelve menos filas que el tamaño de página; así
     * un almacén con más de 1000 SKUs se reconcilia completo y no queda truncado en silencio.
     *
     * @return array<string, int> sku => on_hand
     */
    private function logical(string $nodeId): array
    {
        try {
            $indexed = [];
            $afterSku = null;

            for ($page = 0; $page < self::LOGICAL_MAX_PAGES; $page++) {
                $result = $this->queries->ask(
                    new ListLogicalOnHandByWarehouse($nodeId, self::LOGICAL_PAGE_SIZE, $afterSku),
                );

                $chunk = $this->index($result, 'on_hand');
                if ($chunk === []) {
                    break;
                }

                foreach ($chunk as $sku => $qty) {
                    $indexed[$sku] = $qty;
                }

                // El cursor es el último SKU en orden asc; la próxima página empieza estrictamente después.
                // Cast a string: una clave de SKU numérico la castea PHP a int y el cursor exige ?string.
                $afterSku = (string) array_key_last($chunk);

                if (count($chunk) < self::LOGICAL_PAGE_SIZE) {
                    break;
                }
            }

            return $indexed;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Cantidad FÍSICA por SKU del WMS para el nodo (suma de ubicaciones), vía QueryBus. Tolerante.
     *
     * @return array<string, int> sku => physical_qty
     */
    private function physical(string $nodeId): array
    {
        try {
            $result = $this->queries->ask(new ListPhysicalOnHandByNode($nodeId));

            return $this->index($result, 'physical_qty');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Indexa la lista de ReadModels (objetos con `toArray()` o arrays) por SKU, tomando la columna de
     * cantidad indicada. Ignora filas sin SKU.
     *
     * @param  mixed              $result   lo que devolvió el QueryBus (se espera una lista)
     * @param  string             $quantity clave de la cantidad a extraer (on_hand | physical_qty)
     * @return array<string, int>
     */
    private function index(mixed $result, string $quantity): array
    {
        if (!is_iterable($result)) {
            return [];
        }

        $indexed = [];
        foreach ($result as $item) {
            $row = $this->toRow($item);
            $sku = $row['sku'] ?? null;
            if (!is_string($sku) || $sku === '') {
                continue;
            }
            $indexed[$sku] = (int) ($row[$quantity] ?? 0);
        }

        return $indexed;
    }

    /**
     * Normaliza un ReadModel a array primitivo (soporta objeto con `toArray()` o un array ya plano).
     *
     * @return array<string, mixed>
     */
    private function toRow(mixed $item): array
    {
        if (is_object($item) && method_exists($item, 'toArray')) {
            $out = $item->toArray();

            return is_array($out) ? $out : [];
        }

        return is_array($item) ? $item : [];
    }

    /** Color semántico de cada estado de reconciliación. */
    private function tone(string $status): string
    {
        return match ($status) {
            'match' => 'positive',
            'over' => 'warning',
            'short' => 'danger',
            'missing_physical' => 'danger',
            'missing_logical' => 'warning',
            default => '',
        };
    }
}
