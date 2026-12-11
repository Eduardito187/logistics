/**
 * cockpit-charts.js — pegamento de página para montar `dismac-charts` en los dashboards admin
 * (KpiDashboard, Analytics, Reports, Control Tower). VZ-002/003/004/005/006/011.
 *
 * NO redefine nada del núcleo de la librería: solo traduce el patrón de montaje de un dashboard
 * (varios gráficos + barra de export + streaming) a llamadas de `createChart`/`toCsv`, atando el ciclo
 * de vida a `window.DismacLive` para no fugar instancias al navegar en modo SPA (wire:navigate).
 *
 * Carga (desde un bloque @script de Filament, CERO CDN):
 *   const live = window.DismacLive.session({ el: $el, component: $wire.__instance });
 *   import('{{ asset('js/charts/pages/cockpit-charts.js') }}').then((m) => m.mount({
 *       live,
 *       specs: @js($this->chartSpecs()),          // { 'id-del-div': specNormalizado, ... }
 *       labels: { png: 'Descargar PNG', csv: 'Copiar datos (CSV)' },
 *       stream: { ms: 30000, fetch: () => live.call(() => $wire.chartSpecs()) }, // opcional (VZ-005)
 *   }));
 *
 * El importmap de la vista resuelve el specifier "echarts" a la build vendorizada; este módulo importa
 * la librería propia por ruta relativa (misma carpeta padre). Todo texto visible lo decide el Blade
 * (español en las páginas de cockpit; inglés en KpiDashboard), nunca este archivo.
 */

import { createChart, toCsv } from '../dismac-charts.js';

/**
 * Monta todos los gráficos de un dashboard. Devuelve el mapa de handles (id → handle de dismac-charts)
 * por si la página necesita actualizar/leer uno en particular.
 */
export function mount(opts) {
    const o = opts || {};
    const live = o.live;
    const specs = o.specs || {};
    const labels = o.labels || {};
    const handles = {};
    // Copia viva de los specs: el export (CSV/PNG) y el streaming leen SIEMPRE el último dato pintado.
    const store = {};

    Object.keys(specs).forEach((id) => {
        store[id] = specs[id];
        const node = document.getElementById(id);
        if (!node || !specs[id]) {
            return;
        }
        let chart;
        try {
            chart = createChart(node, specs[id]);
        } catch (e) {
            // Un spec inválido no debe tumbar el resto del tablero; se deja el hueco vacío.
            if (window.console && window.console.debug) {
                window.console.debug('cockpit-charts: no se pudo crear el gráfico "' + id + '"', e);
            }
            return;
        }
        handles[id] = chart;
        if (live && typeof live.onDispose === 'function') {
            live.onDispose(() => chart.dispose());
        }
        const bar = document.querySelector('[data-chart-toolbar="' + id + '"]');
        if (bar) {
            wireToolbar(bar, id, chart, store, labels);
        }
    });

    // Streaming en vivo (VZ-005): re-pide los specs y fusiona el dato nuevo en cada gráfico. Usa el
    // polling sin fugas de DismacLive (no se solapa, se detiene con la pestaña oculta, muere al salir).
    if (live && o.stream && o.stream.ms && typeof o.stream.fetch === 'function') {
        live.every(o.stream.ms, () => Promise.resolve(o.stream.fetch()).then((fresh) => {
            if (!fresh || typeof fresh !== 'object') {
                return;
            }
            Object.keys(fresh).forEach((id) => {
                store[id] = fresh[id];
                if (handles[id] && fresh[id]) {
                    handles[id].update(fresh[id]);
                }
            });
        }));
    }

    return handles;
}

/* Construye la barra de export (PNG + CSV) de un gráfico dentro de `bar` (VZ-006). */
function wireToolbar(bar, id, chart, store, labels) {
    bar.textContent = '';

    const csvBtn = button(labels.csv || 'CSV', () => {
        const csv = toCsv(store[id] || {});
        // BOM UTF-8 para que Excel abra bien los acentos; descarga como blob (sin servidor).
        const blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        triggerDownload(url, fileName(store[id], id, 'csv'));
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    const pngBtn = button(labels.png || 'PNG', () => {
        try {
            triggerDownload(chart.toPng({ pixelRatio: 2 }), fileName(store[id], id, 'png'));
        } catch (e) {
            if (window.console && window.console.debug) {
                window.console.debug('cockpit-charts: no se pudo exportar PNG', e);
            }
        }
    });

    bar.appendChild(csvBtn);
    bar.appendChild(pngBtn);
}

/* Botón de la barra con las clases de pastilla del cockpit (hereda el tema claro/oscuro del panel). */
function button(text, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'ck-pill';
    b.style.cssText = 'border:1px solid var(--ck-line,#333);cursor:pointer;font:inherit';
    b.textContent = text;
    b.setAttribute('aria-label', text);
    b.title = text;
    b.addEventListener('click', onClick);
    return b;
}

/* Dispara una descarga de navegador sin dependencias (data URL o blob URL). */
function triggerDownload(href, name) {
    const a = document.createElement('a');
    a.href = href;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
}

/* Nombre de archivo legible a partir del título del gráfico (nunca un UUID). */
function fileName(spec, id, ext) {
    const base = (spec && spec.title ? spec.title : id)
        .toString()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)/g, '');
    return 'distrack-' + (base || 'chart') + '.' + ext;
}
