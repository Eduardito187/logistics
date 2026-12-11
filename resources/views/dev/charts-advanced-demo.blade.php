{{--
    Demo de los submódulos avanzados de `dismac-charts` (VZ-006/007/008/009/010). Vista de DESARROLLO:
    NO registra ruta aquí (el coordinador decide dónde montarla). Muestra, con datos inventados:
      · Export (PNG/SVG/CSV + copiar datos) sobre un chart del núcleo.
      · Calendar-heatmap y grid de cohortes (cohorts.js).
      · Small multiples (small-multiples.js).
      · Dispersión 3D y superficie 3D (scatter3d.js, sobre el núcleo three self-host; tolerante sin WebGL).
      · Dashboard componible con persistencia en localStorage (composable-dashboard.js).

    CERO CDN: ECharts y Three.js se resuelven SELF-HOST por el <script type="importmap"> de abajo
    (specifiers "echarts" y "three"/"three/addons/..."), apuntando solo a asset(). Los submódulos se
    cargan como ESM self-host.

    Snippet de ruta sugerido para el coordinador (SOLO en entornos no productivos):
        if (app()->environment('local', 'staging')) {
            Route::get('/dev/charts-advanced', fn () => view('dev.charts-advanced-demo'))->name('dev.charts-advanced');
        }
--}}
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DisTrack charts — advanced demo</title>
    <style>
        body { margin: 0; font-family: Barlow, system-ui, -apple-system, "Segoe UI", sans-serif;
            background: #f9f9f9; color: #191919; }
        .pane { padding: 1.5rem; max-width: 1280px; margin: 0 auto; }
        h1 { font-size: 1.1rem; } h2 { font-size: .95rem; margin: 2rem 0 .75rem; }
        .ck-pill { border-radius: .4rem; padding: .25rem .6rem; background: transparent; }
        .card { background: #fff; border: 1px solid rgba(11,11,11,.1); border-radius: .6rem; padding: 1rem; }
        .toolbar { display: flex; gap: .5rem; margin-top: .6rem; }
        .stage3d { position: relative; width: 100%; height: 360px; border: 1px solid rgba(11,11,11,.1);
            border-radius: .6rem; overflow: hidden; }
    </style>

    {{-- CERO CDN: importmap SELF-HOST para ECharts y Three.js. Debe ir ANTES de cualquier import ESM. --}}
    <script type="importmap">
    {
        "imports": {
            "echarts": "{{ asset('vendor/echarts/echarts.esm.min.js') }}",
            "three": "{{ asset('vendor/three/three.module.min.js') }}",
            "three/addons/controls/OrbitControls.js": "{{ asset('vendor/three/OrbitControls.js') }}"
        }
    }
    </script>
</head>
<body>
<div class="pane">
    <h1>DisTrack charts — advanced demo (VZ-006..010)</h1>

    <h2>VZ-006 · Export (PNG / SVG / CSV / copy data)</h2>
    <div class="card">
        <div id="exp-chart" style="width:100%;height:280px;"></div>
        <div class="toolbar" data-export-bar></div>
    </div>

    <h2>VZ-007 · Calendar heatmap + cohort retention</h2>
    <div class="card"><div id="cal-chart" style="width:100%;height:220px;"></div></div>
    <div class="card" style="margin-top:1rem;"><div id="cohort-chart" style="width:100%;height:300px;"></div></div>

    <h2>VZ-008 · Small multiples</h2>
    <div id="sm-grid" class="card"></div>

    <h2>VZ-009 · 3D scatter (volume × weight × margin)</h2>
    <div id="scatter3d" class="stage3d"></div>

    <h2>VZ-009 · 3D surface (demand by hour × zone)</h2>
    <div id="surface3d" class="stage3d"></div>

    <h2>VZ-010 · Composable dashboard (drag / reorder / resize, saved to localStorage)</h2>
    <div id="board"></div>
</div>

<script type="module">
    import { createChart } from '{{ asset('js/charts/dismac-charts.js') }}';
    import { buildToolbar } from '{{ asset('js/charts/export.js') }}';
    import { createCalendarHeatmap, createCohortGrid } from '{{ asset('js/charts/cohorts.js') }}';
    import { createSmallMultiples } from '{{ asset('js/charts/small-multiples.js') }}';
    import { createScatter3D, createSurface3D } from '{{ asset('js/charts/scatter3d.js') }}';
    import { createDashboard } from '{{ asset('js/charts/composable-dashboard.js') }}';

    const disposers = [];

    /* VZ-006 — export sobre un chart del núcleo. */
    const expSpec = {
        type: 'line', title: 'Deliveries per month', categories: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
        series: [{ name: 'La Paz', data: [120, 132, 101, 134, 90, 160] }, { name: 'Santa Cruz', data: [220, 182, 191, 234, 210, 250] }],
    };
    const expChart = createChart(document.getElementById('exp-chart'), expSpec);
    disposers.push(() => expChart.dispose());
    buildToolbar(document.querySelector('[data-export-bar]'), {
        handle: expChart, spec: expSpec, id: 'deliveries',
        labels: { png: 'PNG', svg: 'SVG', csv: 'CSV', copy: 'Copy data', copied: 'Copied' },
    });

    /* VZ-007 — calendar heatmap. */
    const days = [];
    for (let m = 0; m < 12; m++) {
        for (let d = 1; d <= 28; d += 1) {
            if (Math.random() > 0.35) {
                const mm = String(m + 1).padStart(2, '0');
                const dd = String(d).padStart(2, '0');
                days.push(['2026-' + mm + '-' + dd, Math.round(Math.random() * 120)]);
            }
        }
    }
    const cal = createCalendarHeatmap(document.getElementById('cal-chart'), {
        title: 'Order activity in 2026', range: '2026', days, valueLabel: 'Orders',
    });
    disposers.push(() => cal.dispose());

    /* VZ-007 — cohort retention grid. */
    const cohorts = ['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'];
    const periods = ['M0', 'M1', 'M2', 'M3', 'M4', 'M5'];
    const cells = [];
    cohorts.forEach((_, c) => {
        periods.forEach((__, p) => {
            if (p <= cohorts.length - 1 - c) {
                cells.push([p, c, Math.max(0, Math.round(100 - p * 14 - Math.random() * 10))]);
            }
        });
    });
    const cohort = createCohortGrid(document.getElementById('cohort-chart'), {
        title: 'Customer retention by cohort', cohorts, periods, cells, percent: true, valueLabel: 'Retention %',
    });
    disposers.push(() => cohort.dispose());

    /* VZ-008 — small multiples por ciudad. */
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
    const cities = ['La Paz', 'Santa Cruz', 'Cochabamba', 'Oruro', 'Tarija', 'Sucre'];
    const sm = createSmallMultiples(document.getElementById('sm-grid'), {
        title: 'On-time rate by city', panelHeight: 140,
        panels: cities.map((name, i) => ({
            key: name, label: name,
            spec: { type: 'area', categories: months, yUnit: '%', series: [{ name, data: months.map(() => 85 + Math.round(Math.random() * 14)) }] },
        })),
        onSelect: (key) => window.console && window.console.log('drill-down:', key),
    });
    disposers.push(() => sm.dispose());

    /* VZ-009 — 3D scatter. */
    const skus = ['TV', 'Fridge', 'Phone', 'Blender', 'Laptop', 'Chair'];
    const pts = [];
    for (let i = 0; i < 120; i++) {
        pts.push({ x: Math.random() * 2, y: Math.random() * 80, z: Math.random() * 40, size: Math.random() * 100, category: skus[i % skus.length], label: skus[i % skus.length] + ' #' + i });
    }
    const sc = createScatter3D(document.getElementById('scatter3d'), {
        title: 'Volume vs weight vs margin', axes: { x: 'Volume (m³)', y: 'Weight (kg)', z: 'Margin (%)' }, points: pts,
    });
    disposers.push(() => sc.dispose());

    /* VZ-009 — 3D surface. */
    const hours = ['08h', '10h', '12h', '14h', '16h', '18h', '20h'];
    const zones = ['North', 'South', 'East', 'West', 'Center'];
    const values = [];
    zones.forEach((_, y) => hours.forEach((__, x) => values.push([x, y, Math.round(20 + Math.random() * 80)])));
    const surf = createSurface3D(document.getElementById('surface3d'), {
        title: 'Demand by hour and zone', xLabels: hours, yLabels: zones, values, valueLabel: 'Orders',
    });
    disposers.push(() => surf.dispose());

    /* VZ-010 — composable dashboard. Cada widget monta un mini-chart del núcleo. */
    const widgetSpecs = {
        deliveries: { type: 'bar', categories: months, series: [{ name: 'Deliveries', data: [120, 132, 101, 134, 90, 160] }] },
        otif: { type: 'line', categories: months, yUnit: '%', series: [{ name: 'OTIF', data: [92, 90, 94, 96, 95, 97] }] },
        revenue: { type: 'area', categories: months, series: [{ name: 'Revenue', data: [820, 932, 901, 934, 1290, 1330] }] },
        occupancy: { type: 'gauge', value: 72, unit: '%', thresholds: [{ to: 60, tone: 'good' }, { to: 85, tone: 'warning' }, { to: 100, tone: 'critical' }] },
    };
    const board = createDashboard(document.getElementById('board'), {
        roleKey: 'demo',
        catalog: [
            { id: 'deliveries', title: 'Deliveries', span: 6 },
            { id: 'otif', title: 'OTIF', span: 6 },
            { id: 'revenue', title: 'Revenue', span: 6 },
            { id: 'occupancy', title: 'Occupancy', span: 6 },
        ],
        render: (id, host) => {
            const elc = document.createElement('div');
            elc.style.cssText = 'width:100%;height:200px;';
            host.appendChild(elc);
            const h = createChart(elc, widgetSpecs[id]);
            return () => h.dispose();
        },
        labels: { palette: 'Add widget', up: 'Move up', down: 'Move down', wider: 'Resize', remove: 'Remove', reset: 'Reset layout', empty: 'Your dashboard is empty. Add a widget to start.' },
    });
    disposers.push(() => board.dispose());

    window.addEventListener('pagehide', () => disposers.forEach((fn) => fn()), { once: true });
</script>
</body>
</html>
