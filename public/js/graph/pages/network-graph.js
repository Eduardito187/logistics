/**
 * network-graph.js — Página "Network graph" del admin (NET-001 + NET-003). Orquesta el grafo force-directed
 * de la red y el diagrama de flujo de estados sobre los núcleos self-host, con deep-links (EX-004) y export
 * a PNG (EX-001). CERO CDN. Idempotente por navegación SPA (DismacLive libera todo al salir).
 *
 * Los datos llegan serializados por el blade (isla #network-graph-data) y salen del QueryBus (CQRS): el
 * grafo de la red y el flujo de estados, ambos en forma primitiva. Las etiquetas visibles (inglés) también
 * las arma el blade vía __() (es.json EN→ES).
 */

import { createForceGraph } from '../dismac-graph-core.js';
import { createStateFlow } from '../dismac-state-flow.js';
import viewstate from '../../viewstate/dismac-viewstate.js';
import exporter from '../../export/dismac-export.js';

'use strict';

/**
 * Monta la página. Llamado desde el @script del blade (carga directa y tras cada navegación SPA).
 * @param {{graphContainerId: string, flowContainerId: string, data: object, component: object, labels: object}} opts
 */
export function initNetworkGraph(opts) {
    opts = opts || {};
    const data = opts.data || {};
    const labels = opts.labels || {};
    const graphEl = document.getElementById(opts.graphContainerId);
    const flowEl = document.getElementById(opts.flowContainerId);
    if (!graphEl && !flowEl) {
        return; // navegamos a otra página: nada que montar.
    }

    const live = window.DismacLive
        ? window.DismacLive.session({ el: graphEl || flowEl, component: opts.component })
        : { onDispose: function () {}, timeout: function (ms, fn) { return window.setTimeout(fn, ms); } };

    const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const theme = data.theme || {};
    const incoming = viewstate.parse();

    // ─── Grafo force-directed de la red ────────────────────────────────────────────────────────────
    let graph = null;
    if (graphEl) {
        const g = data.graph || {};
        graph = createForceGraph(graphEl, {
            nodes: Array.isArray(g.nodes) ? g.nodes : [],
            edges: Array.isArray(g.edges) ? g.edges : [],
            theme: theme.graph || theme,
            labels: { aria: labels.graphAria },
            reducedMotion: reducedMotion,
            onHover: function (node, pos) { renderTooltip(graphEl, node, pos, labels); },
            onSelect: function (node) {
                pushState({ n: node ? node.key : undefined });
            },
            onCameraChange: function (cam) {
                pushState({ cam: [cam.zoom, cam.cx, cam.cy] });
            },
        });
        live.onDispose(function () { graph.dispose(); });

        // Aplicar deep-link entrante: cámara y nodo enfocado.
        const cam = viewstate.decodeCamera(incoming.cam);
        if (cam.length >= 3) { graph.setCamera({ zoom: cam[0], cx: cam[1], cy: cam[2] }); }
        if (incoming.n) { graph.focus(incoming.n); }

        live.timeout(250, function () { graph.resize(); });
    }

    // ─── Diagrama de flujo de estados ──────────────────────────────────────────────────────────────
    let flow = null;
    if (flowEl) {
        const f = data.flow || {};
        const stateLabels = data.stateLabels || {};
        flow = createStateFlow(flowEl, {
            states: Array.isArray(f.states) ? f.states : [],
            transitions: Array.isArray(f.transitions) ? f.transitions : [],
            theme: theme.flow || theme,
            labels: { aria: labels.flowAria },
            reducedMotion: reducedMotion,
            labelFor: function (code) { return stateLabels[code] || humanize(code); },
            onSelect: function (state) { /* selección informativa; sin efecto de navegación por ahora. */ },
        });
        live.onDispose(function () { flow.dispose(); });
        live.timeout(250, function () { flow.resize(); });
    }

    // ─── Export a PNG (EX-001) ───────────────────────────────────────────────────────────────────────
    const onExportClick = function (ev) {
        const target = ev.target && ev.target.closest ? ev.target.closest('[data-dismac-export]') : null;
        if (!target) { return; }
        ev.preventDefault();
        const what = target.getAttribute('data-dismac-export');
        if (what === 'graph' && graph && graph.canvas) { exporter.exportCanvas(graph.canvas, 'dismac-network'); }
        if (what === 'states' && flow && flow.canvas) { exporter.exportCanvas(flow.canvas, 'dismac-state-flow'); }
    };
    document.addEventListener('click', onExportClick);
    live.onDispose(function () { document.removeEventListener('click', onExportClick); });

    // Botón "copiar deep-link" (EX-004).
    const onCopyClick = function (ev) {
        const target = ev.target && ev.target.closest ? ev.target.closest('[data-dismac-deeplink]') : null;
        if (!target) { return; }
        ev.preventDefault();
        const url = viewstate.toUrl(currentState());
        copyText(url, target, labels);
    };
    document.addEventListener('click', onCopyClick);
    live.onDispose(function () { document.removeEventListener('click', onCopyClick); });

    // ─── Estado de vista para los deep-links ─────────────────────────────────────────────────────────
    const state = { v: incoming.v || 'network', n: incoming.n, cam: incoming.cam };
    function currentState() {
        const out = { v: state.v };
        if (state.n) { out.n = state.n; }
        if (graph) { const c = graph.getCamera(); if (c) { out.cam = [c.zoom, c.cx, c.cy]; } }
        return out;
    }
    function pushState(patch) {
        if (patch.n !== undefined) { state.n = patch.n || undefined; }
        viewstate.pushToLocation(currentState());
    }
}

