/**
 * composable-dashboard.js — Dashboards componibles (VZ-010), CERO CDN.
 *
 * El usuario arma su tablero: agrega widgets desde un catálogo, los reordena (arrastrar/soltar O con
 * teclado), cambia su ancho y guarda el layout POR ROL. Este módulo es AGNÓSTICO del contenido: no
 * sabe de charts; el llamador pasa un `render(widgetId, el)` que monta lo que quiera (un `createChart`,
 * un KPI tile, un mapa…) y, opcionalmente, devuelve una función de limpieza.
 *
 * Persistencia: por defecto en `localStorage` (clave por rol). Para persistir en el servidor, el
 * llamador pasa `persistence = { load(), save(layout) }` (load puede ser async); el endpoint sugerido
 * está documentado en el reporte del agente (GET/PUT /app/dashboards/{role}/layout). No cablea red.
 *
 * Accesibilidad: el drag-drop NO es accesible por sí solo, así que cada widget trae botones "move up/
 * down", "resize" y "remove" operables por teclado; el tablero es una lista semántica.
 *
 * Carga:
 *   import { createDashboard } from '{{ asset('js/charts/composable-dashboard.js') }}';
 *   const board = createDashboard(el, {
 *       roleKey: 'dispatcher',
 *       catalog: [ { id:'deliveries', title:'Deliveries', span:6 }, { id:'otif', title:'OTIF', span:6 } ],
 *       render: (id, host) => mountChartFor(id, host),   // devuelve cleanup opcional
 *       labels: { palette:'Add widget', up:'Move up', down:'Move down', wider:'Resize', remove:'Remove', reset:'Reset layout', empty:'Your dashboard is empty. Add a widget to start.' },
 *   });
 *   board.dispose();
 *
 * Texto visible en inglés (lo pasa el llamador vía `labels`); comentarios en español.
 */

const COLUMNS = 12;             // rejilla de 12 columnas (spans válidos: 3, 4, 6, 12)
const SPANS = [3, 4, 6, 12];    // ciclo de anchos al pulsar "resize"
const STORE_PREFIX = 'distrack:dashboard:';

/**
 * Crea el tablero componible dentro de `el`. Devuelve un handle con el ciclo de vida y utilidades.
 */
