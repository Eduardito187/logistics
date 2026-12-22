<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Support\Cockpit\AnalyticsBoard;
use App\Support\Cockpit\CockpitPulse;
use App\Support\Cockpit\CockpitTrends;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Analítica de operaciones (Fase 4 — "datos que se ven"): una sola pantalla con los cortes agregados que
 * importan para dirigir la operación — pulso de KPIs con su delta, tendencias diarias de recibidos y
 * entregados, carga por estado, efectividad de entrega y concentración de demanda por nodo destino.
 *
 * Es una página de COCKPIT (capa `.distrack-cockpit`): compone solo lectura desde los servicios del
 * cockpit (tolerantes y cacheados) y no toca dominio ni infraestructura. Alcance de oficina
 * (administrador/supervisor) vía {@see OfficeOnly}. Español directo (excepción cockpit del proyecto);
 * nunca muestra UUIDs (los nodos salen por su nombre).
 */
final class Analytics extends Page
{
    // Alcance operativo global: administrador y supervisor (igual que el resto del backoffice).
    use OfficeOnly;
    use TuckedUnderHub;

    // Icono de analítica (heroicons v2).
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    // Cerca de la Torre de Control dentro del grupo Operaciones.
    protected static ?int $navigationSort = -1;

    // Vista propia del cockpit.
    protected string $view = 'filament.pages.analytics';

