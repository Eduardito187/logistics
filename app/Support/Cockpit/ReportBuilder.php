<?php

declare(strict_types=1);

namespace App\Support\Cockpit;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Compositor de LECTURA de los reportes de operaciones (Fase 5 — reportes y exportación; extendido en OLA V /
 * F9 con reportes PARAMETRIZABLES). Arma los DATASETS exportables a CSV y el RESUMEN diario del digest por
 * correo.
 *
 * Dos caminos, una sola fuente de verdad:
 *   - El RESUMEN del digest ({@see dailySummary}) reutiliza las derivaciones del cockpit ({@see CockpitTrends},
 *     {@see AnalyticsBoard}) sobre la ventana fija de 14 días (sin cambios).
 *   - Los DATASETS exportables ({@see csv}) aceptan FILTROS (rango de fechas, nodo destino, estado, nivel de
 *     servicio) y derivan con SQL de SOLO lectura y tolerante; sin filtros caen a la ventana por defecto de
 *     {@see DEFAULT_WINDOW_DAYS} días. Cada corte en su try/catch: si una tabla falta, degrada a vacío.
 *
 * NUNCA expone UUIDs (los nodos se resuelven a nombre; el envío se identifica por su referencia legible).
 */
final class ReportBuilder
{
    /** Ventana (días) por defecto cuando el reporte no trae rango de fechas. */
    private const int DEFAULT_WINDOW_DAYS = 14;

    /** Tope de filas del detalle de envíos (defensa a escala; el detalle es para revisar, no para volcar todo). */
    private const int DETAIL_ROW_CAP = 5000;

    /** Etiquetas legibles de los estados del ciclo de vida de un envío. */
    private const array STATUS_LABELS = [
        'RECEIVED' => 'Recibidos',
        'PLANNED' => 'Planificados',
        'IN_EXECUTION' => 'En ejecución',
        'DELIVERED' => 'Entregados',
        'FAILED' => 'Fallidos',
        'CANCELLED' => 'Cancelados',
    ];

    public function __construct(
        private readonly CockpitTrends $trends,
        private readonly AnalyticsBoard $analytics,
    ) {}

    /**
     * Datasets CSV disponibles, con su etiqueta legible (para los botones de la página).
     *
     * @return array<string, string>
     */
    public function datasets(): array
    {
        return [
            'deliveries' => 'Entregas por día',
            'received' => 'Recibidos por día',
            'status' => 'Distribución por estado',
            'effectiveness' => 'Efectividad de entrega',
            'destinations' => 'Concentración por nodo destino',
            'shipments' => 'Detalle de envíos',
        ];
    }

    /**
     * Estados que puede tomar el filtro de estado (clave → etiqueta), para el formulario de la página.
     *
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        return self::STATUS_LABELS;
    }

    /**
     * Estructura de un CSV: nombre de archivo, cabeceras (español) y filas, honrando los filtros. Dataset
     * desconocido → vacío.
     *
     * @param  array<string, mixed>                                                         $filters
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    public function csv(string $dataset, array $filters = []): array
    {
        $f = $this->normalize($filters);
        $stamp = Carbon::now()->format('Ymd');

        return match ($dataset) {
            'deliveries' => [
                'filename' => "entregas-por-dia-{$stamp}.csv",
                'headers' => ['Fecha', 'Entregas'],
                'rows' => $this->deliveriesPerDay($f),
            ],
            'received' => [
                'filename' => "recibidos-por-dia-{$stamp}.csv",
                'headers' => ['Fecha', 'Envíos recibidos'],
                'rows' => $this->receivedPerDay($f),
            ],
            'status' => [
                'filename' => "distribucion-por-estado-{$stamp}.csv",
                'headers' => ['Estado', 'Envíos'],
                'rows' => $this->statusDistribution($f),
            ],
            'effectiveness' => [
                'filename' => "efectividad-entrega-{$stamp}.csv",
                'headers' => ['Métrica', 'Valor'],
                'rows' => $this->effectivenessRows($f),
            ],
            'destinations' => [
                'filename' => "concentracion-por-nodo-{$stamp}.csv",
                'headers' => ['Nodo destino', 'Envíos'],
                'rows' => $this->destinations($f),
            ],
            'shipments' => [
                'filename' => "detalle-envios-{$stamp}.csv",
                'headers' => ['Pedido', 'Estado', 'Nodo destino', 'Nivel de servicio', 'Fecha de ingreso'],
                'rows' => $this->shipmentsDetail($f),
            ],
            default => ['filename' => 'reporte.csv', 'headers' => [], 'rows' => []],
        };
    }

    /**
     * Resumen diario para el digest por correo: totales de la ventana, efectividad y excepciones. Reutiliza
     * las derivaciones del cockpit sobre la ventana fija de 14 días (no cambia con los filtros del CSV).
     *
     * @return array{window_days: int, received: int, delivered: int, effectiveness_pct: int|null, failed: int, status: list<array{label: string, count: int, tone: string}>, top_destination: ?array{label: string, count: int}}
     */
    public function dailySummary(): array
    {
        $totals = $this->trends->totals();
        $eff = $this->analytics->effectiveness();
        $top = $this->analytics->topDestinations();

        return [
            'window_days' => self::DEFAULT_WINDOW_DAYS,
            'received' => $totals['received'],
            'delivered' => $totals['delivered'],
            'effectiveness_pct' => $eff['pct'],
            'failed' => $eff['failed'],
            'status' => $this->trends->statusDistribution(),
            'top_destination' => $top[0] ?? null,
        ];
    }

