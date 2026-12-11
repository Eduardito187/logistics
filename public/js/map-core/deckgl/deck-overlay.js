/**
 * deck-overlay.js — Puente deck.gl ↔ MapLibre, self-host (CT-001).
 * ----------------------------------------------------------------
 * Monta un `MapboxOverlay` de deck.gl SOBRE un mapa MapLibre existente (el que crea dismac-map-core) para
 * dibujar capas de alto volumen (ArcLayer, TripsLayer, ScatterplotLayer, HexagonLayer) con rendimiento
 * GPU, sin reemplazar el mapa base. deck.gl se SELF-HOSTEA igual que MapLibre/Three/ECharts: el build UMD
 * (`window.deck`) se vendoriza en `public/vendor/deckgl/` y el blade lo carga con `asset()` (CERO CDN).
 *
 * Carga TOLERANTE: si `window.deck` o `MapboxOverlay` no están (deck.gl aún no vendorizado), devuelve un
 * controlador no-op con `.available === false`. El consumidor sigue sin romper; las capas deck quedan
 * ausentes hasta que el coordinador vendorice deck.gl (ver snippet en el reporte de la ola).
 *
 * Nota CSP: deck.gl corre con `script-src 'self'` (ya permitido) y sus workers de loaders.gl usan blob:
 * (ya permitido por `worker-src 'self' blob:`). No requiere relajar SecurityHeaders.
 */

'use strict';

/**
 * Toma el namespace deck del UMD vendorizado (public/vendor/deckgl/deck.gl.min.js → window.deck).
 *
 * @returns {object|null}
 */
export function getDeck() {
    return (typeof window !== 'undefined' && window.deck) ? window.deck : null;
}

/**
 * ¿Está deck.gl disponible (vendorizado y cargado) con el overlay para MapLibre?
 *
 * @returns {boolean}
 */
export function deckAvailable() {
    var d = getDeck();
    return !!(d && typeof d.MapboxOverlay === 'function');
}

/**
 * Crea un controlador de overlay deck.gl sobre el mapa dado.
 *
 * @param {object} map  instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} [opts]  {interleaved}
 * @returns {{available: boolean, setLayers: Function, dispose: Function}}
 */
export function createDeckOverlay(map, opts) {
    opts = opts || {};
    var deck = getDeck();

    if (!deck || typeof deck.MapboxOverlay !== 'function') {
        // deck.gl no vendorizado todavía: controlador inerte, no rompe la página.
        if (window.console && typeof window.console.info === 'function') {
            window.console.info('deck-overlay: deck.gl no disponible (vendorizar en public/vendor/deckgl/).');
        }
        return {
            available: false,
            setLayers: function () {},
            dispose: function () {},
        };
    }

    // interleaved:true dibuja deck ENTRE las capas del mapa (respeta oclusión 3D con fill-extrusion); por
    // defecto overlay encima. Para arcos entre nodos, encima es suficiente y más barato.
    var overlay = new deck.MapboxOverlay({
        interleaved: opts.interleaved === true,
        layers: [],
    });
    map.addControl(overlay);

    var disposed = false;

    return {
        available: true,
        // Reemplaza el conjunto de capas deck (array de instancias de capa deck.gl).
        setLayers: function (layers) {
            if (disposed) { return; }
            overlay.setProps({ layers: Array.isArray(layers) ? layers : [] });
        },
        dispose: function () {
            if (disposed) { return; }
            disposed = true;
            try {
                overlay.setProps({ layers: [] });
                map.removeControl(overlay);
            } catch (error) {
                if (window.console && typeof window.console.debug === 'function') {
                    window.console.debug('deck-overlay: error al liberar el overlay', error);
                }
            }
        },
    };
}
