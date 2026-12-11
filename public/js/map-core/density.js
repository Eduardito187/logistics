/**
 * density.js — Densidad por zona como extrusión data-driven (MP-011).
 * -------------------------------------------------------------------
 * Submódulo REUTILIZABLE del núcleo: sobre un mapa MapLibre ya creado por dismac-map-core, pinta COLUMNAS
 * 3D (fill-extrusion) por zona cuya ALTURA y COLOR salen de un dato de la propia zona (pedidos, ingresos,
 * fallidas, etc.). Es la lectura "coroplética volumétrica": de un vistazo se ve dónde se concentra la
 * métrica elegida.
 *
 * La altura y el color se calculan con EXPRESIONES MapLibre data-driven (`interpolate` sobre el valor de
 * la propiedad), así que el render ocurre en GPU y cambiar de métrica es solo reconfigurar la expresión,
 * sin recorrer las features en JS. CERO CDN, MapLibre-nativo, sin glifos (la leyenda es DOM opcional).
 *
 * Datos (read-side CQRS, sin PII ni UUID visible): FeatureCollection de polígonos de zona; cada feature
 * trae la(s) métrica(s) como propiedades numéricas y un nombre legible, p. ej.:
 *   { type:'Feature', properties:{ zone:'Sopocachi', orders: 320, revenue: 148000, failed: 12 },
 *     geometry:{ type:'Polygon', coordinates:[...] } }
 *
 * Uso:
 *   const density = createDensityExtrusion(ctrl.map, { metric: 'orders', maxHeight: 4000 });
 *   density.setData(featureCollection);
 *   density.setMetric('revenue');      // conmutar la métrica sin recargar datos
 *   density.setVisible(false);
 *   density.dispose();
 */

'use strict';

// Rampa de color por intensidad (claro→marca→oscuro). RGBA no; aquí hex porque es paint de MapLibre.
const RAMP = ['#fde2e1', '#f6a9a4', '#ef6b63', '#E30613', '#9b0a12'];

/**
 * Calcula el valor máximo de una métrica dentro de un FeatureCollection, para normalizar alturas/colores.
 *
 * @param {object} fc   FeatureCollection
 * @param {string} metric   nombre de la propiedad numérica
 * @returns {number} máximo (>= 1 para evitar divisiones por cero)
 */
function maxOfMetric(fc, metric) {
    let max = 0;
    const feats = (fc && Array.isArray(fc.features)) ? fc.features : [];
    for (let i = 0; i < feats.length; i++) {
        const props = feats[i].properties || {};
        const v = Number(props[metric]);
        if (Number.isFinite(v) && v > max) {
            max = v;
        }
    }
    return max > 0 ? max : 1;
}

/**
 * Construye la expresión de altura: 0..maxHeight proporcional al valor de la métrica (lineal hasta el
 * máximo observado). Las zonas sin la métrica o en 0 quedan a ras.
 *
 * @param {string} metric
 * @param {number} maxValue   valor máximo observado de la métrica
 * @param {number} maxHeight  altura (metros) que corresponde al máximo
 * @returns {Array} expresión MapLibre
 */
function heightExpression(metric, maxValue, maxHeight) {
    return [
        'interpolate', ['linear'],
        ['coalesce', ['to-number', ['get', metric]], 0],
        0, 0,
        maxValue, maxHeight,
    ];
}

/**
 * Construye la expresión de color: rampa por el valor de la métrica, de 0 al máximo observado.
 *
 * @param {string} metric
 * @param {number} maxValue
 * @returns {Array} expresión MapLibre
 */
function colorExpression(metric, maxValue) {
    const stops = [];
    for (let i = 0; i < RAMP.length; i++) {
        const t = i / (RAMP.length - 1);
        stops.push(maxValue * t, RAMP[i]);
    }
    return ['interpolate', ['linear'], ['coalesce', ['to-number', ['get', metric]], 0]].concat(stops);
}

