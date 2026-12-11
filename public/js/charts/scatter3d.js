/**
 * scatter3d.js — Gráficos 3D analíticos (VZ-009), CERO CDN sobre el núcleo three self-host.
 *
 * Decisión de motor: NO usamos ECharts-GL (pesa ~1 MB extra, trae su propio build de three y su WebGL
 * aparte). Reutilizamos `public/js/three-core/dismac-three-core.js`, que YA está vendorizado (three
 * self-host) y nos da visor, instancing, GPU picking y perfil adaptativo. Dos vistas:
 *   - createScatter3D: dispersión 3D (p. ej. volumen × peso × margen), un cubo instanciado por punto,
 *     coloreado por categoría; picking para inspección.
 *   - createSurface3D: superficie (p. ej. demanda por hora × zona), malla de altura con color por
 *     magnitud (rampa secuencial azul de marca).
 *
 * TOLERANTE (QA-001): si no hay WebGL —o si three no resuelve—, ambas vistas caen a una tabla
 * accesible equivalente y NO lanzan. El contenedor nunca queda roto.
 *
 * Carga (el importmap de la vista resuelve "three" y "three/addons/..." self-host):
 *   import { createScatter3D, createSurface3D, supports3D } from '{{ asset('js/charts/scatter3d.js') }}';
 *
 * Texto visible en inglés (lo pasa el llamador); comentarios en español.
 */

import { createViewer, supportsWebGL } from '../three-core/dismac-three-core.js';
import { CATEGORICAL, SEQUENTIAL_BLUE, CHROME, resolveMode } from './dismac-chart-theme.js';

const SPAN = 10; // lado del cubo normalizado del mundo (metros); los datos se escalan a [0, SPAN].

/** ¿El navegador puede dibujar 3D? Espejo de `supportsWebGL` para que el consumidor decida el layout. */
export function supports3D() {
    return supportsWebGL();
}

/* ───────────────────────────── Dispersión 3D ───────────────────────────── */

/**
 * Dispersión 3D. Devuelve un handle { dispose, resize, toPng?, fallback }. `fallback` es true si se
 * dibujó la tabla en vez de la escena (sin WebGL).
 *
 * Spec:
 *   {
 *     title?, ariaLabel?, theme?: 'auto'|'light'|'dark',
 *     axes: { x:'Volume (m³)', y:'Weight (kg)', z:'Margin (%)' },
 *     points: [ { x, y, z, size?, category?, label? }, ... ],
 *     categories?: [ { name, color? }, ... ],   // orden = slots de la paleta validada
 *     onSelect?: (point, index) => void,
 *   }
 */
export function createScatter3D(container, spec) {
    requireEl(container);
    const s = spec || {};
    const mode = resolveMode(s.theme || 'auto');
    const points = Array.isArray(s.points) ? s.points : [];
    ensureRelative(container);
    container.textContent = '';
    applyAria(container, s, '3D scatter plot');

    // Tabla accesible SIEMPRE (equivalente del gráfico para lectores de pantalla).
    const table = buildScatterTable(s, points);
    container.appendChild(table);

    const viewer = safeViewer(container, mode);
    if (!viewer || !viewer.supported) {
        return fallbackHandle(container, table, viewer);
    }

    const THREE = viewer.THREE;
    const disposables = [];
    try {
        const palette = CATEGORICAL[mode];
        const cats = normalizeCategories(s.categories, points, palette);
        const ranges = axisRanges(points);

        // Un cubo por punto. El tamaño del cubo codifica `size` (3ª/4ª variable) si viene.
        const boxes = buildScatterBoxes(THREE, viewer, points, cats, ranges);
        disposables.push(() => boxes.dispose());

        drawAxes(THREE, viewer, s.axes || {}, mode);
        const legend = buildLegend(container, cats, mode);
        disposables.push(() => legend.remove());

        // Encuadre al cubo del mundo.
        const box = new THREE.Box3(new THREE.Vector3(0, 0, 0), new THREE.Vector3(SPAN, SPAN, SPAN));
        viewer.frameBox(box);

        // Picking → tooltip + callback de drill-down.
        const tip = buildTooltip(container, mode);
        disposables.push(() => tip.remove());
        viewer.onPick = (hit) => {
            if (!hit || hit.instanceId == null || !points[hit.instanceId]) {
                tip.style.display = 'none';
                return;
            }
            const p = points[hit.instanceId];
            tip.innerHTML = tooltipHtml(p, s.axes || {});
            tip.style.display = 'block';
            tip.style.left = (hit.x + 12) + 'px';
            tip.style.top = (hit.y + 12) + 'px';
            if (typeof s.onSelect === 'function') {
                s.onSelect(p, hit.instanceId);
            }
        };
    } catch (e) {
        // Cualquier fallo del render 3D → nos quedamos con la tabla accesible (tolerante).
        debug('scatter3d: 3D render failed, keeping table fallback', e);
        viewer.dispose();
        return fallbackHandle(container, table, null);
    }

    return {
        fallback: false,
        resize() { /* el visor ya observa el contenedor (ResizeObserver interno). */ },
        toPng() { return viewer.renderer ? viewer.renderer.domElement.toDataURL('image/png') : null; },
        dispose() {
            disposables.forEach((fn) => tryRun(fn));
            viewer.dispose();
            if (table.parentNode) { table.parentNode.removeChild(table); }
        },
    };
}

