/**
 * dismac-charts.js — Biblioteca de gráficos reutilizable de DisTrack (VZ-001 / VZ-002 / VZ-011).
 *
 * Envuelve ECharts SELF-HOST (CERO CDN; vendorizado en `public/vendor/echarts/`, ver README de esta
 * carpeta) y expone una API propia con un SPEC NORMALIZADO de Dismac — NO el `option` crudo de ECharts.
 * La app pasa datos de negocio y la lib los traduce; así podemos cambiar el motor sin tocar los
 * dashboards.
 *
 * Carga (ESM, igual patrón que Three.js): en la vista, un `<script type="importmap">` resuelve el
 * specifier "echarts" a `asset('vendor/echarts/echarts.esm.min.js')`; luego:
 *   import { createChart } from '{{ asset('js/charts/dismac-charts.js') }}';
 *
 * ──────────────────────────────────────────────────────────────────────────────────────────────────
 * SHAPE DEL SPEC NORMALIZADO
 * ──────────────────────────────────────────────────────────────────────────────────────────────────
 *   {
 *     type:       'line'|'area'|'bar'|'stackedBar'|'combo'|'heatmap'|'gauge',  // requerido
 *     title?:     string,                 // título visible (en inglés)
 *     subtitle?:  string,                 // subtítulo / salvedad
 *     theme?:     'auto'|'light'|'dark',  // default 'auto' (lee el tema del panel)
 *     ariaLabel?: string,                 // nombre accesible del gráfico (si no, usa el título)
 *
 *     // line / area / bar / stackedBar / combo:
 *     categories: string[],               // etiquetas del eje X
 *     series: [
 *       { name: string, data: number[],
 *         kind?: 'line'|'area'|'bar',     // SOLO en 'combo' (mezcla tipos); ignorado en los demás
 *         axis?: 0|1 }                    // reservado; la lib NUNCA crea doble eje de valor
 *     ],
 *     percent?:   boolean,                // stackedBar al 100%
 *     yUnit?:     string,                 // sufijo de los ticks del eje Y (p. ej. '%', ' Bs')
 *
 *     // heatmap:
 *     xLabels: string[], yLabels: string[],
 *     cells: [ [xIndex, yIndex, value], ... ],
 *     valueLabel?: string,                // nombre de la magnitud (leyenda del visualMap)
 *
 *     // gauge:
 *     value: number, min?: number (0), max?: number (100), unit?: string,
 *     thresholds?: [ { to: number, tone: 'good'|'warning'|'serious'|'critical' } ],
 *
 *     // rendimiento (VZ-011): por defecto se activa solo si la serie es grande.
 *     large?: boolean,                    // fuerza render por canvas con `large`/decimación
 *   }
 *
 * API PÚBLICA
 *   createChart(el, spec) -> handle
 *   handle.update(partialSpec)   // re-render incremental (streaming); fusiona sobre el spec actual
 *   handle.setTheme(mode)        // 'auto'|'light'|'dark'
 *   handle.resize()              // normalmente automático (ResizeObserver)
 *   handle.toPng(opts?)          // -> dataURL PNG (VZ-006)
 *   handle.getInstance()         // instancia ECharts cruda (escape hatch)
 *   handle.dispose()             // libera ECharts + ResizeObserver + tabla accesible
 *   toCsv(spec) -> string        // exporta los datos del spec a CSV (VZ-006)
 */

import * as echarts from 'echarts';
import {
    buildTheme, resolveMode, prefersReducedMotion, sequentialRange, statusColor, CHROME,
} from './dismac-chart-theme.js';

/* Umbral a partir del cual activamos `large`/decimación aunque el spec no lo pida (VZ-011). */
const LARGE_POINT_THRESHOLD = 1200;

/**
 * Crea un gráfico dentro de `el` a partir de un spec normalizado. Devuelve un handle con el ciclo
 * de vida completo (update/resize/toPng/dispose). Lanza si `el` o `spec.type` faltan.
 */