export function createDashboard(el, opts) {
    if (!el) {
        throw new Error('dismac-charts/composable-dashboard: a container element is required');
    }
    const o = opts || {};
    const catalog = Array.isArray(o.catalog) ? o.catalog : [];
    const labels = o.labels || {};
    const render = typeof o.render === 'function' ? o.render : () => {};
    const persistence = o.persistence || localStoragePersistence(storeKey(o));
    const defaults = o.defaultLayout || catalog.map((w) => ({ widget: w.id, span: w.span || 6 }));

    const byId = {};
    catalog.forEach((w) => { byId[w.id] = w; });

    let layout = [];                 // [{ widget, span }]
    const cleanups = {};             // id → función de limpieza del render
    let dragId = null;

    el.textContent = '';
    el.classList.add('distrack-dashboard');

    const palette = document.createElement('div');
    palette.className = 'distrack-dashboard-palette';
    palette.style.cssText = 'display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem;';
    el.appendChild(palette);

    const board = document.createElement('div');
    board.setAttribute('role', 'list');
    board.setAttribute('aria-label', labels.boardLabel || 'Dashboard widgets');
    board.style.cssText = 'display:grid;grid-template-columns:repeat(' + COLUMNS + ', 1fr);gap:.75rem;';
    el.appendChild(board);

    // Carga inicial del layout guardado (async-tolerante); si no hay, usa el default. Fire-and-forget:
    // la carga del layout no bloquea el montaje (el default ya está pintado).
    void Promise.resolve(safeLoad(persistence)).then((saved) => {
        layout = sanitize(saved && saved.length ? saved : defaults, byId);
        repaint();
    });

    function repaint() {
        renderPalette();
        renderBoard();
    }

    /* Catálogo: botones para agregar los widgets que todavía no están en el tablero. */
    function renderPalette() {
        palette.textContent = '';
        const placed = new Set(layout.map((item) => item.widget));
        const available = catalog.filter((w) => !placed.has(w.id));
        if (!available.length) {
            return;
        }
        const tag = document.createElement('span');
        tag.textContent = labels.palette || 'Add widget';
        tag.style.cssText = 'font:12px Barlow,system-ui,sans-serif;opacity:.7;align-self:center;';
        palette.appendChild(tag);
        available.forEach((w) => {
            palette.appendChild(pill(w.title || w.id, () => {
                layout.push({ widget: w.id, span: w.span || 6 });
                persistAndPaint();
            }));
        });
        if (layout.length) {
            palette.appendChild(pill(labels.reset || 'Reset layout', () => {
                layout = sanitize(defaults, byId);
                persistAndPaint();
            }));
        }
    }

    /* Tablero: una tarjeta por widget colocado, con controles y el contenido montado por el llamador. */
    function renderBoard() {
        // Limpia renders previos antes de reconstruir (evita fugas de instancias de chart).
        disposeAll();
        board.textContent = '';

        if (!layout.length) {
            const empty = document.createElement('p');
            empty.setAttribute('role', 'listitem');
            empty.textContent = labels.empty || 'Your dashboard is empty. Add a widget to start.';
            empty.style.cssText = 'grid-column:1 / -1;opacity:.6;font:13px Barlow,system-ui,sans-serif;';
            board.appendChild(empty);
            return;
        }

        layout.forEach((item, index) => {
            const w = byId[item.widget];
            if (!w) {
                return;
            }
            const card = buildCard(w, item, index);
            board.appendChild(card.el);
            // Monta el contenido del widget; guarda el cleanup para liberarlo al re-pintar.
            try {
                const cleanup = render(w.id, card.host);
                if (typeof cleanup === 'function') {
                    cleanups[w.id] = cleanup;
                }
            } catch (e) {
                debug('composable-dashboard: render("' + w.id + '") failed', e);
            }
        });
    }

    /* Tarjeta de widget: cabecera (título + controles) + hueco de contenido; draggable y accesible. */
    function buildCard(w, item, index) {
        const card = document.createElement('section');
        card.setAttribute('role', 'listitem');
        card.setAttribute('aria-label', w.title || w.id);
        card.style.cssText = 'grid-column:span ' + item.span + ';min-width:0;border:1px solid var(--ck-line,rgba(128,128,128,.25));border-radius:.6rem;padding:.6rem;background:var(--ck-surface,transparent);';
        card.draggable = true;

        card.addEventListener('dragstart', () => { dragId = w.id; card.style.opacity = '.5'; });
        card.addEventListener('dragend', () => { dragId = null; card.style.opacity = ''; });
        card.addEventListener('dragover', (ev) => ev.preventDefault());
        card.addEventListener('drop', (ev) => {
            ev.preventDefault();
            if (dragId && dragId !== w.id) {
                reorder(dragId, index);
            }
        });

        const head = document.createElement('header');
        head.style.cssText = 'display:flex;align-items:center;gap:.4rem;margin-bottom:.5rem;';

        const title = document.createElement('h3');
        title.textContent = w.title || w.id;
        title.style.cssText = 'margin:0;font:600 .85rem Barlow,system-ui,sans-serif;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
        head.appendChild(title);

        // Controles accesibles (equivalente de teclado al drag-drop).
        head.appendChild(iconBtn('↑', labels.up || 'Move up', () => move(index, -1), index === 0));
        head.appendChild(iconBtn('↓', labels.down || 'Move down', () => move(index, 1), index === layout.length - 1));
        head.appendChild(iconBtn('⇆', labels.wider || 'Resize', () => cycleSpan(index), false));
        head.appendChild(iconBtn('✕', labels.remove || 'Remove', () => removeAt(index), false));
        card.appendChild(head);

        const host = document.createElement('div');
        host.style.cssText = 'min-height:120px;';
        card.appendChild(host);

        return { el: card, host };
    }

    function reorder(sourceId, targetIndex) {
        const from = layout.findIndex((item) => item.widget === sourceId);
        if (from < 0) {
            return;
        }
        const [moved] = layout.splice(from, 1);
        layout.splice(targetIndex, 0, moved);
        persistAndPaint();
    }

    function move(index, delta) {
        const next = index + delta;
        if (next < 0 || next >= layout.length) {
            return;
        }
        const tmp = layout[index];
        layout[index] = layout[next];
        layout[next] = tmp;
        persistAndPaint();
    }

    function cycleSpan(index) {
        const cur = layout[index].span;
        const pos = SPANS.indexOf(cur);
        layout[index].span = SPANS[(pos + 1) % SPANS.length];
        persistAndPaint();
    }

    function removeAt(index) {
        const removed = layout[index];
        if (removed && cleanups[removed.widget]) {
            tryRun(cleanups[removed.widget]);
            delete cleanups[removed.widget];
        }
        layout.splice(index, 1);
        persistAndPaint();
    }

    function persistAndPaint() {
        safeSave(persistence, layout.slice());
        if (typeof o.onChange === 'function') {
            o.onChange(layout.slice());
        }
        repaint();
    }

    function disposeAll() {
        Object.keys(cleanups).forEach((id) => { tryRun(cleanups[id]); delete cleanups[id]; });
    }

    return {
        /** Layout actual (copia). */
        getLayout() { return layout.slice(); },
        /** Reemplaza el layout en caliente (p. ej. tras cargar del servidor). */
        setLayout(next) { layout = sanitize(next || [], byId); persistAndPaint(); },
        /** Vuelve al layout por defecto del rol. */
        reset() { layout = sanitize(defaults, byId); persistAndPaint(); },
        dispose() {
            disposeAll();
            el.textContent = '';
            el.classList.remove('distrack-dashboard');
        },
    };
}

