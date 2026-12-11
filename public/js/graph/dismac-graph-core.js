/**
 * dismac-graph-core — Grafo force-directed propio, SELF-HOST (NET-001). CERO CDN, CERO librerías de grafos.
 * ─────────────────────────────────────────────────────────────────────────────────────────────────────
 * Módulo ESM agnóstico del dominio: dibuja nodos + aristas en un <canvas> 2D con una simulación de fuerzas
 * clásica (repulsión de Coulomb entre nodos + resortes de Hooke en las aristas + gravedad al centro +
 * amortiguación). Sin dependencias externas: solo Canvas2D y requestAnimationFrame.
 *
 * Por qué propio y no una lib: regla dura del proyecto (CERO CDN) y control total del estilo (grosor =
 * volumen, color = SLA) y de la accesibilidad (foco por teclado + resumen ARIA; la tabla equivalente la
 * pone el consumidor). La red logística tiene POCOS nodos, así que una repulsión O(n²) con tope de
 * iteraciones es más que suficiente y estable.
 *
 * API:
 *   import { createForceGraph } from './dismac-graph-core.js';
 *   const g = createForceGraph(canvas, { nodes, edges, theme, labels, onHover, onSelect, onCameraChange,
 *                                        reducedMotion });
 *   g.focus('CD-SCZ'); g.getCamera(); g.setCamera({...}); g.resize(); g.dispose();
 *
 *   nodes: [{ key, label?, name?, type?, status?, volume?, sla? }]
 *   edges: [{ from, to, volume?, sla?, corridor? }]   (from/to = node.key)
 *   theme: { bg, edge, text, muted, focus, sla: { good, warn, bad, unknown } }
 *   labels: { aria?: string }                          (resumen accesible del grafo)
 *
 * Interacción: arrastrar fondo = pan · rueda = zoom · arrastrar nodo = moverlo (lo fija) · clic = seleccionar
 * · hover = tooltip (vía onHover). Teclado: Tab enfoca el canvas; flechas = pan; +/− = zoom; [ y ] recorren
 * nodos; Enter selecciona el nodo enfocado.
 * ────────────────────────────────────────────────────────────────────────────────────────────────────
 */

'use strict';

const DEFAULT_THEME = {
    bg: '#0b1220',
    edge: '#64748b',
    text: '#e5e7eb',
    muted: '#94a3b8',
    focus: '#E2231A',
    sla: { good: '#16a34a', warn: '#d97706', bad: '#dc2626', unknown: '#64748b' },
};

/** Clampa un número a un rango. */
function clamp(value, min, max) {
    return value < min ? min : (value > max ? max : value);
}

/** Color SLA con respaldo a «unknown». */
function slaColor(theme, sla) {
    const map = theme.sla || DEFAULT_THEME.sla;
    return map[sla] || map.unknown || DEFAULT_THEME.sla.unknown;
}

/**
 * Crea el grafo. Devuelve un controlador; si no hay canvas, devuelve un stub inerte con dispose().
 */