export function createChart(el, spec) {
    if (!el) {
        throw new Error('dismac-charts: a container element is required');
    }
    if (!spec || !spec.type) {
        throw new Error('dismac-charts: spec.type is required');
    }

    let current = clone(spec);
    let mode = resolveMode(current.theme || 'auto');

    // Referencia mutable a la instancia ECharts (setTheme la reemplaza al cambiar de tema).
    // Canvas por defecto (mejor para series grandes y toPng); ECharts decide internamente.
    const instanceRef = { chart: echarts.init(el, buildTheme(mode), { renderer: 'canvas' }) };
    instanceRef.chart.setOption(buildOption(current, mode), true);

    // Tabla accesible equivalente (VZ-011): oculta a la vista, expuesta a lectores de pantalla.
    const tableRef = { node: buildAccessibleTable(current) };
    el.appendChild(tableRef.node);
    applyAria(el, current);

    // Resize sin fugas: observa el contenedor y repinta.
    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(() => instanceRef.chart.resize());
        ro.observe(el);
    }

    function rerender() {
        instanceRef.chart.setOption(buildOption(current, mode), true);
        const fresh = buildAccessibleTable(current);
        tableRef.node.replaceWith(fresh);
        tableRef.node = fresh;
        applyAria(el, current);
    }

    return {
        /** Fusiona un spec parcial sobre el actual y repinta (streaming/update). */
        update(partial) {
            current = merge(current, partial || {});
            rerender();
        },
        /** Cambia el modo de color en caliente. */
        setTheme(nextMode) {
            mode = resolveMode(nextMode || 'auto');
            current.theme = nextMode || 'auto';
            // ECharts no cambia de tema en vivo: se re-crea la instancia con el tema nuevo.
            instanceRef.chart.dispose();
            instanceRef.chart = echarts.init(el, buildTheme(mode), { renderer: 'canvas' });
            instanceRef.chart.setOption(buildOption(current, mode), true);
        },
        resize() { instanceRef.chart.resize(); },
        /** PNG del gráfico (fondo = superficie del modo actual). VZ-006. */
        toPng(opts) {
            const o = opts || {};
            return instanceRef.chart.getDataURL({
                type: 'png',
                pixelRatio: o.pixelRatio || 2,
                backgroundColor: o.backgroundColor || CHROME[mode].surface,
            });
        },
        getInstance() { return instanceRef.chart; },
        dispose() {
            if (ro) { ro.disconnect(); ro = null; }
            if (tableRef.node && tableRef.node.parentNode) {
                tableRef.node.parentNode.removeChild(tableRef.node);
            }
            instanceRef.chart.dispose();
        },
    };
}

/* ─────────────────────────── Traducción spec → option de ECharts ─────────────────────────── */

function buildOption(spec, mode) {
    const reduced = prefersReducedMotion();
    const base = {
        animation: !reduced, // VZ-011: respeta prefers-reduced-motion
        animationDuration: reduced ? 0 : 500,
        title: titleBlock(spec),
        aria: { enabled: true, decal: { show: false } }, // ECharts emite descripción ARIA propia
    };

    switch (spec.type) {
        case 'line':
        case 'area':
            return { ...base, ...cartesian(spec, mode, spec.type === 'area') };
        case 'bar':
            return { ...base, ...cartesian(spec, mode, false, 'bar') };
        case 'stackedBar':
            return { ...base, ...stackedBars(spec, mode) };
        case 'combo':
            return { ...base, ...comboChart(spec, mode) };
        case 'heatmap':
            return { ...base, ...heatmap(spec, mode) };
        case 'gauge':
            return { ...base, ...gauge(spec, mode) };
        default:
            throw new Error('dismac-charts: unknown chart type "' + spec.type + '"');
    }
}

function titleBlock(spec) {
    if (!spec.title && !spec.subtitle) {
        return undefined;
    }
    return { text: spec.title || '', subtext: spec.subtitle || '', left: 0, top: 4 };
}

