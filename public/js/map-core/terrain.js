/**
 * terrain.js — Enganche de terreno 3D (DEM) tolerante (CT-003).
 * -------------------------------------------------------------
 * Submódulo REUTILIZABLE del núcleo: activa el relieve 3D de MapLibre (`map.setTerrain`) a partir de una
 * fuente raster-DEM, PERO solo si el consumidor pasa una URL de DEM self-host. Si no hay DEM, no hace nada
 * (controlador inerte con `.enabled === false`): nunca se baja un DEM de internet.
 *
 * POR QUÉ ES SOLO UN ENGANCHE (y no trae el relieve puesto):
 *   La plataforma NO tiene todavía un tileset DEM self-host, y bajar teselas DEM de un proveedor público
 *   (terrarium/mapzen, Mapbox, etc.) VIOLA la regla dura CERO CDN. Por eso este módulo deja el relieve
 *   LISTO para encenderse: en cuanto exista un DEM self-host y se configure `config('maps.terrain_url')`,
 *   el blade pasa esa URL aquí y el terreno se activa sin tocar código.
 *
 * REQUISITO para habilitarlo (documentar en ops):
 *   1. Vendorizar/servir un tileset raster-DEM (formato terrarium o mapbox) desde el propio origen, p. ej.
 *      el mismo tileserver-gl que sirve las teselas (ver docs/maps-geocoder-selfhost.md).
 *   2. Setear MAP_TERRAIN_URL en el entorno y exponerla por config/maps.php (snippet en el reporte).
 *   3. La CSP ya permite el propio origen; si el DEM vive en otro host self-host, abrir ese origen igual
 *      que la tile_url (SecurityHeaders).
 *
 * MapLibre-nativo, CERO CDN, tolerante: cualquier error al añadir la fuente/terreno se traga y se degrada
 * a sin-relieve (no rompe la página). No modifica el núcleo.
 *
 * Uso (desde una página, con la URL resuelta por el blade):
 *   import { enableTerrain } from '{{ asset('js/map-core/terrain.js') }}';
 *   const terrain = enableTerrain(ctrl.map, window.maplibregl, {
 *       demUrl: @json(config('maps.terrain_url')),   // null si no hay DEM → inerte
 *       exaggeration: 1.3,
 *   });
 *   terrain.enabled;      // false si no había DEM
 *   terrain.disable();    // quitar el relieve sin desmontar el mapa
 */

'use strict';

/**
 * Activa el terreno 3D si hay una URL de DEM self-host; si no, devuelve un controlador inerte.
 *
 * @param {object} map   instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} maplibregl   namespace global (window.maplibregl), para el TerrainControl opcional.
 * @param {object} [opts]  {demUrl, tileSize, maxzoom, exaggeration, encoding, addControl, attribution}
 * @returns {{enabled: boolean, disable: Function, setExaggeration: Function, dispose: Function}}
 */
export function enableTerrain(map, maplibregl, opts) {
    opts = opts || {};
    const demUrl = typeof opts.demUrl === 'string' ? opts.demUrl.trim() : '';

    // Sin DEM self-host configurado: no se activa nada (y JAMÁS se baja un DEM de CDN).
    if (!demUrl) {
        if (window.console && typeof window.console.info === 'function') {
            window.console.info('terrain: sin DEM self-host (config maps.terrain_url); relieve 3D desactivado.');
        }
        return {
            enabled: false,
            disable: function () {},
            setExaggeration: function () {},
            dispose: function () {},
        };
    }

    const sourceId = 'terrain-dem__src';
    let control = null;
    let active = false;
    let exaggeration = typeof opts.exaggeration === 'number' ? opts.exaggeration : 1.2;

    const ready = function (cb) {
        if (map.isStyleLoaded()) { cb(); } else { map.once('load', cb); }
    };

    ready(function () {
        try {
            if (!map.getSource(sourceId)) {
                map.addSource(sourceId, {
                    type: 'raster-dem',
                    tiles: [demUrl],
                    tileSize: typeof opts.tileSize === 'number' ? opts.tileSize : 256,
                    maxzoom: typeof opts.maxzoom === 'number' ? opts.maxzoom : 14,
                    // 'terrarium' o 'mapbox' según cómo esté codificado el DEM self-host.
                    encoding: opts.encoding === 'mapbox' ? 'mapbox' : 'terrarium',
                    attribution: opts.attribution || '',
                });
            }
            map.setTerrain({ source: sourceId, exaggeration: exaggeration });
            active = true;

            // Control de inclinación/relieve opcional (ya trae aria-label de MapLibre).
            if (opts.addControl !== false && maplibregl && typeof maplibregl.TerrainControl === 'function') {
                control = new maplibregl.TerrainControl({ source: sourceId, exaggeration: exaggeration });
                map.addControl(control, 'top-right');
            }
        } catch (error) {
            // Degradación tolerante: si el DEM no carga o la versión no soporta terrain, seguimos sin relieve.
            active = false;
            if (window.console && typeof window.console.warn === 'function') {
                window.console.warn('terrain: no se pudo activar el relieve 3D; se continúa sin él.', error);
            }
        }
    });

    return {
        enabled: true,

        // Quita el relieve (vuelve a plano) sin desmontar el mapa.
        disable: function () {
            try {
                if (active) {
                    map.setTerrain(null);
                    active = false;
                }
            } catch (error) { /* noop */ }
        },

        // Ajusta la exageración vertical del relieve (1 = real).
        setExaggeration: function (value) {
            exaggeration = typeof value === 'number' ? value : exaggeration;
            try {
                if (active) {
                    map.setTerrain({ source: sourceId, exaggeration: exaggeration });
                }
            } catch (error) { /* noop */ }
        },

        dispose: function () {
            try {
                if (active) { map.setTerrain(null); active = false; }
                if (control) { map.removeControl(control); control = null; }
                if (map.getSource(sourceId)) { map.removeSource(sourceId); }
            } catch (error) { /* noop */ }
        },
    };
}