/** Humaniza un código de estado ("ON_THE_WAY" → "On the way") como respaldo si no hay etiqueta inyectada. */
function humanize(code) {
    return String(code).toLowerCase().replace(/_/g, ' ').replace(/^\w/, function (c) { return c.toUpperCase(); });
}

/** Tooltip flotante accesible del grafo (sin PII: código + tipo + estado + volumen + SLA). */
function renderTooltip(container, node, pos, labels) {
    let tip = container.querySelector('[data-dismac-tooltip]');
    if (!node) { if (tip) { tip.style.display = 'none'; } return; }
    if (!tip) {
        tip = document.createElement('div');
        tip.setAttribute('data-dismac-tooltip', '1');
        tip.setAttribute('role', 'status');
        tip.style.cssText = 'position:absolute;pointer-events:none;z-index:5;background:rgba(15,23,42,.95);'
            + 'color:#e5e7eb;border:1px solid #334155;border-radius:8px;padding:6px 9px;font:12px system-ui,'
            + 'sans-serif;max-width:240px;';
        if (getComputedStyle(container).position === 'static') { container.style.position = 'relative'; }
        container.appendChild(tip);
    }
    const esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    tip.innerHTML = '<strong>' + esc(node.label || node.key) + '</strong><br>'
        + esc(node.name || '') + '<br><span style="color:#94a3b8">'
        + esc(node.type || '') + ' · ' + (labels.sla || 'SLA') + ': ' + esc(node.sla || 'unknown')
        + ' · ' + (labels.volume || 'volume') + ': ' + esc(node.volume || 0) + '</span>';
    tip.style.display = 'block';
    tip.style.left = Math.round(pos.x + 12) + 'px';
    tip.style.top = Math.round(pos.y + 12) + 'px';
}

/** Copia texto al portapapeles con respaldo a execCommand; avisa en el propio botón. */
function copyText(text, button, labels) {
    const done = function () {
        const prev = button.textContent;
        button.textContent = labels.copied || 'Copied!';
        window.setTimeout(function () { button.textContent = prev; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () { legacyCopy(text, done); });
    } else {
        legacyCopy(text, done);
    }
}
function legacyCopy(text, done) {
    try {
        const ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select(); document.execCommand('copy');
        document.body.removeChild(ta); done();
    } catch (error) { /* noop */ }
}
