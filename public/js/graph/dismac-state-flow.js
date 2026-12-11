/**
 * dismac-state-flow — Diagrama de FLUJO DE ESTADOS, SELF-HOST (NET-003). CERO CDN, CERO librerías.
 * ─────────────────────────────────────────────────────────────────────────────────────────────────────
 * Dibuja la máquina de estados del seguimiento (y, el día que exista el dato, la de aduanas) como un grafo
 * dirigido en capas sobre <canvas> 2D, con el CONTEO VIVO por estado y resaltando el cuello de botella
 * (el estado NO terminal con más envíos acumulados: "dónde se atasca el flujo").
 *
 * Layout en capas (longest-path relajado y acotado, tolerante a ciclos como Fallido↔En camino): el estado
 * inicial va a la izquierda y el flujo avanza a la derecha. Las transiciones "hacia atrás" (reintentos,
 * devoluciones) se dibujan con una curva tenue para no ensuciar la lectura.
 *
 * API:
 *   import { createStateFlow } from './dismac-state-flow.js';
 *   const d = createStateFlow(canvas, { states, transitions, theme, labelFor, labels, onSelect, reducedMotion });
 *   d.resize(); d.select('ON_THE_WAY'); d.dispose();
 *
 *   states:      [{ code, count, initial, terminal }]
 *   transitions: [{ from, to }]
 *   labelFor(code) -> string   (etiqueta visible en INGLÉS; la traduce es.json EN→ES en la página)
 * ────────────────────────────────────────────────────────────────────────────────────────────────────
 */

'use strict';

const DEFAULT_THEME = {
    bg: '#0b1220',
    node: '#1e293b',
    nodeStroke: '#475569',
    text: '#e5e7eb',
    muted: '#94a3b8',
    edge: '#475569',
    edgeBack: '#334155',
    initial: '#2563eb',
    terminal: '#64748b',
    bottleneck: '#E2231A',
};

function clamp(v, min, max) { return v < min ? min : (v > max ? max : v); }

/**
 * Crea el diagrama. Si no hay canvas, devuelve un stub inerte con dispose().
 */
