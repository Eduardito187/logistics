/**
 * cohorts.js — Mapas de calor temporales y de cohortes (VZ-007), CERO CDN sobre ECharts self-host.
 *
 * Dos vistas sobre `dismac-charts`:
 *   1) Calendar-heatmap estilo GitHub: actividad por día del año (pedidos/entregas), con rampa
 *      secuencial azul de marca. Lo construye directo con el sistema de coordenadas `calendar` de
 *      ECharts, porque el spec normalizado del núcleo no lo cubre.
 *   2) Grid de cohortes: retención/recurrencia (cohorte × período). Es, estructuralmente, un heatmap
 *      cohorte-en-Y × período-en-X, así que REUTILIZA `createChart({type:'heatmap'})` del núcleo (de
 *      regalo: tema, tabla accesible, export PNG/CSV). Solo traduce el shape de negocio.
 *
 * Carga (el importmap de la vista resuelve "echarts" self-host):
 *   import { createCalendarHeatmap, createCohortGrid } from '{{ asset('js/charts/cohorts.js') }}';
 *
 * Texto visible en inglés (lo pasa el llamador); comentarios en español.
 */

import * as echarts from 'echarts';
import { createChart } from './dismac-charts.js';
import {
    buildTheme, resolveMode, prefersReducedMotion, SEQUENTIAL_BLUE, CHROME,
} from './dismac-chart-theme.js';

/* ───────────────────────────── Calendar-heatmap (GitHub-style) ───────────────────────────── */

/**
 * Crea un calendar-heatmap de actividad diaria. Devuelve el mismo handle que el núcleo
 * (update/setTheme/resize/toPng/dispose) para integrarlo igual que cualquier otro gráfico.
 *
 * Spec:
 *   {
 *     title?, subtitle?, ariaLabel?, theme?: 'auto'|'light'|'dark',
 *     range: number | string | [string, string],  // año (2026) o ['2026-01-01','2026-12-31']
 *     days:  [ [ 'YYYY-MM-DD', value ], ... ],     // un par por día con actividad
 *     valueLabel?: string,                          // nombre de la magnitud (default 'Activity')
 *   }
 */
export function createCalendarHeatmap(el, spec) {
    requireEl(el);
    if (!spec || spec.range == null) {
        throw new Error('dismac-charts/cohorts: calendar heatmap needs spec.range');
    }

    let current = clone(spec);
    let mode = resolveMode(current.theme || 'auto');

    const instanceRef = { chart: echarts.init(el, buildTheme(mode), { renderer: 'canvas' }) };
    instanceRef.chart.setOption(calendarOption(current, mode), true);

    const tableRef = { node: buildCalendarTable(current) };
    el.appendChild(tableRef.node);
    applyAria(el, current, 'Calendar heatmap');

    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(() => instanceRef.chart.resize());
        ro.observe(el);
    }

    return handle(el, instanceRef, tableRef, () => ro, (r) => { ro = r; }, {
        option: (s, m) => calendarOption(s, m),
        table: (s) => buildCalendarTable(s),
        aria: 'Calendar heatmap',
        getMode: () => mode,
        setMode: (m) => { mode = m; },
        getCurrent: () => current,
        setCurrent: (c) => { current = c; },
    });
}

function calendarOption(spec, mode) {
    const chrome = CHROME[mode];
    const values = (spec.days || []).map((d) => Number(d[1]) || 0);
    const max = values.length ? Math.max(...values) : 1;
    const reduced = prefersReducedMotion();
    return {
        animation: !reduced,
        title: titleBlock(spec),
        tooltip: {
            formatter: (p) => (p.value ? p.value[0] + ': ' + p.value[1] : ''),
        },
        visualMap: {
            min: 0,
            max,
            calculable: true,
            orient: 'horizontal',
            left: 'center',
            bottom: 4,
            text: [spec.valueLabel || 'Activity', ''],
            inRange: { color: SEQUENTIAL_BLUE.slice() },
        },
        calendar: {
            top: spec.title ? 64 : 40,
            left: 30,
            right: 20,
            cellSize: ['auto', 14],
            range: spec.range,
            itemStyle: { borderColor: chrome.surface, borderWidth: 2, color: chrome.gridline },
            splitLine: { lineStyle: { color: chrome.axis } },
            yearLabel: { show: false },
            monthLabel: { color: chrome.textSecondary },
            dayLabel: { color: chrome.textSecondary, firstDay: 1 },
        },
        series: [{
            type: 'heatmap',
            coordinateSystem: 'calendar',
            data: spec.days || [],
        }],
    };
}