export function createForceGraph(canvasOrContainer, opts) {
    opts = opts || {};
    const canvas = resolveCanvas(canvasOrContainer);
    if (!canvas) {
        return { dispose: function () {}, focus: function () {}, resize: function () {}, getCamera: function () { return null; }, setCamera: function () {}, settled: function () { return true; } };
    }

    const ctx = canvas.getContext('2d');
    const theme = Object.assign({}, DEFAULT_THEME, opts.theme || {});
    theme.sla = Object.assign({}, DEFAULT_THEME.sla, (opts.theme && opts.theme.sla) || {});
    const labels = opts.labels || {};
    const reducedMotion = !!opts.reducedMotion;

    // ─── Modelo ──────────────────────────────────────────────────────────────────────────────────────
    const rawNodes = Array.isArray(opts.nodes) ? opts.nodes : [];
    const rawEdges = Array.isArray(opts.edges) ? opts.edges : [];
    const byKey = {};
    const nodes = rawNodes.map(function (n, i) {
        const node = {
            key: String(n.key),
            label: String(n.label != null ? n.label : n.key),
            data: n,
            volume: Math.max(0, Number(n.volume) || 0),
            sla: n.sla || 'unknown',
            // Posición inicial en círculo: converge más rápido y evita el degenerado "todo en el origen".
            x: Math.cos((i / Math.max(1, rawNodes.length)) * Math.PI * 2) * 180,
            y: Math.sin((i / Math.max(1, rawNodes.length)) * Math.PI * 2) * 180,
            vx: 0, vy: 0, pinned: false,
        };
        byKey[node.key] = node;
        return node;
    });
    const edges = [];
    rawEdges.forEach(function (e) {
        const a = byKey[String(e.from)];
        const b = byKey[String(e.to)];
        if (a && b && a !== b) {
            edges.push({ a: a, b: b, volume: Math.max(0, Number(e.volume) || 0), sla: e.sla || 'unknown', data: e });
        }
    });

    // Escala de volumen → tamaño/grosor (raíz: suaviza outliers; a escala de millones no revienta).
    const maxNodeVol = nodes.reduce(function (m, n) { return Math.max(m, n.volume); }, 0);
    const maxEdgeVol = edges.reduce(function (m, e) { return Math.max(m, e.volume); }, 0);
    function nodeRadius(n) {
        const base = 7;
        if (maxNodeVol <= 0) { return base; }
        return base + 14 * Math.sqrt(n.volume / maxNodeVol);
    }
    function edgeWidth(e) {
        const base = 1;
        if (maxEdgeVol <= 0) { return base; }
        return base + 5 * Math.sqrt(e.volume / maxEdgeVol);
    }

    // ─── Cámara (zoom + centro de mundo) ─────────────────────────────────────────────────────────────
    const camera = { zoom: 1, cx: 0, cy: 0 };
    let cameraChangeCb = typeof opts.onCameraChange === 'function' ? opts.onCameraChange : null;
    let cameraDirty = false;
    function emitCamera() {
        if (cameraChangeCb) {
            cameraChangeCb({ zoom: camera.zoom, cx: camera.cx, cy: camera.cy });
        }
    }

    // ─── Dimensiones / DPR ───────────────────────────────────────────────────────────────────────────
    let width = 0, height = 0, dpr = 1;
    function measure() {
        const rect = canvas.getBoundingClientRect();
        width = Math.max(1, Math.round(rect.width));
        height = Math.max(1, Math.round(rect.height));
        dpr = clamp(window.devicePixelRatio || 1, 1, 2);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
    }

    // Mundo ↔ pantalla.
    function toScreen(wx, wy) {
        return { x: (wx - camera.cx) * camera.zoom + width / 2, y: (wy - camera.cy) * camera.zoom + height / 2 };
    }
    function toWorld(sx, sy) {
        return { x: (sx - width / 2) / camera.zoom + camera.cx, y: (sy - height / 2) / camera.zoom + camera.cy };
    }

    // ─── Simulación de fuerzas ───────────────────────────────────────────────────────────────────────
    const REPULSION = 9000;     // constante de Coulomb entre nodos
    const SPRING = 0.015;       // rigidez del resorte de las aristas
    const SPRING_LEN = 120;     // longitud natural de la arista
    const GRAVITY = 0.02;       // atracción al centro (evita que el grafo "vuele")
    const DAMPING = 0.82;       // amortiguación de velocidad por tick
    const MIN_ENERGY = 0.05;    // umbral de reposo

    function tick() {
        // Repulsión O(n²): red chica, estable y sin librerías.
        for (let i = 0; i < nodes.length; i++) {
            const a = nodes[i];
            for (let j = i + 1; j < nodes.length; j++) {
                const b = nodes[j];
                let dx = a.x - b.x, dy = a.y - b.y;
                let d2 = dx * dx + dy * dy;
                if (d2 < 0.01) { d2 = 0.01; dx = (Math.random() - 0.5); dy = (Math.random() - 0.5); }
                const force = REPULSION / d2;
                const dist = Math.sqrt(d2);
                const fx = (dx / dist) * force, fy = (dy / dist) * force;
                a.vx += fx; a.vy += fy; b.vx -= fx; b.vy -= fy;
            }
        }
        // Resortes de las aristas.
        edges.forEach(function (e) {
            const dx = e.b.x - e.a.x, dy = e.b.y - e.a.y;
            const dist = Math.sqrt(dx * dx + dy * dy) || 0.01;
            const f = SPRING * (dist - SPRING_LEN);
            const fx = (dx / dist) * f, fy = (dy / dist) * f;
            e.a.vx += fx; e.a.vy += fy; e.b.vx -= fx; e.b.vy -= fy;
        });
        // Gravedad + integración + amortiguación.
        let energy = 0;
        nodes.forEach(function (n) {
            n.vx -= n.x * GRAVITY;
            n.vy -= n.y * GRAVITY;
            if (n.pinned) { n.vx = 0; n.vy = 0; return; }
            n.vx *= DAMPING; n.vy *= DAMPING;
            n.x += n.vx; n.y += n.vy;
            energy += n.vx * n.vx + n.vy * n.vy;
        });
        return energy / Math.max(1, nodes.length);
    }

    // ─── Dibujo ──────────────────────────────────────────────────────────────────────────────────────
    let focusKey = null;     // nodo con foco de teclado
    let selectedKey = null;  // nodo seleccionado (clic/Enter)
    let hoverKey = null;

    function draw() {
        ctx.save();
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = theme.bg;
        ctx.fillRect(0, 0, width, height);

        // Aristas.
        edges.forEach(function (e) {
            const pa = toScreen(e.a.x, e.a.y), pb = toScreen(e.b.x, e.b.y);
            ctx.beginPath();
            ctx.moveTo(pa.x, pa.y);
            ctx.lineTo(pb.x, pb.y);
            ctx.lineWidth = edgeWidth(e);
            ctx.strokeStyle = slaColor(theme, e.sla);
            ctx.globalAlpha = 0.55;
            ctx.stroke();
            ctx.globalAlpha = 1;
        });

        // Nodos.
        nodes.forEach(function (n) {
            const p = toScreen(n.x, n.y);
            const r = nodeRadius(n);
            ctx.beginPath();
            ctx.arc(p.x, p.y, r, 0, Math.PI * 2);
            ctx.fillStyle = slaColor(theme, n.sla);
            ctx.fill();
            const isActive = n.key === selectedKey || n.key === hoverKey || n.key === focusKey;
            ctx.lineWidth = isActive ? 3 : 1.5;
            ctx.strokeStyle = isActive ? theme.focus : theme.bg;
            ctx.stroke();

            // Etiqueta (código legible, NUNCA UUID): si el grafo es chico o el nodo está activo o el zoom alto.
            if (nodes.length <= 40 || isActive || camera.zoom >= 1.1) {
                ctx.font = (isActive ? '600 ' : '') + '12px system-ui, sans-serif';
                ctx.fillStyle = isActive ? theme.text : theme.muted;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';
                ctx.fillText(n.label, p.x, p.y + r + 2);
            }
        });
        ctx.restore();
    }

    // ─── Bucle de render ─────────────────────────────────────────────────────────────────────────────
    let raf = 0, running = false, settled = false;

    function frame() {
        if (!running) { return; }
        const energy = tick();
        draw();
        if (cameraDirty) { emitCamera(); cameraDirty = false; }
        if (energy < MIN_ENERGY) {
            settled = true;
            running = false;     // en reposo: dejamos de simular (ahorra CPU). Se reanuda al interactuar.
            return;
        }
        raf = window.requestAnimationFrame(frame);
    }
    function kick() {
        settled = false;
        if (!running) { running = true; raf = window.requestAnimationFrame(frame); }
    }

    // ─── Interacción ─────────────────────────────────────────────────────────────────────────────────
    let dragNode = null, panning = false, lastPointer = null, pointerMoved = false;

    function nodeAt(sx, sy) {
        // De arriba hacia abajo: el último dibujado gana.
        for (let i = nodes.length - 1; i >= 0; i--) {
            const n = nodes[i];
            const p = toScreen(n.x, n.y);
            const r = nodeRadius(n) + 3;
            if ((sx - p.x) * (sx - p.x) + (sy - p.y) * (sy - p.y) <= r * r) { return n; }
        }
        return null;
    }
    function localXY(ev) {
        const rect = canvas.getBoundingClientRect();
        return { x: ev.clientX - rect.left, y: ev.clientY - rect.top };
    }

    function onPointerDown(ev) {
        canvas.setPointerCapture && canvas.setPointerCapture(ev.pointerId);
        const p = localXY(ev);
        lastPointer = p; pointerMoved = false;
        const hit = nodeAt(p.x, p.y);
        if (hit) { dragNode = hit; dragNode.pinned = true; } else { panning = true; }
        kick();
    }
    function onPointerMove(ev) {
        const p = localXY(ev);
        if (dragNode) {
            const w = toWorld(p.x, p.y);
            dragNode.x = w.x; dragNode.y = w.y; dragNode.vx = 0; dragNode.vy = 0;
            pointerMoved = true; kick();
        } else if (panning && lastPointer) {
            camera.cx -= (p.x - lastPointer.x) / camera.zoom;
            camera.cy -= (p.y - lastPointer.y) / camera.zoom;
            lastPointer = p; pointerMoved = true; cameraDirty = true; kick();
        } else {
            const hit = nodeAt(p.x, p.y);
            const key = hit ? hit.key : null;
            if (key !== hoverKey) {
                hoverKey = key;
                canvas.style.cursor = hit ? 'pointer' : 'grab';
                if (typeof opts.onHover === 'function') { opts.onHover(hit ? hit.data : null, p); }
                if (settled) { draw(); }
            }
        }
    }
    function onPointerUp(ev) {
        const p = localXY(ev);
        if (dragNode && !pointerMoved) {
            // Clic sin arrastre sobre un nodo = seleccionar.
            select(dragNode.key);
            dragNode.pinned = false;
        } else if (panning && !pointerMoved) {
            select(null); // clic en vacío deselecciona
        }
        if (dragNode) { dragNode.pinned = false; }
        dragNode = null; panning = false; lastPointer = null;
        canvas.releasePointerCapture && canvas.releasePointerCapture(ev.pointerId);
    }
    function onWheel(ev) {
        ev.preventDefault();
        const p = localXY(ev);
        const before = toWorld(p.x, p.y);
        const factor = Math.exp(-ev.deltaY * 0.0015);
        camera.zoom = clamp(camera.zoom * factor, 0.2, 6);
        const after = toWorld(p.x, p.y);
        // Mantener el punto bajo el cursor fijo al hacer zoom.
        camera.cx += before.x - after.x; camera.cy += before.y - after.y;
        cameraDirty = true; kick();
    }

    function select(key) {
        selectedKey = key;
        if (typeof opts.onSelect === 'function') { opts.onSelect(key ? (byKey[key] ? byKey[key].data : null) : null); }
        if (settled) { draw(); }
    }

    // Teclado (accesibilidad): el canvas es enfocable y navegable sin ratón.
    function onKeyDown(ev) {
        const step = 40 / camera.zoom;
        switch (ev.key) {
            case 'ArrowLeft': camera.cx -= step; cameraDirty = true; kick(); ev.preventDefault(); break;
            case 'ArrowRight': camera.cx += step; cameraDirty = true; kick(); ev.preventDefault(); break;
            case 'ArrowUp': camera.cy -= step; cameraDirty = true; kick(); ev.preventDefault(); break;
            case 'ArrowDown': camera.cy += step; cameraDirty = true; kick(); ev.preventDefault(); break;
            case '+': case '=': camera.zoom = clamp(camera.zoom * 1.2, 0.2, 6); cameraDirty = true; kick(); ev.preventDefault(); break;
            case '-': case '_': camera.zoom = clamp(camera.zoom / 1.2, 0.2, 6); cameraDirty = true; kick(); ev.preventDefault(); break;
            case '[': case ']': cycleFocus(ev.key === ']' ? 1 : -1); ev.preventDefault(); break;
            case 'Enter': case ' ': if (focusKey) { select(focusKey); } ev.preventDefault(); break;
            default: break;
        }
    }
    function cycleFocus(dir) {
        if (!nodes.length) { return; }
        let idx = focusKey ? nodes.findIndex(function (n) { return n.key === focusKey; }) : -1;
        idx = (idx + dir + nodes.length) % nodes.length;
        focusKey = nodes[idx].key;
        focusOn(focusKey);
    }
    function focusOn(key) {
        const n = byKey[key];
        if (!n) { return; }
        focusKey = key;
        camera.cx = n.x; camera.cy = n.y;
        cameraDirty = true;
        if (typeof opts.onHover === 'function') { opts.onHover(n.data, toScreen(n.x, n.y)); }
        kick();
    }

    canvas.addEventListener('pointerdown', onPointerDown);
    canvas.addEventListener('pointermove', onPointerMove);
    canvas.addEventListener('pointerup', onPointerUp);
    canvas.addEventListener('pointercancel', onPointerUp);
    canvas.addEventListener('wheel', onWheel, { passive: false });
    canvas.addEventListener('keydown', onKeyDown);

    // Accesibilidad base del elemento.
    canvas.setAttribute('tabindex', '0');
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', labels.aria
        || ('Network graph with ' + nodes.length + ' nodes and ' + edges.length + ' connections'));

    // ResizeObserver: recalcular al cambiar el tamaño del contenedor.
    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(function () { measure(); if (settled) { draw(); } else { kick(); } });
        ro.observe(canvas);
    }

    // ─── Arranque ────────────────────────────────────────────────────────────────────────────────────
    measure();
    if (reducedMotion) {
        // Sin animación (prefers-reduced-motion): corremos la simulación hasta asentarla y pintamos estático.
        for (let i = 0; i < 400 && tick() >= MIN_ENERGY; i++) { /* converge en silencio */ }
        settled = true; running = false; draw(); emitCamera();
    } else {
        kick();
    }

    // ─── Controlador público ─────────────────────────────────────────────────────────────────────────
    return {
        canvas: canvas,
        getCamera: function () { return { zoom: camera.zoom, cx: camera.cx, cy: camera.cy }; },
        setCamera: function (c) {
            if (!c) { return; }
            if (Number.isFinite(c.zoom)) { camera.zoom = clamp(c.zoom, 0.2, 6); }
            if (Number.isFinite(c.cx)) { camera.cx = c.cx; }
            if (Number.isFinite(c.cy)) { camera.cy = c.cy; }
            if (settled) { draw(); } else { kick(); }
        },
        focus: function (key) { focusOn(key); },
        select: function (key) { select(key); },
        onCameraChange: function (cb) { cameraChangeCb = typeof cb === 'function' ? cb : null; },
        resize: function () { measure(); if (settled) { draw(); } else { kick(); } },
        settled: function () { return settled; },
        dispose: function () {
            running = false;
            if (raf) { window.cancelAnimationFrame(raf); }
            if (ro) { ro.disconnect(); }
            canvas.removeEventListener('pointerdown', onPointerDown);
            canvas.removeEventListener('pointermove', onPointerMove);
            canvas.removeEventListener('pointerup', onPointerUp);
            canvas.removeEventListener('pointercancel', onPointerUp);
            canvas.removeEventListener('wheel', onWheel);
            canvas.removeEventListener('keydown', onKeyDown);
        },
    };
}

/** Resuelve un <canvas>: acepta el propio canvas, un id o un contenedor (al que se le crea el canvas). */
function resolveCanvas(target) {
    let el = typeof target === 'string' ? document.getElementById(target) : target;
    if (!el) { return null; }
    if (el.tagName && el.tagName.toLowerCase() === 'canvas') { return el; }
    // Contenedor: crear (o reusar) un canvas que lo llene.
    let canvas = el.querySelector('canvas[data-dismac-graph]');
    if (!canvas) {
        canvas = document.createElement('canvas');
        canvas.setAttribute('data-dismac-graph', '1');
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.display = 'block';
        el.appendChild(canvas);
    }
    return canvas;
}

export default { createForceGraph };