    // Fuera del menú: su hogar es el hub «Numbers» (NumbersHub), que lo ofrece como tarjeta. No es un
    // ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        // Clave existente en es.json; agrupa junto al resto de Operaciones.
        return __('Numbers');
    }

    public static function getNavigationLabel(): string
    {
        return 'Analítica';
    }

    public function getTitle(): string
    {
        return 'Analítica de operaciones';
    }

    // El encabezado del cockpit hace de título; se suprime el header por defecto de la página.
    public function getHeading(): string
    {
        return '';
    }

    /**
     * Mosaicos del pulso operativo (con delta contra el snapshot anterior).
     *
     * @return list<array{key: string, label: string, value: int, delta: string|null, trend: string, tone: string, delta_tone: string, hint: string|null}>
     */
    #[Computed]
    public function pulse(): array
    {
        return app(CockpitPulse::class)->metrics();
    }

    /**
     * Tendencias diarias y carga por estado para los gráficos.
     *
     * @return array{received: array{labels: list<string>, values: list<int>}, delivered: array{labels: list<string>, values: list<int>}, status: list<array{label: string, count: int, tone: string}>, totals: array{received: int, delivered: int}}
     */
    #[Computed]
    public function trends(): array
    {
        $trends = app(CockpitTrends::class);

        return [
            'received' => $trends->receivedPerDay(),
            'delivered' => $trends->deliveredPerDay(),
            'status' => $trends->statusDistribution(),
            'totals' => $trends->totals(),
        ];
    }

    /**
     * Efectividad de entrega sobre entregas cerradas.
     *
     * @return array{delivered: int, failed: int, closed: int, pct: int|null}
     */
    #[Computed]
    public function effectiveness(): array
    {
        return app(AnalyticsBoard::class)->effectiveness();
    }

    /**
     * Nodos destino con más envíos (nombre legible + conteo).
     *
     * @return list<array{label: string, count: int}>
     */
    #[Computed]
    public function topDestinations(): array
    {
        return app(AnalyticsBoard::class)->topDestinations();
    }

    /**
     * Specs normalizados de `dismac-charts` para la Analítica (VZ-002/003). Traduce los datos primitivos de
     * los servicios de cockpit al spec de la librería, sin tocar las fuentes. Clave = id del contenedor en el
     * Blade. Método público (no computed) para poder llamarlo también desde JS en el streaming (VZ-005).
     *
     * Gráficos: combinado recibidos/entregados (línea+barra), barras de carga por estado, gauge de
     * efectividad, barras de concentración por nodo y heatmap hora×día de entregas (VZ-003).
     *
     * @return array<string, array<string, mixed>>
     */
    public function chartSpecs(): array
    {
        $tr = $this->trends();
        $eff = $this->effectiveness();
        $dests = $this->topDestinations();
        $heatmap = $this->deliveriesHeatmap();

        $specs = [
            'an-trends' => [
                'type' => 'combo',
                'title' => 'Recibidos y entregados',
                'subtitle' => 'Últimos 14 días',
                'ariaLabel' => 'Envíos recibidos y entregas confirmadas por día en los últimos 14 días',
                'categories' => $tr['received']['labels'],
                'series' => [
                    ['name' => 'Recibidos', 'kind' => 'area', 'data' => $tr['received']['values']],
                    ['name' => 'Entregados', 'kind' => 'bar', 'data' => $tr['delivered']['values']],
                ],
            ],
            'an-status' => [
                'type' => 'bar',
                'title' => 'Envíos en la red',
                'subtitle' => 'Carga actual por estado',
                'ariaLabel' => 'Cantidad de envíos por estado del ciclo de vida',
                'categories' => array_map(static fn (array $r): string => $r['label'], $tr['status']),
                'series' => [
                    ['name' => 'Envíos', 'data' => array_map(static fn (array $r): int => $r['count'], $tr['status'])],
                ],
            ],
        ];

        // Gauge de efectividad: solo cuando hay entregas cerradas para medir (si no, la tarjeta cae a vacío).
        if (($eff['closed'] ?? 0) > 0 && $eff['pct'] !== null) {
            $specs['an-effectiveness'] = [
                'type' => 'gauge',
                'title' => 'Efectividad de entrega',
                'ariaLabel' => 'Porcentaje de entregas cerradas que llegaron bien',
                'value' => (int) $eff['pct'],
                'min' => 0,
                'max' => 100,
                'unit' => '%',
                'thresholds' => [
                    ['to' => 75, 'tone' => 'critical'],
                    ['to' => 90, 'tone' => 'warning'],
                    ['to' => 100, 'tone' => 'good'],
                ],
            ];
        }

        if ($dests !== []) {
            $specs['an-destinations'] = [
                'type' => 'bar',
                'title' => 'Concentración de demanda',
                'subtitle' => 'Nodos destino con más envíos',
                'ariaLabel' => 'Nodos destino con más envíos',
                'categories' => array_map(static fn (array $r): string => $r['label'], $dests),
                'series' => [
                    ['name' => 'Envíos', 'data' => array_map(static fn (array $r): int => $r['count'], $dests)],
                ],
            ];
        }

        if ($heatmap['cells'] !== []) {
            $specs['an-heatmap'] = [
                'type' => 'heatmap',
                'title' => 'Entregas por hora y día',
                'subtitle' => 'Últimas 8 semanas',
                'ariaLabel' => 'Mapa de calor de entregas confirmadas por hora del día y día de la semana',
                'xLabels' => $heatmap['xLabels'],
                'yLabels' => $heatmap['yLabels'],
                'cells' => $heatmap['cells'],
                'valueLabel' => 'Entregas',
            ];
        }

        return $specs;
    }

    /**
     * Heatmap hora×día de ENTREGAS confirmadas (VZ-003), derivado tolerante de `execution_deliveries` en las
     * últimas 8 semanas. Días en orden lunes→domingo; horas 00–23. Cada celda es [horaIndex, díaIndex, conteo].
     * Si la tabla no existe o falla, devuelve celdas vacías (la tarjeta no se muestra). NUNCA expone UUIDs.
     *
     * @return array{xLabels: list<string>, yLabels: list<string>, cells: list<array{0: int, 1: int, 2: int}>}
     */
    private function deliveriesHeatmap(): array
    {
        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[] = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
        }
        $days = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

        // Postgres `dow`: 0=domingo..6=sábado → índice en orden lunes-primero.
        $dowToIndex = [1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 0 => 6];

        $cells = [];
        try {
            $rows = DB::table('execution_deliveries')
                ->where('status', 'DELIVERED')
                ->whereNotNull('pod_captured_at')
                ->where('pod_captured_at', '>=', now()->subWeeks(8))
                ->selectRaw('extract(dow from pod_captured_at)::int as dow, extract(hour from pod_captured_at)::int as hr, count(*) as c')
                ->groupByRaw('1, 2')
                ->get();

            foreach ($rows as $row) {
                $dow = (int) $row->dow;
                $hr = (int) $row->hr;
                $count = (int) $row->c;
                if (!isset($dowToIndex[$dow]) || $hr < 0 || $hr > 23) {
                    continue;
                }
                $cells[] = [$hr, $dowToIndex[$dow], $count];
            }
        } catch (Throwable) {
            $cells = [];
        }

        return ['xLabels' => $hours, 'yLabels' => $days, 'cells' => $cells];
    }
}