/* Construye los cubos instanciados (uno por punto), escalando datos a [0, SPAN] y color por categoría. */
function buildScatterBoxes(THREE, viewer, points, cats, ranges) {
    // Importamos la clase perezosamente desde el núcleo (ya cargado) vía el visor no la expone;
    // la creamos con three directo para no reimportar (instancing simple, 1 draw-call).
    const geometry = new THREE.BoxGeometry(1, 1, 1);
    const material = new THREE.MeshStandardMaterial({ roughness: 0.6, metalness: 0.0 });
    const mesh = new THREE.InstancedMesh(geometry, material, Math.max(1, points.length));
    mesh.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(Math.max(1, points.length) * 3), 3);

    const m = new THREE.Matrix4();
    const q = new THREE.Quaternion();
    const pos = new THREE.Vector3();
    const scl = new THREE.Vector3();
    const col = new THREE.Color();
    const sizes = points.map((p) => (p.size != null ? Number(p.size) : null)).filter((v) => v != null && !Number.isNaN(v));
    const sMin = sizes.length ? Math.min(...sizes) : 0;
    const sMax = sizes.length ? Math.max(...sizes) : 1;

    points.forEach((p, i) => {
        pos.set(
            norm(p.x, ranges.x) * SPAN,
            norm(p.y, ranges.y) * SPAN,
            norm(p.z, ranges.z) * SPAN,
        );
        // Lado del cubo: 0.25..0.75 m según `size`; fijo si no hay 4ª variable.
        const side = p.size != null && sMax > sMin
            ? 0.25 + ((Number(p.size) - sMin) / (sMax - sMin)) * 0.5
            : 0.35;
        scl.set(side, side, side);
        m.compose(pos, q.identity(), scl);
        mesh.setMatrixAt(i, m);
        const hex = cats.colorOf(p.category);
        col.set(hex);
        mesh.setColorAt(i, col);
    });
    mesh.instanceMatrix.needsUpdate = true;
    if (mesh.instanceColor) { mesh.instanceColor.needsUpdate = true; }
    mesh.computeBoundingSphere();

    viewer.add(mesh);
    viewer.addPickable(mesh, { count: points.length });

    return {
        mesh,
        dispose() {
            viewer.removePickable(mesh);
            viewer.remove(mesh);
            geometry.dispose();
            material.dispose();
        },
    };
}

/* ───────────────────────────── Superficie 3D ───────────────────────────── */

/**
 * Superficie 3D (demanda por hora × zona, etc.). Malla de altura con color por magnitud.
 *
 * Spec:
 *   {
 *     title?, ariaLabel?, theme?,
 *     xLabels: ['08h','10h', ...],   // columnas (eje X)
 *     yLabels: ['North','South', ...],  // filas (eje Z)
 *     values: [ [xIndex, yIndex, value], ... ],  // o grid[y][x]
 *     grid?: number[][],              // alternativa a `values`: filas × columnas
 *     valueLabel?: string,
 *   }
 */