/* Línea / área / barra simple (cartesiano con un solo eje de valor). */
function cartesian(spec, mode, isArea, forceKind) {
    const big = isLarge(spec);
    const series = (spec.series || []).map((s) => {
        const kind = forceKind || 'line';
        const common = {
            name: s.name,
            data: s.data,
            emphasis: { focus: 'series' },
        };
        if (kind === 'bar') {
            return { ...common, type: 'bar', barMaxWidth: 24, large: big, largeThreshold: LARGE_POINT_THRESHOLD };
        }
        return {
            ...common,
            type: 'line',
            smooth: false,
            showSymbol: !big, // en series grandes ocultamos símbolos por rendimiento
            symbolSize: 8,
            lineStyle: { width: 2 },
            areaStyle: isArea ? { opacity: 0.1 } : undefined, // wash ~10% (spec de marca)
            sampling: big ? 'lttb' : undefined, // decimación LTTB para series grandes (VZ-011)
        };
    });
    return {
        legend: legendBlock(spec),
        tooltip: { trigger: 'axis' },
        xAxis: { type: 'category', data: spec.categories || [], boundaryGap: forceKind === 'bar' },
        yAxis: { type: 'value', axisLabel: yAxisFormatter(spec) },
        series,
    };
}

/* Barra apilada (o 100%). Un hueco de superficie de 2px separa los segmentos. */
function stackedBars(spec, mode) {
    const chrome = CHROME[mode];
    const percent = !!spec.percent;
    const totals = percent ? columnTotals(spec) : null;
    const series = (spec.series || []).map((s) => ({
        name: s.name,
        type: 'bar',
        stack: 'total',
        barMaxWidth: 28,
        // Hueco de 2px en color de superficie entre segmentos tocándose.
        itemStyle: { borderColor: chrome.surface, borderWidth: 2, borderRadius: 2 },
        emphasis: { focus: 'series' },
        data: percent ? s.data.map((v, i) => safePct(v, totals[i])) : s.data,
    }));
    return {
        legend: legendBlock(spec),
        tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
        xAxis: { type: 'category', data: spec.categories || [] },
        yAxis: { type: 'value', max: percent ? 100 : undefined, axisLabel: percent ? { formatter: '{value}%' } : yAxisFormatter(spec) },
        series,
    };
}

/* Combinado: cada serie declara su `kind` (barras + línea sobre UN solo eje de valor). */
function comboChart(spec, mode) {
    const big = isLarge(spec);
    const series = (spec.series || []).map((s) => {
        if (s.kind === 'bar') {
            return { name: s.name, type: 'bar', barMaxWidth: 24, data: s.data, emphasis: { focus: 'series' } };
        }
        const area = s.kind === 'area';
        return {
            name: s.name, type: 'line', data: s.data, symbolSize: 8, lineStyle: { width: 2 },
            areaStyle: area ? { opacity: 0.1 } : undefined, showSymbol: !big,
            emphasis: { focus: 'series' },
        };
    });
    return {
        legend: legendBlock(spec),
        tooltip: { trigger: 'axis' },
        xAxis: { type: 'category', data: spec.categories || [] },
        // UN solo eje de valor a propósito (regla dura dataviz: nunca doble eje Y).
        yAxis: { type: 'value', axisLabel: yAxisFormatter(spec) },
        series,
    };
}

/* Heatmap (hora×día, etc.) con rampa secuencial azul. */
function heatmap(spec, mode) {
    const chrome = CHROME[mode];
    const values = (spec.cells || []).map((c) => c[2]);
    const min = values.length ? Math.min(...values) : 0;
    const max = values.length ? Math.max(...values) : 1;
    return {
        tooltip: { position: 'top' },
        grid: { top: 48, left: 12, right: 18, bottom: 56, containLabel: true },
        xAxis: { type: 'category', data: spec.xLabels || [], splitArea: { show: false } },
        yAxis: { type: 'category', data: spec.yLabels || [], splitArea: { show: false } },
        visualMap: {
            min, max, calculable: true, orient: 'horizontal', left: 'center', bottom: 8,
            text: [spec.valueLabel || 'High', 'Low'],
            inRange: { color: sequentialRange() }, // azul claro → oscuro
        },
        series: [{
            type: 'heatmap',
            data: spec.cells || [],
            // Hueco de superficie entre celdas en vez de borde de dato.
            itemStyle: { borderColor: chrome.surface, borderWidth: 2 },
            emphasis: { itemStyle: { shadowBlur: 6, shadowColor: 'rgba(0,0,0,0.25)' } },
            progressive: isLargeCells(spec) ? 2000 : 0,
        }],
    };
}

