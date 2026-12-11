/**
 * small-multiples.js — Rejilla de mini-gráficos para comparar de un vistazo (VZ-008). CERO CDN.
 *
 * "Small multiples": muchos mini-charts del MISMO tipo, uno por dimensión (nodo, ciudad, chofer…),
 * en una grilla, compartiendo la MISMA escala de valor para que la comparación visual sea honesta.
 * No reimplementa nada: monta un `createChart` del núcleo por celda y, tras crearlos, iguala el eje
 * de valor de todas las instancias vía el escape hatch `getInstance()` (sin tocar el núcleo).
 *
 * Carga:
 *   import { createSmallMultiples } from '{{ asset('js/charts/small-multiples.js') }}';
 *   const grid = createSmallMultiples(el, {
 *       title: 'On-time rate by city',
 *       panels: [ { key:'lpz', label:'La Paz', spec:{...} }, { key:'scz', label:'Santa Cruz', spec:{...} } ],
 *       sharedScale: true,          // misma escala Y en todas (default true)
 *       minColumnWidth: 220,        // ancho mínimo de cada mini-chart (px); la grilla se adapta
 *       panelHeight: 150,           // alto de cada mini-chart (px)
 *       onSelect: (key, panel) => { ... },   // click/Enter en un panel (drill-down)
 *   });
 *   grid.dispose();
 *
 * Cada `spec` es un spec normalizado del núcleo (line/area/bar/stackedBar/combo). El título y la
 * leyenda por panel se ocultan (el `label` de la celda hace de título compacto) para no saturar.
 * Texto visible en inglés (lo pasa el llamador); comentarios en español.
 */

import { createChart } from './dismac-charts.js';
import { CHROME, resolveMode } from './dismac-chart-theme.js';

/**
 * Monta la rejilla de small multiples dentro de `el`. Devuelve un handle con el ciclo de vida del
 * conjunto (dispose de todos) y accesores por panel.
 */
export function createSmallMultiples(el, opts) {
    if (!el) {
        throw new Error('dismac-charts/small-multiples: a container element is required');
    }
    const o = opts || {};
    const panels = Array.isArray(o.panels) ? o.panels : [];
    const mode = resolveMode(o.theme || 'auto');
    const chrome = CHROME[mode];
    const sharedScale = o.sharedScale !== false; // default: escala compartida
    const minCol = o.minColumnWidth || 220;
    const panelH = o.panelHeight || 150;

    el.textContent = '';
    applyAria(el, o);

    // Título del conjunto (opcional), encima de la rejilla.
    if (o.title) {
        const h = document.createElement('div');
        h.textContent = o.title;
        h.style.cssText = 'font-weight:700;margin:0 0 .6rem;color:' + chrome.textPrimary + ';font-family:Barlow,system-ui,sans-serif;';
        el.appendChild(h);
    }

    const grid = document.createElement('div');
    grid.style.cssText = [
        'display:grid',
        'grid-template-columns:repeat(auto-fill, minmax(' + minCol + 'px, 1fr))',
        'gap:.75rem',
    ].join(';');
    el.appendChild(grid);

    const handles = {};
    const order = [];

    panels.forEach((panel) => {
        if (!panel || !panel.spec) {
            return;
        }
        const cell = buildCell(panel, chrome, panelH, mode, o.onSelect);
        grid.appendChild(cell.figure);
        let chart;
        try {
            // Mini-chart: sin título ni leyenda propios (el label de la celda hace de título).
            chart = createChart(cell.canvas, miniSpec(panel.spec, o.theme));
        } catch (e) {
            if (window.console && window.console.debug) {
                window.console.debug('small-multiples: panel "' + panel.key + '" failed', e);
            }
            return;
        }
        handles[panel.key] = chart;
        order.push(panel.key);
    });

    if (sharedScale) {
        applySharedScale(handles, order, panels);
    }

    return {
        /** Handle del núcleo de un panel (por si la página necesita update/export puntual). */
        panel(key) { return handles[key]; },
        /** Mapa completo id → handle. */
        panels() { return handles; },
        /** Recalcula y aplica la escala compartida (tras un update de datos en caliente). */
        rescale() { if (sharedScale) { applySharedScale(handles, order, panels); } },
        resize() { order.forEach((k) => handles[k] && handles[k].resize()); },
        dispose() {
            order.forEach((k) => { if (handles[k]) { handles[k].dispose(); } });
        },
    };
}