export function createSurface3D(container, spec) {
    requireEl(container);
    const s = spec || {};
    const mode = resolveMode(s.theme || 'auto');
    const xs = s.xLabels || [];
    const ys = s.yLabels || [];
    const grid = toGrid(s, xs.length, ys.length);
    ensureRelative(container);
    container.textContent = '';
    applyAria(container, s, '3D surface');

    const table = buildSurfaceTable(s, grid);
    container.appendChild(table);

    const viewer = safeViewer(container, mode);
    if (!viewer || !viewer.supported) {
        return fallbackHandle(container, table, viewer);
    }

    const THREE = viewer.THREE;
    const disposables = [];
    try {
        const surface = buildSurfaceMesh(THREE, viewer, grid, xs.length, ys.length);
        disposables.push(() => surface.dispose());
        drawAxes(THREE, viewer, { x: xs.length ? (s.xLabel || 'X') : '', y: s.valueLabel || 'Value', z: ys.length ? (s.yLabel || 'Y') : '' }, mode);
        const box = new THREE.Box3(new THREE.Vector3(0, 0, 0), new THREE.Vector3(SPAN, SPAN, SPAN));
        viewer.frameBox(box);
    } catch (e) {
        debug('surface3d: 3D render failed, keeping table fallback', e);
        viewer.dispose();
        return fallbackHandle(container, table, null);
    }

    return {
        fallback: false,
        resize() { /* ResizeObserver interno del visor. */ },
        toPng() { return viewer.renderer ? viewer.renderer.domElement.toDataURL('image/png') : null; },
        dispose() {
            disposables.forEach((fn) => tryRun(fn));
            viewer.dispose();
            if (table.parentNode) { table.parentNode.removeChild(table); }
        },
    };
}

/* Malla de superficie: una rejilla cols×rows; altura Y = valor normalizado; color por rampa azul. */
function buildSurfaceMesh(THREE, viewer, grid, cols, rows) {
    const flat = [];
    grid.forEach((row) => row.forEach((v) => { if (v != null && !Number.isNaN(Number(v))) { flat.push(Number(v)); } }));
    const vMin = flat.length ? Math.min(...flat) : 0;
    const vMax = flat.length ? Math.max(...flat) : 1;

    const geo = new THREE.BufferGeometry();
    const positions = [];
    const colors = [];
    const col = new THREE.Color();
    const dx = cols > 1 ? SPAN / (cols - 1) : 0;
    const dz = rows > 1 ? SPAN / (rows - 1) : 0;

    for (let y = 0; y < rows; y++) {
        for (let x = 0; x < cols; x++) {
            const v = Number(grid[y] && grid[y][x]) || 0;
            const h = vMax > vMin ? (v - vMin) / (vMax - vMin) : 0;
            positions.push(x * dx, h * SPAN, y * dz);
            col.set(rampColor(h));
            colors.push(col.r, col.g, col.b);
        }
    }

    const indices = [];
    for (let y = 0; y < rows - 1; y++) {
        for (let x = 0; x < cols - 1; x++) {
            const a = y * cols + x;
            const b = a + 1;
            const c = a + cols;
            const d = c + 1;
            indices.push(a, c, b, b, c, d);
        }
    }

    geo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    geo.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));
    geo.setIndex(indices);
    geo.computeVertexNormals();

    const mat = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.8, side: THREE.DoubleSide });
    const mesh = new THREE.Mesh(geo, mat);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    viewer.add(mesh);

    return {
        mesh,
        dispose() {
            viewer.remove(mesh);
            geo.dispose();
            mat.dispose();
        },
    };
}

/* ───────────────────────────── Ejes + overlays ───────────────────────────── */

/* Dibuja tres ejes desde el origen y rotula cada uno con una etiqueta HTML fija en las esquinas. */
function drawAxes(THREE, viewer, axes, mode) {
    const c = CHROME[mode];
    const axisColor = new THREE.Color(c.axis);
    const mk = (to) => {
        const g = new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(0, 0, 0), to]);
        const line = new THREE.Line(g, new THREE.LineBasicMaterial({ color: axisColor }));
        viewer.add(line);
    };
    mk(new THREE.Vector3(SPAN, 0, 0));
    mk(new THREE.Vector3(0, SPAN, 0));
    mk(new THREE.Vector3(0, 0, SPAN));
    // Etiquetas de eje: overlay HTML estático (nombres), legible y sin coste de sprites 3D.
    const labels = document.createElement('div');
    labels.style.cssText = 'position:absolute;left:.5rem;bottom:.5rem;font:12px Barlow,system-ui,sans-serif;color:' + c.textSecondary + ';pointer-events:none;';
    labels.innerHTML =
        'X: ' + escapeHtml(axes.x || 'X') + ' &nbsp; · &nbsp; Y: ' + escapeHtml(axes.y || 'Y') +
        ' &nbsp; · &nbsp; Z: ' + escapeHtml(axes.z || 'Z');
    viewer.renderer.domElement.parentNode.appendChild(labels);
}