/* Gauge (ocupación, etc.) con zonas de color por umbral de estado. */
function gauge(spec, mode) {
    const min = typeof spec.min === 'number' ? spec.min : 0;
    const max = typeof spec.max === 'number' ? spec.max : 100;
    const chrome = CHROME[mode];
    // Zonas de color: [fracción 0..1, color]. Por defecto una sola zona de marca.
    let axisColors = [[1, chrome.axis]];
    if (Array.isArray(spec.thresholds) && spec.thresholds.length) {
        axisColors = spec.thresholds
            .slice()
            .sort((a, b) => a.to - b.to)
            .map((t) => [clamp01((t.to - min) / (max - min)), statusColor(t.tone)]);
        if (axisColors[axisColors.length - 1][0] < 1) {
            axisColors.push([1, chrome.gridline]);
        }
    }
    return {
        series: [{
            type: 'gauge',
            min, max,
            progress: { show: false },
            axisLine: { lineStyle: { width: 14, color: axisColors } },
            pointer: { itemStyle: { color: chrome.textPrimary } },
            axisTick: { lineStyle: { color: chrome.axis } },
            splitLine: { lineStyle: { color: chrome.axis } },
            axisLabel: { color: chrome.textSecondary, distance: 18 },
            detail: {
                valueAnimation: !prefersReducedMotion(),
                formatter: (v) => formatNumber(v) + (spec.unit ? ' ' + spec.unit : ''),
                color: chrome.textPrimary,
                fontSize: 22,
            },
            data: [{ value: spec.value != null ? spec.value : 0, name: spec.title || '' }],
            title: { color: chrome.textSecondary },
        }],
    };
}

/* ───────────────────────────── Bloques y utilidades compartidas ───────────────────────────── */

function legendBlock(spec) {
    const series = spec.series || [];
    if (series.length < 2) {
        return { show: false }; // una sola serie no necesita leyenda
    }
    return { show: true, top: spec.title ? 28 : 6, type: 'scroll' };
}

function yAxisFormatter(spec) {
    if (!spec.yUnit) {
        return { formatter: (v) => formatNumber(v) };
    }
    return { formatter: (v) => formatNumber(v) + spec.yUnit };
}

/* Compactado de números para ejes/etiquetas: 1,284 / 12.9K / 4.2M. */
function formatNumber(v) {
    if (v == null || Number.isNaN(v)) {
        return '—';
    }
    const abs = Math.abs(v);
    if (abs >= 1e6) {
        return trimZeros((v / 1e6).toFixed(1)) + 'M';
    }
    if (abs >= 1e4) {
        return trimZeros((v / 1e3).toFixed(1)) + 'K';
    }
    return v.toLocaleString('en-US');
}

function trimZeros(s) {
    return s.replace(/\.0$/, '');
}

function isLarge(spec) {
    if (spec.large) {
        return true;
    }
    return (spec.series || []).some((s) => Array.isArray(s.data) && s.data.length > LARGE_POINT_THRESHOLD);
}

function isLargeCells(spec) {
    return (spec.cells || []).length > LARGE_POINT_THRESHOLD;
}

function columnTotals(spec) {
    const n = (spec.categories || []).length;
    const totals = new Array(n).fill(0);
    (spec.series || []).forEach((s) => {
        (s.data || []).forEach((v, i) => { totals[i] += Number(v) || 0; });
    });
    return totals;
}

function safePct(v, total) {
    if (!total) {
        return 0;
    }
    return Math.round((Number(v) / total) * 1000) / 10;
}

function clamp01(x) {
    return Math.max(0, Math.min(1, x));
}

/* ───────────────────────────── Accesibilidad (VZ-011) ───────────────────────────── */

/** Nombre accesible + rol en el contenedor del gráfico. */
function applyAria(el, spec) {
    el.setAttribute('role', 'img');
    el.setAttribute('aria-label', spec.ariaLabel || spec.title || 'Chart');
}

/**
 * Tabla equivalente oculta visualmente (clip) pero legible por lectores de pantalla. Cada tipo de
 * gráfico produce filas/columnas comprensibles sin ver el dibujo.
 */