    /**
     * Normaliza y valida los filtros entrantes a una forma estable. Fechas 'Y-m-d' (rango por defecto: últimos
     * DEFAULT_WINDOW_DAYS días, from ≤ to); los demás filtros a string o null.
     *
     * @param  array<string, mixed>                                                                       $filters
     * @return array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string}
     */
    private function normalize(array $filters): array
    {
        $to = $this->parseDate($filters['to'] ?? null) ?? Carbon::today();
        $from = $this->parseDate($filters['from'] ?? null) ?? $to->copy()->subDays(self::DEFAULT_WINDOW_DAYS - 1);

        // Si el rango viene invertido, se ordena (tolerancia al input de la UI).
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'node_id' => $this->cleanString($filters['node_id'] ?? null),
            'status' => $this->cleanString($filters['status'] ?? null),
            'service_level' => $this->cleanString($filters['service_level'] ?? null),
        ];
    }

    private function parseDate(mixed $raw): ?Carbon
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($raw))->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function cleanString(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $raw = trim($raw);

        return $raw === '' ? null : $raw;
    }

    /**
     * Query base sobre `shipments` con los filtros comunes aplicados (nodo destino, estado, nivel de servicio)
     * y el rango por `created_at`. No ejecuta: el llamador decide la agregación.
     *
     * @param array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     */
    private function shipmentsQuery(array $f): Builder
    {
        $q = DB::table('shipments')
            ->where('created_at', '>=', $f['from'].' 00:00:00')
            ->where('created_at', '<=', $f['to'].' 23:59:59');

        if ($f['node_id'] !== null) {
            $q->where('destination_node_id', $f['node_id']);
        }
        if ($f['status'] !== null) {
            $q->where('status', $f['status']);
        }
        if ($f['service_level'] !== null) {
            $q->where('service_level', $f['service_level']);
        }

        return $q;
    }

    /**
     * Entregas confirmadas (POD) por día dentro del rango, con los filtros de nodo/nivel de servicio del envío.
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function deliveriesPerDay(array $f): array
    {
        return $this->safe(fn (): array => $this->datedSeries(
            $f,
            DB::table('execution_deliveries as d')
                ->join('shipments as s', 's.id', '=', 'd.shipment_id')
                ->where('d.status', 'DELIVERED')
                ->whereNotNull('d.pod_captured_at')
                ->where('d.pod_captured_at', '>=', $f['from'].' 00:00:00')
                ->where('d.pod_captured_at', '<=', $f['to'].' 23:59:59')
                ->when($f['node_id'] !== null, fn (Builder $q) => $q->where('s.destination_node_id', $f['node_id']))
                ->when($f['service_level'] !== null, fn (Builder $q) => $q->where('s.service_level', $f['service_level']))
                ->selectRaw('date(d.pod_captured_at) as day, count(*) as c')
                ->groupByRaw('date(d.pod_captured_at)')
                ->pluck('c', 'day')
                ->map(static fn ($c): int => (int) $c)
                ->all(),
        ));
    }

    /**
     * Envíos recibidos por día dentro del rango, con los filtros comunes.
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function receivedPerDay(array $f): array
    {
        return $this->safe(fn (): array => $this->datedSeries(
            $f,
            $this->shipmentsQuery($f)
                ->selectRaw('date(created_at) as d, count(*) as c')
                ->groupByRaw('date(created_at)')
                ->pluck('c', 'd')
                ->map(static fn ($c): int => (int) $c)
                ->all(),
        ));
    }

    /**
     * Distribución de envíos por estado dentro del rango/filtros (el filtro de estado, si viene, acota a uno).
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function statusDistribution(array $f): array
    {
        return $this->safe(function () use ($f): array {
            /** @var array<string, int> $counts */
            $counts = $this->shipmentsQuery($f)
                ->selectRaw('status, count(*) as c')
                ->groupBy('status')
                ->pluck('c', 'status')
                ->map(static fn ($c): int => (int) $c)
                ->all();

            $rows = [];
            foreach ($counts as $status => $count) {
                $rows[] = [self::STATUS_LABELS[$status] ?? (string) $status, $count];
            }

            return $rows;
        });
    }

    /**
     * Filas de efectividad de entrega sobre las entregas cerradas del rango (con filtro de nodo/nivel).
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function effectivenessRows(array $f): array
    {
        return $this->safe(function () use ($f): array {
            /** @var array<string, int> $byStatus */
            $byStatus = DB::table('execution_deliveries as d')
                ->join('shipments as s', 's.id', '=', 'd.shipment_id')
                ->where('d.updated_at', '>=', $f['from'].' 00:00:00')
                ->where('d.updated_at', '<=', $f['to'].' 23:59:59')
                ->when($f['node_id'] !== null, fn (Builder $q) => $q->where('s.destination_node_id', $f['node_id']))
                ->when($f['service_level'] !== null, fn (Builder $q) => $q->where('s.service_level', $f['service_level']))
                ->selectRaw('d.status, count(*) as c')
                ->groupBy('d.status')
                ->pluck('c', 'status')
                ->map(static fn ($c): int => (int) $c)
                ->all();

            $delivered = $byStatus['DELIVERED'] ?? 0;
            $failed = $byStatus['FAILED'] ?? 0;
            $closed = $delivered + $failed;
            $pct = $closed > 0 ? (int) round($delivered / $closed * 100) : 0;

            return [
                ['Entregadas', $delivered],
                ['Fallidas', $failed],
                ['Cerradas', $closed],
                ['Efectividad (%)', $pct],
            ];
        });
    }

    /**
     * Concentración de la demanda por nodo destino (nombre legible + conteo) dentro del rango/filtros.
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function destinations(array $f): array
    {
        return $this->safe(function () use ($f): array {
            $rows = $this->shipmentsQuery($f)
                ->whereNotNull('destination_node_id')
                ->selectRaw('destination_node_id, count(*) as c')
                ->groupBy('destination_node_id')
                ->orderByDesc('c')
                ->get();

            $ids = array_values($rows->pluck('destination_node_id')->map(static fn ($v): string => (string) $v)->all());
            $names = $this->nodeNames($ids);

            $out = [];
            foreach ($rows as $row) {
                $id = (string) $row->destination_node_id;
                $out[] = [$names[$id] ?? 'Nodo', (int) $row->c];
            }

            return $out;
        });
    }

    /**
     * Detalle de envíos del rango/filtros (una fila por envío), identificado por su referencia legible y su
     * nodo destino por nombre. Capado a DETAIL_ROW_CAP. NUNCA incluye el UUID del envío.
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @return list<list<string|int>>
     */
    private function shipmentsDetail(array $f): array
    {
        return $this->safe(function () use ($f): array {
            $rows = $this->shipmentsQuery($f)
                ->orderByDesc('created_at')
                ->limit(self::DETAIL_ROW_CAP)
                ->get(['order_reference', 'external_id', 'status', 'destination_node_id', 'service_level', 'created_at']);

            $ids = array_values(array_filter(array_map(
                static fn ($r): ?string => $r->destination_node_id !== null ? (string) $r->destination_node_id : null,
                $rows->all(),
            )));
            $names = $this->nodeNames($ids);

            $out = [];
            foreach ($rows as $row) {
                $reference = $this->cleanString($row->order_reference) ?? $this->cleanString($row->external_id) ?? 'Pedido';
                $nodeId = $row->destination_node_id !== null ? (string) $row->destination_node_id : null;
                $out[] = [
                    $reference,
                    self::STATUS_LABELS[(string) $row->status] ?? (string) $row->status,
                    $nodeId !== null ? ($names[$nodeId] ?? 'Nodo') : '—',
                    $this->cleanString($row->service_level) ?? '—',
                    Carbon::parse((string) $row->created_at)->toDateString(),
                ];
            }

            return $out;
        });
    }

    /**
     * Rellena una serie diaria continua [fecha => conteo] entre from y to con 0 en los días sin dato.
     *
     * @param  array{from: string, to: string, node_id: ?string, status: ?string, service_level: ?string} $f
     * @param  array<string, int>                                                                         $byDay
     * @return list<list<string|int>>
     */
    private function datedSeries(array $f, array $byDay): array
    {
        $rows = [];
        $cursor = Carbon::parse($f['from']);
        $end = Carbon::parse($f['to']);
        // Defensa: no generar series absurdamente largas por un rango mal formado.
        $guard = 0;
        while ($cursor->lessThanOrEqualTo($end) && $guard < 3660) {
            $date = $cursor->toDateString();
            $rows[] = [$date, $byDay[$date] ?? 0];
            $cursor->addDay();
            $guard++;
        }

        return $rows;
    }

    /**
     * Nombres legibles de nodos por id, en lote (para no exponer UUIDs).
     *
     * @param  list<string>          $ids
     * @return array<string, string>
     */
    private function nodeNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        try {
            /** @var array<string, string> $names */
            $names = DB::table('network_nodes')->whereIn('id', $ids)->pluck('name', 'id')->all();

            return $names;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Ejecuta un resolver de filas tolerando el fallo (tabla ausente, motor sin `date()`): devuelve [].
     *
     * @param  \Closure(): list<list<string|int>> $resolver
     * @return list<list<string|int>>
     */
    private function safe(\Closure $resolver): array
    {
        try {
            return $resolver();
        } catch (Throwable) {
            return [];
        }
    }
}