/* Leyenda de categorías (HTML, no 3D) con el swatch de color de cada clase. */
function buildLegend(container, cats, mode) {
    const c = CHROME[mode];
    const box = document.createElement('div');
    box.style.cssText = 'position:absolute;right:.5rem;top:.5rem;display:flex;flex-direction:column;gap:.2rem;font:12px Barlow,system-ui,sans-serif;color:' + c.textSecondary + ';background:' + c.surface + 'cc;padding:.4rem .5rem;border-radius:.4rem;';
    cats.list.forEach((cat) => {
        const row = document.createElement('div');
        row.style.cssText = 'display:flex;align-items:center;gap:.4rem;';
        const sw = document.createElement('span');
        sw.style.cssText = 'width:10px;height:10px;border-radius:2px;display:inline-block;background:' + cat.color + ';';
        const label = document.createElement('span');
        label.textContent = cat.name;
        row.appendChild(sw);
        row.appendChild(label);
        box.appendChild(row);
    });
    container.appendChild(box);
    return box;
}

/* Tooltip flotante de inspección (picking). */
function buildTooltip(container, mode) {
    const c = CHROME[mode];
    const tip = document.createElement('div');
    tip.style.cssText = 'position:absolute;display:none;pointer-events:none;z-index:5;font:12px Barlow,system-ui,sans-serif;background:' + c.surface + ';color:' + c.textPrimary + ';border:1px solid ' + c.gridline + ';border-radius:.4rem;padding:.35rem .5rem;';
    container.appendChild(tip);
    return tip;
}

function tooltipHtml(p, axes) {
    const parts = [];
    if (p.label) { parts.push('<strong>' + escapeHtml(String(p.label)) + '</strong>'); }
    parts.push(escapeHtml(axes.x || 'X') + ': ' + fmt(p.x));
    parts.push(escapeHtml(axes.y || 'Y') + ': ' + fmt(p.y));
    parts.push(escapeHtml(axes.z || 'Z') + ': ' + fmt(p.z));
    if (p.size != null) { parts.push('Size: ' + fmt(p.size)); }
    return parts.join('<br>');
}

/* ───────────────────────────── Tablas accesibles ───────────────────────────── */