function buildAccessibleTable(spec) {
    const wrap = document.createElement('div');
    wrap.className = 'dismac-chart-sr-only';
    // Oculta a la vista sin quitar del árbol de accesibilidad.
    wrap.style.cssText = 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;';

    const table = document.createElement('table');
    const caption = document.createElement('caption');
    caption.textContent = (spec.title || 'Chart') + (spec.subtitle ? ' — ' + spec.subtitle : '');
    table.appendChild(caption);

    if (spec.type === 'heatmap') {
        fillHeatmapTable(table, spec);
    } else if (spec.type === 'gauge') {
        fillGaugeTable(table, spec);
    } else {
        fillSeriesTable(table, spec);
    }

    wrap.appendChild(table);
    return wrap;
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

function fillSeriesTable(table, spec) {
    const series = spec.series || [];
    const cats = spec.categories || [];
    table.appendChild(headerRow(['Category', ...series.map((s) => s.name)]));
    const tbody = document.createElement('tbody');
    cats.forEach((cat, i) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = cat;
        tr.appendChild(th);
        series.forEach((s) => {
            const td = document.createElement('td');
            td.textContent = s.data && s.data[i] != null ? String(s.data[i]) : '';
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
}

function fillHeatmapTable(table, spec) {
    const xs = spec.xLabels || [];
    const ys = spec.yLabels || [];
    table.appendChild(headerRow(['', ...xs]));
    const grid = {};
    (spec.cells || []).forEach((c) => { grid[c[0] + ':' + c[1]] = c[2]; });
    const tbody = document.createElement('tbody');
    ys.forEach((yLabel, y) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = yLabel;
        tr.appendChild(th);
        xs.forEach((_, x) => {
            const td = document.createElement('td');
            const v = grid[x + ':' + y];
            td.textContent = v != null ? String(v) : '';
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
}

function fillGaugeTable(table, spec) {
    table.appendChild(headerRow(['Measure', 'Value', 'Min', 'Max']));
    const tbody = document.createElement('tbody');
    const tr = document.createElement('tr');
    [spec.title || 'Value', spec.value != null ? spec.value : '', spec.min != null ? spec.min : 0, spec.max != null ? spec.max : 100]
        .forEach((val, i) => {
            const cell = document.createElement(i === 0 ? 'th' : 'td');
            if (i === 0) { cell.scope = 'row'; }
            cell.textContent = String(val);
            tr.appendChild(cell);
        });
    tbody.appendChild(tr);
    table.appendChild(tbody);
}

/* ───────────────────────────── Export CSV (VZ-006) ───────────────────────────── */

/** Serializa los datos del spec a CSV (copiar datos / descargar). No depende de ECharts. */
export function toCsv(spec) {
    const rows = [];
    if (spec.type === 'heatmap') {
        rows.push(['x', 'y', 'value']);
        (spec.cells || []).forEach((c) => {
            rows.push([csvCell((spec.xLabels || [])[c[0]] ?? c[0]), csvCell((spec.yLabels || [])[c[1]] ?? c[1]), c[2]]);
        });
    } else if (spec.type === 'gauge') {
        rows.push(['measure', 'value', 'min', 'max']);
        rows.push([csvCell(spec.title || 'value'), spec.value ?? '', spec.min ?? 0, spec.max ?? 100]);
    } else {
        const series = spec.series || [];
        rows.push(['category', ...series.map((s) => csvCell(s.name))]);
        (spec.categories || []).forEach((cat, i) => {
            rows.push([csvCell(cat), ...series.map((s) => (s.data && s.data[i] != null ? s.data[i] : ''))]);
        });
    }
    return rows.map((r) => r.join(',')).join('\n');
}

function csvCell(v) {
    const s = String(v);
    return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
}

/* ───────────────────────────── Helpers de clonado/fusión ───────────────────────────── */

function clone(o) {
    return JSON.parse(JSON.stringify(o));
}

/* Fusión superficial por clave; `series`/`cells`/`categories` se reemplazan enteros si vienen. */
function merge(baseSpec, partial) {
    const out = clone(baseSpec);
    Object.keys(partial).forEach((k) => { out[k] = partial[k]; });
    return out;
}