/**
 * Crea el controlador de densidad extruida sobre el mapa dado.
 *
 * @param {object} map   instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} [opts]  {metric, maxHeight, opacity, beforeId}
 * @returns {{setData: Function, setMetric: Function, setVisible: Function, getMax: Function, dispose: Function}}
 */
export function createDensityExtrusion(map, opts) {
    opts = opts || {};
    let metric = opts.metric || 'value';
    const maxHeight = typeof opts.maxHeight === 'number' ? opts.maxHeight : 3000;
    const opacity = typeof opts.opacity === 'number' ? opts.opacity : 0.8;

    const sourceId = 'density__src';
    const extrusionId = 'density__extrusion';
    const outlineId = 'density__outline';

    let fc = { type: 'FeatureCollection', features: [] };
    let maxValue = 1;

    const ready = function (cb) {
        if (map.isStyleLoaded()) { cb(); } else { map.once('load', cb); }
    };

    const ensureLayers = function () {
        if (!map.getSource(sourceId)) {
            map.addSource(sourceId, { type: 'geojson', data: fc });
        }
        if (!map.getLayer(extrusionId)) {
            map.addLayer({
                id: extrusionId,
                type: 'fill-extrusion',
                source: sourceId,
                paint: {
                    'fill-extrusion-color': colorExpression(metric, maxValue),
                    'fill-extrusion-height': heightExpression(metric, maxValue, maxHeight),
                    'fill-extrusion-base': 0,
                    'fill-extrusion-opacity': opacity,
                },
            }, opts.beforeId);
        }
        // Contorno a ras para ubicar la zona también en vista cenital (pitch 0).
        if (!map.getLayer(outlineId)) {
            map.addLayer({
                id: outlineId,
                type: 'line',
                source: sourceId,
                paint: { 'line-color': '#9b0a12', 'line-width': 0.8, 'line-opacity': 0.5 },
            }, opts.beforeId);
        }
    };

    // Reaplica las expresiones data-driven (tras cambiar métrica o datos).
    const applyPaint = function () {
        if (map.getLayer(extrusionId)) {
            map.setPaintProperty(extrusionId, 'fill-extrusion-color', colorExpression(metric, maxValue));
            map.setPaintProperty(extrusionId, 'fill-extrusion-height', heightExpression(metric, maxValue, maxHeight));
        }
    };

    return {
        /**
         * Carga el FeatureCollection de zonas. Recalcula el máximo de la métrica activa.
         *
         * @param {object} featureCollection
         */
        setData: function (featureCollection) {
            fc = (featureCollection && featureCollection.type === 'FeatureCollection')
                ? featureCollection
                : { type: 'FeatureCollection', features: [] };
            maxValue = maxOfMetric(fc, metric);
            ready(function () {
                ensureLayers();
                const src = map.getSource(sourceId);
                if (src) { src.setData(fc); }
                applyPaint();
            });
        },

        /**
         * Cambia la métrica activa (p. ej. 'orders' → 'revenue') sin recargar datos.
         *
         * @param {string} nextMetric
         */
        setMetric: function (nextMetric) {
            if (typeof nextMetric === 'string' && nextMetric) {
                metric = nextMetric;
                maxValue = maxOfMetric(fc, metric);
                ready(applyPaint);
            }
        },

        setVisible: function (visible) {
            const v = visible ? 'visible' : 'none';
            ready(function () {
                [extrusionId, outlineId].forEach(function (id) {
                    if (map.getLayer(id)) { map.setLayoutProperty(id, 'visibility', v); }
                });
            });
        },

        // Máximo observado de la métrica activa (para rotular la leyenda del consumidor).
        getMax: function () { return maxValue; },

        dispose: function () {
            [extrusionId, outlineId].forEach(function (id) {
                if (map.getLayer(id)) { map.removeLayer(id); }
            });
            if (map.getSource(sourceId)) { map.removeSource(sourceId); }
        },
    };
}