export function createStateFlow(canvasOrContainer, opts) {
    opts = opts || {};
    const canvas = resolveCanvas(canvasOrContainer);
    if (!canvas) {
        return { dispose: function () {}, resize: function () {}, select: function () {} };
    }

    const ctx = canvas.getContext('2d');
    const theme = Object.assign({}, DEFAULT_THEME, opts.theme || {});
    const labels = opts.labels || {};
    const labelFor = typeof opts.labelFor === 'function' ? opts.labelFor : function (code) { return code; };

    const states = (Array.isArray(opts.states) ? opts.states : []).map(function (s) {
        return { code: String(s.code), count: Math.max(0, Number(s.count) || 0), initial: !!s.initial, terminal: !!s.terminal };
    });
    const byCode = {};
    states.forEach(function (s) { byCode[s.code] = s; });
    const transitions = (Array.isArray(opts.transitions) ? opts.transitions : []).filter(function (t) {
        return byCode[String(t.from)] && byCode[String(t.to)] && t.from !== t.to;
    }).map(function (t) { return { from: String(t.from), to: String(t.to) }; });

    // Cuello de botella: estado NO terminal con mayor conteo (>0).
    let bottleneck = null, maxCount = 0;
    states.forEach(function (s) {
        if (!s.terminal && !s.initial && s.count > maxCount) { maxCount = s.count; bottleneck = s.code; }
    });

    // ─── Layout en capas (longest-path relajado y acotado) ───────────────────────────────────────────
    const layer = {};
    // Todos arrancan en la capa 0; la relajación de abajo empuja cada estado a su capa por longest-path.
    states.forEach(function (s) { layer[s.code] = 0; });
    const passes = Math.max(1, states.length);
    for (let p = 0; p < passes; p++) {
        transitions.forEach(function (t) {
            if (layer[t.to] < layer[t.from] + 1) { layer[t.to] = layer[t.from] + 1; }
        });
    }
    const maxLayer = states.reduce(function (m, s) { return Math.max(m, clamp(layer[s.code], 0, states.length)); }, 0);
    states.forEach(function (s) { s.layer = clamp(layer[s.code], 0, maxLayer); });

    // Agrupar por capa y asignar fila dentro de cada capa.
    const columns = {};
    states.forEach(function (s) { (columns[s.layer] = columns[s.layer] || []).push(s); });

    // ─── Dimensiones / DPR ───────────────────────────────────────────────────────────────────────────
    const NODE_W = 150, NODE_H = 54, GAP_X = 70, GAP_Y = 22, PAD = 24;
    let width = 0, height = 0, dpr = 1;

    function layoutPositions() {
        const colCount = maxLayer + 1;
        const colWidth = NODE_W + GAP_X;
        states.forEach(function (s) { s.x = PAD + s.layer * colWidth; });
        // Centrar verticalmente cada columna respecto a la más alta.
        let tallest = 0;
        Object.keys(columns).forEach(function (k) { tallest = Math.max(tallest, columns[k].length); });
        const fullH = tallest * NODE_H + (tallest - 1) * GAP_Y;
        Object.keys(columns).forEach(function (k) {
            const col = columns[k];
            const colH = col.length * NODE_H + (col.length - 1) * GAP_Y;
            const startY = PAD + (fullH - colH) / 2;
            col.forEach(function (s, i) { s.y = startY + i * (NODE_H + GAP_Y); });
        });
        // Tamaño intrínseco del diagrama (para el scroll del contenedor si hace falta).
        return { w: PAD * 2 + colCount * NODE_W + (colCount - 1) * GAP_X, h: PAD * 2 + fullH };
    }

    const intrinsic = layoutPositions();

    function measure() {
        const rect = canvas.getBoundingClientRect();
        width = Math.max(1, Math.round(rect.width));
        height = Math.max(1, Math.round(rect.height));
        dpr = clamp(window.devicePixelRatio || 1, 1, 2);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
    }

    // Escala para encajar el diagrama completo en el viewport (fit-to-content, sin pan).
    function fitScale() {
        return Math.min(1, (width - 8) / intrinsic.w, (height - 8) / intrinsic.h) || 1;
    }

    let selected = null, hover = null;

    function roundRect(x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function strokeOf(s) {
        if (s.code === bottleneck) { return theme.bottleneck; }
        if (s.initial) { return theme.initial; }
        if (s.terminal) { return theme.terminal; }
        return theme.nodeStroke;
    }

    function draw() {
        const scale = fitScale();
        // Centrar el contenido escalado.
        const offX = (width - intrinsic.w * scale) / 2;
        const offY = (height - intrinsic.h * scale) / 2;

        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = theme.bg;
        ctx.fillRect(0, 0, width, height);
        ctx.save();
        ctx.translate(offX, offY);
        ctx.scale(scale, scale);

        // Aristas (transiciones). Hacia adelante = sólidas; hacia atrás = tenues.
        transitions.forEach(function (t) {
            const a = byCode[t.from], b = byCode[t.to];
            const forward = b.layer > a.layer;
            const ax = a.x + NODE_W, ay = a.y + NODE_H / 2;
            const bx = b.x, by = b.y + NODE_H / 2;
            // Si va hacia atrás o a la misma capa, salimos por abajo y entramos por abajo.
            ctx.beginPath();
            if (forward) {
                const mx = (ax + bx) / 2;
                ctx.moveTo(ax, ay);
                ctx.bezierCurveTo(mx, ay, mx, by, bx, by);
                ctx.strokeStyle = theme.edge; ctx.globalAlpha = 0.7; ctx.lineWidth = 1.5;
            } else {
                const ax2 = a.x + NODE_W / 2, ay2 = a.y + NODE_H;
                const bx2 = b.x + NODE_W / 2, by2 = b.y + NODE_H;
                const dip = Math.max(ay2, by2) + 28;
                ctx.moveTo(ax2, ay2);
                ctx.bezierCurveTo(ax2, dip, bx2, dip, bx2, by2);
                ctx.strokeStyle = theme.edgeBack; ctx.globalAlpha = 0.5; ctx.lineWidth = 1;
            }
            ctx.stroke();
            ctx.globalAlpha = 1;
            // Punta de flecha en el destino.
            drawArrow(forward ? bx : b.x + NODE_W / 2, forward ? by : b.y + NODE_H, forward ? 'left' : 'up',
                forward ? theme.edge : theme.edgeBack);
        });

        // Nodos (estados).
        states.forEach(function (s) {
            const active = s.code === selected || s.code === hover;
            roundRect(s.x, s.y, NODE_W, NODE_H, 10);
            ctx.fillStyle = theme.node;
            ctx.fill();
            ctx.lineWidth = active ? 3 : 2;
            ctx.strokeStyle = active ? theme.bottleneck : strokeOf(s);
            ctx.stroke();

            // Etiqueta en inglés + conteo grande.
            ctx.fillStyle = theme.text;
            ctx.font = '600 13px system-ui, sans-serif';
            ctx.textAlign = 'left'; ctx.textBaseline = 'top';
            ctx.fillText(ellipsize(labelFor(s.code), 20), s.x + 12, s.y + 9);

            ctx.fillStyle = theme.muted;
            ctx.font = '11px system-ui, sans-serif';
            const tag = s.initial ? 'start' : (s.terminal ? 'final' : (s.code === bottleneck ? 'bottleneck' : ''));
            if (tag) { ctx.fillText(tag, s.x + 12, s.y + NODE_H - 16); }

            ctx.fillStyle = s.code === bottleneck ? theme.bottleneck : theme.text;
            ctx.font = '700 18px system-ui, sans-serif';
            ctx.textAlign = 'right';
            ctx.fillText(String(s.count), s.x + NODE_W - 12, s.y + NODE_H - 26);
        });

        ctx.restore();
        lastTransform = { scale: scale, offX: offX, offY: offY };
    }

    function drawArrow(x, y, dir, color) {
        ctx.fillStyle = color;
        ctx.beginPath();
        if (dir === 'left') { ctx.moveTo(x, y); ctx.lineTo(x - 8, y - 4); ctx.lineTo(x - 8, y + 4); }
        else { ctx.moveTo(x, y); ctx.lineTo(x - 4, y + 8); ctx.lineTo(x + 4, y + 8); }
        ctx.closePath();
        ctx.fill();
    }

    function ellipsize(text, max) {
        text = String(text);
        return text.length > max ? text.slice(0, max - 1) + '…' : text;
    }

    let lastTransform = { scale: 1, offX: 0, offY: 0 };

    function stateAt(sx, sy) {
        const t = lastTransform;
        const wx = (sx - t.offX) / t.scale, wy = (sy - t.offY) / t.scale;
        for (let i = 0; i < states.length; i++) {
            const s = states[i];
            if (wx >= s.x && wx <= s.x + NODE_W && wy >= s.y && wy <= s.y + NODE_H) { return s; }
        }
        return null;
    }
    function localXY(ev) {
        const rect = canvas.getBoundingClientRect();
        return { x: ev.clientX - rect.left, y: ev.clientY - rect.top };
    }
    function onMove(ev) {
        const p = localXY(ev);
        const s = stateAt(p.x, p.y);
        const code = s ? s.code : null;
        if (code !== hover) { hover = code; canvas.style.cursor = s ? 'pointer' : 'default'; draw(); }
    }
    function onClick(ev) {
        const p = localXY(ev);
        const s = stateAt(p.x, p.y);
        selected = s ? s.code : null;
        if (typeof opts.onSelect === 'function') { opts.onSelect(s || null); }
        draw();
    }

    canvas.addEventListener('pointermove', onMove);
    canvas.addEventListener('click', onClick);
    canvas.setAttribute('tabindex', '0');
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', labels.aria
        || ('Tracking state flow with ' + states.length + ' states' + (bottleneck ? '; bottleneck at ' + labelFor(bottleneck) : '')));

    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(function () { measure(); draw(); });
        ro.observe(canvas);
    }

    measure();
    draw();

    return {
        canvas: canvas,
        resize: function () { measure(); draw(); },
        select: function (code) { selected = byCode[code] ? code : null; draw(); },
        dispose: function () {
            if (ro) { ro.disconnect(); }
            canvas.removeEventListener('pointermove', onMove);
            canvas.removeEventListener('click', onClick);
        },
    };
}

function resolveCanvas(target) {
    let el = typeof target === 'string' ? document.getElementById(target) : target;
    if (!el) { return null; }
    if (el.tagName && el.tagName.toLowerCase() === 'canvas') { return el; }
    let canvas = el.querySelector('canvas[data-dismac-stateflow]');
    if (!canvas) {
        canvas = document.createElement('canvas');
        canvas.setAttribute('data-dismac-stateflow', '1');
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.display = 'block';
        el.appendChild(canvas);
    }
    return canvas;
}

export default { createStateFlow };