function buildScatterTable(spec, points) {
    const wrap = srWrap();
    const table = document.createElement('table');
    appendCaption(table, spec, '3D scatter plot');
    const axes = spec.axes || {};
    table.appendChild(headerRow([
        'Point', axes.x || 'X', axes.y || 'Y', axes.z || 'Z', 'Size', 'Category',
    ]));
    const tbody = document.createElement('tbody');
    points.forEach((p, i) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = p.label != null ? String(p.label) : '#' + (i + 1);
        tr.appendChild(th);
        [p.x, p.y, p.z, p.size != null ? p.size : '', p.category != null ? p.category : '']
            .forEach((v) => {
                const td = document.createElement('td');
                td.textContent = v === '' || v == null ? '' : String(v);
                tr.appendChild(td);
            });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
    return wrap;
}

function buildSurfaceTable(spec, grid) {
    const wrap = srWrap();
    const table = document.createElement('table');
    appendCaption(table, spec, '3D surface');
    const xs = spec.xLabels || [];
    const ys = spec.yLabels || [];
    table.appendChild(headerRow(['', ...xs]));
    const tbody = document.createElement('tbody');
    ys.forEach((yLabel, y) => {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = String(yLabel);
        tr.appendChild(th);
        xs.forEach((_, x) => {
            const td = document.createElement('td');
            const v = grid[y] && grid[y][x];
            td.textContent = v != null ? String(v) : '';
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
    return wrap;
}

/* ───────────────────────────── Helpers ───────────────────────────── */

/* Crea el visor con un contenedor propio (canvas), tolerante: nunca lanza al consumidor. */
function safeViewer(container, mode) {
    try {
        const stage = document.createElement('div');
        stage.style.cssText = 'position:absolute;inset:0;';
        container.appendChild(stage);
        return createViewer(stage, { background: CHROME[mode].page, keyboard: true });
    } catch (e) {
        debug('scatter3d: viewer creation failed', e);
        return null;
    }
}

/* Handle de respaldo cuando no hay 3D: solo la tabla visible + dispose idempotente. */
function fallbackHandle(container, table, viewer) {
    // La tabla, que normalmente está clip-oculta, se muestra como vista alternativa real.
    if (table && table.firstChild) {
        table.style.cssText = 'display:block;overflow:auto;max-height:100%;';
        table.classList.add('dismac-chart-fallback');
    }
    const note = document.createElement('p');
    note.textContent = '3D view is not available on this device; showing the data table instead.';
    note.style.cssText = 'margin:.25rem 0;font:12px Barlow,system-ui,sans-serif;opacity:.75;';
    container.insertBefore(note, container.firstChild);
    return {
        fallback: true,
        resize() {},
        toPng() { return null; },
        dispose() {
            if (viewer && typeof viewer.dispose === 'function') { viewer.dispose(); }
            container.textContent = '';
        },
    };
}

/* Normaliza/asigna colores de categoría desde la paleta validada (orden = slots CVD-safe). */
function normalizeCategories(declared, points, palette) {
    const map = {};
    const list = [];
    const add = (name, color) => {
        if (map[name] != null) { return; }
        const hex = color || palette[list.length % palette.length];
        map[name] = hex;
        list.push({ name, color: hex });
    };
    (declared || []).forEach((c) => add(c.name, c.color));
    points.forEach((p) => { if (p.category != null) { add(String(p.category)); } });
    if (!list.length) {
        add('All', palette[0]);
    }
    return {
        list,
        colorOf(name) {
            if (name == null) { return list[0].color; }
            return map[String(name)] || list[0].color;
        },
    };
}

/* Rango [min,max] por eje sobre los puntos (para normalizar a [0,1]). */
function axisRanges(points) {
    const r = { x: [Infinity, -Infinity], y: [Infinity, -Infinity], z: [Infinity, -Infinity] };
    points.forEach((p) => {
        ['x', 'y', 'z'].forEach((k) => {
            const v = Number(p[k]);
            if (!Number.isNaN(v)) {
                if (v < r[k][0]) { r[k][0] = v; }
                if (v > r[k][1]) { r[k][1] = v; }
            }
        });
    });
    ['x', 'y', 'z'].forEach((k) => {
        if (!Number.isFinite(r[k][0])) { r[k] = [0, 1]; }
    });
    return r;
}

function norm(v, range) {
    const n = Number(v);
    if (Number.isNaN(n) || range[1] === range[0]) { return 0.5; }
    return (n - range[0]) / (range[1] - range[0]);
}

/* Normaliza `values`/`grid` del spec a una matriz grid[y][x]. */
function toGrid(spec, cols, rows) {
    if (Array.isArray(spec.grid)) {
        return spec.grid;
    }
    const grid = [];
    for (let y = 0; y < rows; y++) {
        grid.push(new Array(cols).fill(0));
    }
    (spec.values || []).forEach((c) => {
        const x = c[0];
        const y = c[1];
        if (grid[y] && x >= 0 && x < cols) { grid[y][x] = c[2]; }
    });
    return grid;
}

/* Color de la rampa secuencial azul para una fracción 0..1. */
function rampColor(h) {
    const idx = Math.max(0, Math.min(SEQUENTIAL_BLUE.length - 1, Math.round(h * (SEQUENTIAL_BLUE.length - 1))));
    return SEQUENTIAL_BLUE[idx];
}

function requireEl(el) {
    if (!el) {
        throw new Error('dismac-charts/scatter3d: a container element is required');
    }
}

function ensureRelative(el) {
    const pos = (window.getComputedStyle ? window.getComputedStyle(el).position : el.style.position);
    if (pos === 'static' || !pos) {
        el.style.position = 'relative';
    }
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

function appendCaption(table, spec, fallback) {
    const caption = document.createElement('caption');
    caption.textContent = spec.title || fallback || 'Chart';
    table.appendChild(caption);
}

function headerRow(cells) {
    const thead = document.createElement('thead');
    const tr = document.createElement('tr');
    cells.forEach((cell) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.textContent = cell;
        tr.appendChild(th);
    });
    thead.appendChild(tr);
    return thead;
}

function fmt(v) {
    const n = Number(v);
    if (Number.isNaN(n)) { return '—'; }
    return Number.isInteger(n) ? n.toLocaleString('en-US') : n.toFixed(1);
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"]/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]));
}

function tryRun(fn) {
    try { fn(); } catch (e) { debug('scatter3d: dispose step failed', e); }
}

function debug(msg, e) {
    if (window.console && window.console.debug) {
        window.console.debug(msg, e);
    }
}
