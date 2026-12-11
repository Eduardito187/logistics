/**
 * globe.js — Proyección de globo para la Torre de Control (CT-004).
 * -----------------------------------------------------------------
 * Submódulo REUTILIZABLE del núcleo: conmuta la proyección del mapa entre plano (mercator) y GLOBO, usando
 * la proyección `globe` NATIVA de MapLibre GL v5 — SIN deck.gl. deck.gl quedó DESCARTADO del repo (traía
 * advisories high transitivos que rompen `npm audit` del CI), así que la variante GlobeView de deck.gl del
 * roadmap (CT-004 original) se reemplaza por la proyección nativa, que no agrega ninguna dependencia.
 *
 * TOLERANTE: si la versión de MapLibre cargada no soporta `setProjection` o la proyección 'globe', no hace
 * nada y deja el mapa en mercator (degradación limpia, sin romper). CERO CDN, sin libs externas.
 *
 * Por qué no se toca el núcleo: dismac-map-core.createMap no lee `opts.projection` (y no lo reescribimos).
 * El consumidor crea el mapa normal y, para la Torre de Control, llama a este helper después:
 *
 *   import { createMap } from '{{ asset('js/map-core/dismac-map-core.js') }}';
 *   import { applyProjection, createGlobeToggle } from '{{ asset('js/map-core/globe.js') }}';
 *   const ctrl = createMap('tower-map', { center: [-64.9, -16.5], zoom: 3, pitch: 0 });
 *   ctrl.ready(() => applyProjection(ctrl.map, 'globe'));   // satisface opts.projection==='globe'
 *   // o un botón de conmutación en la UI:
 *   const toggle = createGlobeToggle(ctrl.map, { labels: { globe: 'Globe', flat: 'Flat map' } });
 *
 * (En el reporte se propone un enganche opcional de 3 líneas en el núcleo para que `createMap` honre
 *  `opts.projection` llamando a applyProjection; es aditivo y no obligatorio.)
 */

'use strict';

/**
 * ¿La instancia de MapLibre soporta conmutar proyección? (setProjection llegó con v5).
 *
 * @param {object} map
 * @returns {boolean}
 */
export function supportsProjection(map) {
    return !!(map && typeof map.setProjection === 'function');
}

/**
 * Aplica una proyección al mapa de forma tolerante.
 *
 * @param {object} map   instancia maplibregl.Map.
 * @param {string} projection   'globe' | 'mercator'
 * @returns {boolean} true si se aplicó; false si la versión no lo soporta (se queda en plano).
 */
export function applyProjection(map, projection) {
    if (!supportsProjection(map)) {
        if (window.console && typeof window.console.info === 'function') {
            window.console.info('globe: la versión de MapLibre no soporta setProjection; se usa mercator.');
        }
        return false;
    }
    const type = projection === 'globe' ? 'globe' : 'mercator';
    try {
        map.setProjection({ type: type });
        return true;
    } catch (error) {
        // Algunas builds exponen setProjection pero no 'globe': degradar a plano sin romper.
        if (window.console && typeof window.console.warn === 'function') {
            window.console.warn('globe: no se pudo aplicar la proyección "' + type + '"; se usa mercator.', error);
        }
        try { map.setProjection({ type: 'mercator' }); } catch (e) { /* noop */ }
        return false;
    }
}

/**
 * Crea un control DOM (botón) para conmutar globo/plano, anclado al contenedor del mapa. El texto es
 * visible → en inglés (lo pasa el consumidor ya traducido). Sin glifos del lienzo (es un botón HTML).
 *
 * @param {object} map   instancia maplibregl.Map.
 * @param {object} [opts]  {initial: 'globe'|'mercator', labels: {globe, flat}, position}
 * @returns {{setProjection: Function, isGlobe: Function, dispose: Function}}
 */
export function createGlobeToggle(map, opts) {
    opts = opts || {};
    const labels = opts.labels || {};
    const container = map.getContainer();

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dismac-globe-toggle';
    btn.style.cssText = 'position:absolute;right:12px;top:108px;z-index:5;border:none;border-radius:6px;'
        + 'background:rgba(255,255,255,.95);color:#111827;box-shadow:0 1px 4px rgba(0,0,0,.25);'
        + 'padding:6px 10px;font:600 12px/1 system-ui,sans-serif;cursor:pointer;';

    // No propagar gestos del mapa al botón.
    ['mousedown', 'dblclick', 'wheel', 'touchstart'].forEach(function (evt) {
        btn.addEventListener(evt, function (e) { e.stopPropagation(); });
    });

    let globe = opts.initial === 'globe';

    const paint = function () {
        // El botón ofrece el modo AL QUE se cambiará (no el actual).
        btn.textContent = globe ? (labels.flat || 'Flat map') : (labels.globe || 'Globe');
        btn.setAttribute('aria-pressed', globe ? 'true' : 'false');
    };

    const set = function (toGlobe) {
        globe = !!toGlobe;
        applyProjection(map, globe ? 'globe' : 'mercator');
        paint();
    };

    btn.addEventListener('click', function () { set(!globe); });

    const ready = function (cb) {
        if (map.isStyleLoaded()) { cb(); } else { map.once('load', cb); }
    };
    ready(function () {
        // Si la versión no soporta globo, ocultamos el botón (no ofrecemos algo que no funciona).
        if (!supportsProjection(map)) {
            btn.style.display = 'none';
            return;
        }
        container.appendChild(btn);
        set(globe);
    });

    return {
        setProjection: function (projection) { set(projection === 'globe'); },
        isGlobe: function () { return globe; },
        dispose: function () { if (btn.parentNode) { btn.parentNode.removeChild(btn); } },
    };
}
