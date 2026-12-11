/**
 * demo.js — Galería de demostración de `dismac-charts` (VZ-001). NO es de producción: la consume solo
 * `resources/views/dev/charts-demo.blade.php` (ruta de dev, sin registrar). Muestra un ejemplo de cada
 * tipo de gráfico + tiles/sparklines de KPI, en MODO OSCURO y CLARO lado a lado, para revisar la
 * paleta y la accesibilidad de un vistazo.
 *
 * Carga como módulo ESM; el importmap de la vista resuelve "echarts" self-host.
 */

import { createChart, toCsv } from './dismac-charts.js';
import { renderKpiTile, renderSparkline } from './dismac-kpi.js';

/* Datos de ejemplo (inventados; solo para la demo visual). */
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const HOURS = ['08h', '10h', '12h', '14h', '16h', '18h'];

/* Especificaciones normalizadas: una por tipo pedido (line, area, bar, stacked, combo, heatmap, gauge). */
function specs() {
    return [
        {
            type: 'line', title: 'Deliveries per month', subtitle: 'By region',
            categories: MONTHS,
            series: [
                { name: 'La Paz', data: [120, 132, 101, 134, 90, 160] },
                { name: 'Santa Cruz', data: [220, 182, 191, 234, 210, 250] },
                { name: 'Cochabamba', data: [150, 212, 201, 154, 190, 180] },
            ],
        },
        {
            type: 'area', title: 'Daily shipments', subtitle: 'Last 6 months',
            categories: MONTHS,
            series: [{ name: 'Shipments', data: [820, 932, 901, 934, 1290, 1330] }],
        },
        {
            type: 'bar', title: 'Orders by channel', yUnit: '',
            categories: ['B2C', 'B2B', 'Marketplace', 'Pickup'],
            series: [{ name: 'Orders', data: [1820, 932, 601, 434] }],
        },
        {
            type: 'stackedBar', title: 'Order status by month', percent: true,
            categories: MONTHS,
            series: [
                { name: 'Delivered', data: [60, 62, 58, 64, 70, 72] },
                { name: 'In transit', data: [25, 24, 28, 22, 18, 16] },
                { name: 'Pending', data: [15, 14, 14, 14, 12, 12] },
            ],
        },
        {
            type: 'combo', title: 'Revenue vs on-time rate',
            categories: MONTHS,
            series: [
                { name: 'Revenue (K Bs)', kind: 'bar', data: [120, 132, 101, 134, 160, 180] },
                { name: 'On-time %', kind: 'line', data: [92, 90, 94, 96, 95, 97] },
            ],
        },
        {
            type: 'heatmap', title: 'Deliveries by hour and day', valueLabel: 'Deliveries',
            xLabels: HOURS, yLabels: DAYS,
            cells: buildHeatCells(),
        },
        {
            type: 'gauge', title: 'Warehouse occupancy', value: 72, min: 0, max: 100, unit: '%',
            thresholds: [
                { to: 60, tone: 'good' },
                { to: 85, tone: 'warning' },
                { to: 100, tone: 'critical' },
            ],
        },
    ];
}

function buildHeatCells() {
    const cells = [];
    for (let y = 0; y < DAYS.length; y++) {
        for (let x = 0; x < HOURS.length; x++) {
            cells.push([x, y, Math.round(10 + Math.random() * 90)]);
        }
    }
    return cells;
}

/* Monta la galería dentro de `root` para un `mode` dado, guardando los handles para limpiarlos. */
function mountGallery(root, mode, handles) {
    // Fila de KPIs (SVG a mano).
    const kpiRow = root.querySelector('[data-kpis]');
    const kpis = [
        { label: 'On-time rate', value: 96.4, unit: '%', delta: 1.2, deltaPeriod: 'vs last week', higherIsBetter: true, trend: [94, 95, 93, 96, 95, 97, 96.4] },
        { label: 'Open orders', value: 1284, delta: -42, deltaPeriod: 'vs yesterday', higherIsBetter: false, trend: [1400, 1380, 1350, 1320, 1300, 1310, 1284] },
        { label: 'Revenue today', value: 4200000, unit: 'Bs', delta: 180000, deltaPeriod: 'vs avg', higherIsBetter: true, trend: [3.8e6, 3.9e6, 4.0e6, 3.95e6, 4.1e6, 4.15e6, 4.2e6] },
    ];
    kpis.forEach((k) => {
        const cell = document.createElement('div');
        renderKpiTile(cell, { ...k, mode });
        kpiRow.appendChild(cell);
    });

    // Un sparkline suelto de ejemplo.
    const sparkCell = root.querySelector('[data-sparkline]');
    if (sparkCell) {
        renderSparkline(sparkCell, [12, 18, 9, 22, 14, 26, 20, 30], { mode, width: 180, height: 40 });
    }

    // Un gráfico por tipo.
    const grid = root.querySelector('[data-charts]');
    specs().forEach((spec) => {
        const card = document.createElement('figure');
        card.style.cssText = 'margin:0;';
        const canvas = document.createElement('div');
        canvas.style.cssText = 'width:100%;height:260px;';
        card.appendChild(canvas);

        // Barra de acciones: Export PNG / CSV (VZ-006).
        const actions = document.createElement('figcaption');
        actions.style.cssText = 'display:flex;gap:.5rem;margin-top:.4rem;';
        const pngBtn = button('Export PNG');
        const csvBtn = button('Export CSV');
        actions.appendChild(pngBtn);
        actions.appendChild(csvBtn);
        card.appendChild(actions);

        grid.appendChild(card);

        const handle = createChart(canvas, { ...spec, theme: mode });
        handles.push(handle);

        pngBtn.addEventListener('click', () => downloadDataUrl(handle.toPng(), spec.title + '.png'));
        csvBtn.addEventListener('click', () => downloadText(toCsv({ ...spec, theme: mode }), spec.title + '.csv'));
    });
}

function button(text) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = text;
    b.style.cssText = 'font-size:.75rem;padding:.25rem .6rem;border-radius:.4rem;border:1px solid currentColor;background:transparent;cursor:pointer;opacity:.75;';
    return b;
}

function downloadDataUrl(url, name) {
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
}

function downloadText(text, name) {
    const blob = new Blob([text], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    downloadDataUrl(url, name);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* Punto de entrada: monta ambas galerías y expone un disposer para el ciclo de vida de la página. */
export function start() {
    const handles = [];
    const dark = document.getElementById('demo-dark');
    const light = document.getElementById('demo-light');
    if (dark) { mountGallery(dark, 'dark', handles); }
    if (light) { mountGallery(light, 'light', handles); }
    return () => handles.forEach((h) => h.dispose());
}