/* ───────────────────────────── Internos ───────────────────────────── */

/* Celda: título compacto (el label), contenedor del chart y accesibilidad de foco/clic. */
function buildCell(panel, chrome, panelH, mode, onSelect) {
    const figure = document.createElement('figure');
    figure.style.cssText = [
        'margin:0', 'padding:.5rem', 'border-radius:.5rem',
        'background:' + chrome.surface,
        'border:1px solid ' + (mode === 'dark' ? 'rgba(255,255,255,0.10)' : 'rgba(11,11,11,0.10)'),
    ].join(';');

    const cap = document.createElement('figcaption');
    cap.textContent = panel.label || panel.key || '';
    cap.style.cssText = 'font-size:.8rem;font-weight:600;margin:0 0 .3rem;color:' + chrome.textSecondary + ';font-family:Barlow,system-ui,sans-serif;';
    figure.appendChild(cap);

    const canvas = document.createElement('div');
    canvas.style.cssText = 'width:100%;height:' + panelH + 'px;';
    figure.appendChild(canvas);

    // Drill-down accesible: el panel es enfocable y responde a clic/Enter si hay handler.
    if (typeof onSelect === 'function') {
        figure.setAttribute('tabindex', '0');
        figure.setAttribute('role', 'button');
        figure.style.cursor = 'pointer';
        figure.setAttribute('aria-label', (panel.label || panel.key || 'Panel') + ' — open detail');
        const fire = () => onSelect(panel.key, panel);
        figure.addEventListener('click', fire);
        figure.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                fire();
            }
        });
    }
    return { figure, canvas };
}

/* Copia del spec sin título ni leyenda (compacto); conserva datos, tipo, unidades y tema. */
function miniSpec(spec, theme) {
    const out = JSON.parse(JSON.stringify(spec));
    delete out.title;
    delete out.subtitle;
    out.theme = theme || out.theme || 'auto';
    return out;
}

/*
 * Iguala el eje de valor de todos los paneles: calcula min/max global sobre las series y lo fija en
 * cada instancia con setOption (merge). Así todas las celdas comparten regla y la comparación visual
 * no engaña. Usa el escape hatch getInstance(); no toca el núcleo.
 */
function applySharedScale(handles, order, panels) {
    let gMin = Infinity;
    let gMax = -Infinity;
    panels.forEach((panel) => {
        (panel.spec.series || []).forEach((s) => {
            (s.data || []).forEach((v) => {
                const n = Number(v);
                if (!Number.isNaN(n)) {
                    if (n < gMin) { gMin = n; }
                    if (n > gMax) { gMax = n; }
                }
            });
        });
    });
    if (!Number.isFinite(gMin) || !Number.isFinite(gMax)) {
        return;
    }
    // Un respiro del 5% arriba; el piso baja a 0 salvo que todo sea negativo.
    const pad = (gMax - gMin) * 0.05 || Math.abs(gMax) * 0.05 || 1;
    const yMin = gMin >= 0 ? 0 : gMin - pad;
    const yMax = gMax + pad;
    order.forEach((key) => {
        const chart = handles[key];
        if (chart && typeof chart.getInstance === 'function') {
            chart.getInstance().setOption({ yAxis: { min: yMin, max: yMax } });
        }
    });
}

function applyAria(el, o) {
    el.setAttribute('role', 'group');
    el.setAttribute('aria-label', o.ariaLabel || o.title || 'Small multiples');
}
