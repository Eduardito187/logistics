/**
 * service-areas.js — Isócronas / áreas de servicio aproximadas (MP-007).
 * ----------------------------------------------------------------------
 * Helper de PÁGINA (no es el núcleo): pinta, alrededor de un nodo, polígonos de "qué llega en N minutos"
 * como anillos conmutables sobre MapLibre. Se apoya en la instancia `map` que expone dismac-map-core
 * (controller.map); NO modifica el núcleo.
 *
 * Decisión (documentada en el reporte de la ola): usamos un BUFFER APROXIMADO, no OSRM.
 *   - La CSP del admin fija `connect-src 'self'` (SecurityHeaders): un `fetch` a un OSRM de otro origen
 *     queda bloqueado salvo que el OSRM sea del mismo host. OSRM además NO expone un endpoint de isócronas
 *     (solo /route, /table, /match), así que una isócrona real exigiría muestrear decenas de rutas por
 *     bearing = tormenta de requests. Para la Ola 2 el roadmap admite explícitamente el "buffer aproximado".
 *   - El buffer es un polígono geodésico (círculo de N vértices) de radio = velocidad * tiempo. La velocidad
 *     media es configurable (urbana por defecto). Es honesto: lo rotulamos como "approx." en la leyenda.
 *
 * CERO CDN: no carga nada externo; solo dibuja capas GeoJSON. Sin texto de glifos: la leyenda es DOM.
 */

'use strict';

// Radio de la Tierra en km (esférico, suficiente a escala de ciudad).
var EARTH_KM = 6371;

/**
 * Construye un anillo geodésico (círculo aproximado) alrededor de un centro, en GeoJSON [lng,lat].
 *
 * @param {[number, number]} center  [lng, lat]
 * @param {number} radiusKm  radio en kilómetros
 * @param {number} steps  cantidad de vértices (más = más suave)
 * @returns {Array<[number, number]>} anillo cerrado
 */
function circleRing(center, radiusKm, steps) {
    var ring = [];
    var lng = center[0];
    var lat = center[1];
    var latRad = lat * Math.PI / 180;
    // Grados por km en cada eje (equirectangular): lat constante; lng corregido por el coseno de la latitud.
    var degLat = (radiusKm / EARTH_KM) * (180 / Math.PI);
    var cos = Math.cos(latRad);
    var degLng = cos > 1e-6 ? degLat / cos : degLat;
    for (var i = 0; i <= steps; i++) {
        var theta = (i / steps) * 2 * Math.PI;
        ring.push([lng + degLng * Math.cos(theta), lat + degLat * Math.sin(theta)]);
    }
    return ring;
}

/**
 * Crea el controlador de áreas de servicio para un mapa dado.
 *
 * @param {object} map  instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} [opts]  {speedKph, color, minutes: number[], beforeId}
 * @returns {{showForNode: Function, clear: Function, dispose: Function, minutes: number[]}}
 */
export function createServiceAreas(map, opts) {
    opts = opts || {};
    // Velocidad media de reparto urbano (km/h). Ajustable por el consumidor; 25 km/h es un valor prudente
    // para tráfico de ciudad con paradas.
    var speedKph = typeof opts.speedKph === 'number' && opts.speedKph > 0 ? opts.speedKph : 25;
    var baseColor = opts.color || '#2563eb';
    // Franjas de minutos (del anillo más grande al más chico para pintar de afuera hacia adentro).
    var minutes = (Array.isArray(opts.minutes) && opts.minutes.length ? opts.minutes.slice() : [15, 30, 45])
        .filter(function (m) { return typeof m === 'number' && m > 0; })
        .sort(function (a, b) { return b - a; });
    var sourceId = 'service-areas__src';
    var fillId = 'service-areas__fill';
    var lineId = 'service-areas__line';

    var ensureLayers = function () {
        if (!map.getSource(sourceId)) {
            map.addSource(sourceId, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
        }
        if (!map.getLayer(fillId)) {
            map.addLayer({
                id: fillId,
                type: 'fill',
                source: sourceId,
                paint: {
                    'fill-color': baseColor,
                    // Opacidad decreciente con los minutos: el anillo más corto (más cercano) se ve más intenso.
                    'fill-opacity': ['interpolate', ['linear'], ['get', 'minutes'],
                        minutes[minutes.length - 1], 0.28, minutes[0], 0.08],
                },
            }, opts.beforeId);
        }
        if (!map.getLayer(lineId)) {
            map.addLayer({
                id: lineId,
                type: 'line',
                source: sourceId,
                paint: { 'line-color': baseColor, 'line-width': 1.2, 'line-opacity': 0.6 },
            }, opts.beforeId);
        }
    };

    return {
        minutes: minutes,

        /**
         * Pinta los anillos de servicio para un nodo (centro [lng,lat]). Reemplaza los anteriores.
         *
         * @param {{lng: number, lat: number}} node
         */
        showForNode: function (node) {
            if (!node) { return; }
            var lng = Number(node.lng);
            var lat = Number(node.lat);
            if (!Number.isFinite(lng) || !Number.isFinite(lat)) { return; }
            ensureLayers();
            var features = minutes.map(function (m) {
                var radiusKm = speedKph * (m / 60);
                return {
                    type: 'Feature',
                    properties: { minutes: m },
                    geometry: { type: 'Polygon', coordinates: [circleRing([lng, lat], radiusKm, 64)] },
                };
            });
            var src = map.getSource(sourceId);
            if (src) { src.setData({ type: 'FeatureCollection', features: features }); }
        },

        clear: function () {
            var src = map.getSource(sourceId);
            if (src) { src.setData({ type: 'FeatureCollection', features: [] }); }
        },

        setVisible: function (visible) {
            var v = visible ? 'visible' : 'none';
            [fillId, lineId].forEach(function (id) {
                if (map.getLayer(id)) { map.setLayoutProperty(id, 'visibility', v); }
            });
        },

        dispose: function () {
            [fillId, lineId].forEach(function (id) { if (map.getLayer(id)) { map.removeLayer(id); } });
            if (map.getSource(sourceId)) { map.removeSource(sourceId); }
        },
    };
}