/* ───────────────────────────── Persistencia ───────────────────────────── */

/* Adaptador localStorage por rol (default). Devuelve { load, save }. Tolerante a storage bloqueado. */
function localStoragePersistence(key) {
    return {
        load() {
            try {
                const raw = window.localStorage.getItem(key);
                return raw ? JSON.parse(raw) : null;
            } catch (e) {
                return null;
            }
        },
        save(layout) {
            try {
                window.localStorage.setItem(key, JSON.stringify(layout));
            } catch (e) {
                // Storage lleno o bloqueado: el tablero sigue funcionando en memoria.
                debug('composable-dashboard: could not persist layout', e);
            }
        },
    };
}

function storeKey(o) {
    return o.storageKey || (STORE_PREFIX + (o.roleKey || 'default'));
}

function safeLoad(persistence) {
    try {
        return persistence.load();
    } catch (e) {
        return null;
    }
}

function safeSave(persistence, layout) {
    try {
        persistence.save(layout);
    } catch (e) {
        debug('composable-dashboard: save failed', e);
    }
}

/* Valida/depura un layout contra el catálogo: descarta widgets desconocidos y spans inválidos. */
function sanitize(layout, byId) {
    const seen = new Set();
    return (layout || [])
        .filter((item) => item && byId[item.widget] && !seen.has(item.widget) && seen.add(item.widget))
        .map((item) => ({
            widget: item.widget,
            span: SPANS.includes(item.span) ? item.span : (byId[item.widget].span || 6),
        }));
}

/* ───────────────────────────── UI helpers ───────────────────────────── */

function pill(text, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'ck-pill';
    b.textContent = text;
    b.style.cssText = 'border:1px solid var(--ck-line,#999);border-radius:.4rem;padding:.25rem .6rem;cursor:pointer;font:12px Barlow,system-ui,sans-serif;background:transparent;';
    b.addEventListener('click', onClick);
    return b;
}

function iconBtn(glyph, label, onClick, disabled) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = glyph;
    b.setAttribute('aria-label', label);
    b.title = label;
    b.disabled = !!disabled;
    b.style.cssText = 'border:1px solid var(--ck-line,#999);border-radius:.3rem;width:1.6rem;height:1.6rem;line-height:1;cursor:pointer;background:transparent;opacity:' + (disabled ? '.4' : '1') + ';';
    if (!disabled) {
        b.addEventListener('click', onClick);
    }
    return b;
}

function tryRun(fn) {
    try { fn(); } catch (e) { debug('composable-dashboard: cleanup failed', e); }
}

function debug(msg, e) {
    if (window.console && window.console.debug) {
        window.console.debug(msg, e);
    }
}