/* Tabla accesible del calendario: una fila por día con actividad (fecha + valor). */
function buildCalendarTable(spec) {
    const wrap = srWrap();
    const table = document.createElement('table');
    appendCaption(table, spec);
    table.appendChild(headerRow(['Date', spec.valueLabel || 'Activity']));
    const tbody = document.createElement('tbody');
    (spec.days || []).forEach((d) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = String(d[0]);
        tr.appendChild(th);
        const td = document.createElement('td');
        td.textContent = d[1] != null ? String(d[1]) : '';
        tr.appendChild(td);
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
    return wrap;
}

/* ───────────────────────────── Grid de cohortes (retención) ───────────────────────────── */

/**
 * Crea un grid de cohortes reutilizando el heatmap del núcleo. Cada fila es una cohorte (p. ej. mes
 * de alta del cliente) y cada columna un período transcurrido (mes 0, 1, 2…). Devuelve el handle del
 * núcleo. Si `percent` es true, los valores se muestran como % (0..100) con sufijo.
 *
 * Spec:
 *   {
 *     title?, subtitle?, ariaLabel?, theme?,
 *     cohorts: ['2026-07','2026-08', ...],   // etiquetas de fila (orden = de arriba a abajo)
 *     periods: ['M0','M1','M2', ...],         // etiquetas de columna
 *     cells:   [ [periodIndex, cohortIndex, value], ... ],
 *     percent?: boolean,
 *     valueLabel?: string,                     // default 'Retention'
 *   }
 */
export function createCohortGrid(el, spec) {
    requireEl(el);
    if (!spec || !Array.isArray(spec.cohorts) || !Array.isArray(spec.periods)) {
        throw new Error('dismac-charts/cohorts: cohort grid needs spec.cohorts and spec.periods');
    }
    // ECharts dibuja el eje Y de abajo hacia arriba; invertimos las cohortes para leer la más
    // reciente arriba, como en un informe de retención clásico.
    const yLabels = spec.cohorts.slice().reverse();
    const n = spec.cohorts.length;
    const cells = (spec.cells || []).map((c) => [c[0], n - 1 - c[1], c[2]]);

    const heatSpec = {
        type: 'heatmap',
        title: spec.title,
        subtitle: spec.subtitle,
        ariaLabel: spec.ariaLabel || spec.title || 'Cohort retention',
        theme: spec.theme || 'auto',
        xLabels: spec.periods,
        yLabels,
        cells,
        valueLabel: spec.valueLabel || 'Retention',
    };
    return createChart(el, heatSpec);
}

/* ───────────────────────────── Ciclo de vida compartido ───────────────────────────── */

/* Handle homogéneo con el del núcleo (update/setTheme/resize/toPng/dispose) para el calendario. */
function handle(el, instanceRef, tableRef, getRo, setRo, cfg) {
    function rerender() {
        instanceRef.chart.setOption(cfg.option(cfg.getCurrent(), cfg.getMode()), true);
        const fresh = cfg.table(cfg.getCurrent());
        tableRef.node.replaceWith(fresh);
        tableRef.node = fresh;
        applyAria(el, cfg.getCurrent(), cfg.aria);
    }
    return {
        update(partial) {
            const next = clone(cfg.getCurrent());
            Object.keys(partial || {}).forEach((k) => { next[k] = partial[k]; });
            cfg.setCurrent(next);
            rerender();
        },
        setTheme(nextMode) {
            const m = resolveMode(nextMode || 'auto');
            cfg.setMode(m);
            const cur = clone(cfg.getCurrent());
            cur.theme = nextMode || 'auto';
            cfg.setCurrent(cur);
            instanceRef.chart.dispose();
            instanceRef.chart = echarts.init(el, buildTheme(m), { renderer: 'canvas' });
            instanceRef.chart.setOption(cfg.option(cur, m), true);
        },
        resize() { instanceRef.chart.resize(); },
        toPng(opts) {
            const o = opts || {};
            return instanceRef.chart.getDataURL({
                type: 'png',
                pixelRatio: o.pixelRatio || 2,
                backgroundColor: o.backgroundColor || CHROME[cfg.getMode()].surface,
            });
        },
        getInstance() { return instanceRef.chart; },
        dispose() {
            const ro = getRo();
            if (ro) { ro.disconnect(); setRo(null); }
            if (tableRef.node && tableRef.node.parentNode) {
                tableRef.node.parentNode.removeChild(tableRef.node);
            }
            instanceRef.chart.dispose();
        },
    };
}

/* ───────────────────────────── Helpers ───────────────────────────── */

function requireEl(el) {
    if (!el) {
        throw new Error('dismac-charts/cohorts: a container element is required');
    }
}

function titleBlock(spec) {
    if (!spec.title && !spec.subtitle) {
        return undefined;
    }
    return { text: spec.title || '', subtext: spec.subtitle || '', left: 0, top: 4 };
}

function applyAria(el, spec, fallback) {
    el.setAttribute('role', 'img');
    el.setAttribute('aria-label', spec.ariaLabel || spec.title || fallback);
}

function srWrap() {
    const wrap = document.createElement('div');
    wrap.className = 'dismac-chart-sr-only';
    wrap.style.cssText = 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;';
    return wrap;
}

function appendCaption(table, spec) {
    const caption = document.createElement('caption');
    caption.textContent = (spec.title || 'Chart') + (spec.subtitle ? ' — ' + spec.subtitle : '');
    table.appendChild(caption);
}

function headerRow(cells) {
    const thead = document.createElement('thead');
    const tr = document.createElement('tr');
    cells.forEach((c) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.textContent = c;
        tr.appendChild(th);
    });
    thead.appendChild(tr);
    return thead;
}

function clone(o) {
    return JSON.parse(JSON.stringify(o));
}
