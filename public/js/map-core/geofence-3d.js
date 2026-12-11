/**
 * geofence-3d.js — Geocercas 3D: vista extruida + edición de vértices (MP-008).
 * -----------------------------------------------------------------------------
 * Submódulo REUTILIZABLE del núcleo (no es una página): sobre un mapa MapLibre ya creado por
 * dismac-map-core, dibuja una geocerca/zona como PRISMA 3D (fill-extrusion) y permite EDITAR sus
 * vértices directamente sobre esa vista extruida:
 *   - mover un vértice (arrastre del punto),
 *   - insertar un vértice (arrastre del punto medio de una arista),
 *   - borrar un vértice (doble clic, siempre dejando al menos un triángulo).
 *
 * Ya existe un editor 2D plano (createDrawController en pages/coverage-map.js); este módulo SUMA la
 * vista extruida y mantiene el prisma, el relleno al ras y los handles sincronizados mientras se edita,
 * para que la altura/forma de la geocerca se lea en 3D. No reemplaza el editor plano: es una variante
 * 3D que el consumidor monta cuando quiere la vista "volumétrica".
 *
 * MapLibre-NATIVO: solo capas fill-extrusion/fill/line/circle y eventos del mapa. CERO CDN, sin libs
 * externas, sin glifos (los handles son círculos, no texto). No modifica el núcleo.
 *
 * Uso:
 *   const editor = createGeofence3DEditor(ctrl.map, {
 *       color: '#E30613', height: 150, editable: true,
 *       onChange: (geojson) => wire.set('geofenceGeoJson', JSON.stringify(geojson)),
 *   });
 *   editor.setData(polygonFeatureOrRing);  // Feature Polygon | anillo [[lng,lat],...]
 *   editor.setHeight(220);                 // cambiar la altura del prisma (metros)
 *   editor.setExtruded(false);             // conmutar entre prisma 3D y relleno plano
 *   const gj = editor.getGeoJson();        // Feature Polygon actual
 *   editor.dispose();
 */

'use strict';

/**
 * Normaliza la entrada a un anillo cerrado [[lng,lat], ...]. Acepta:
 *   - Feature Polygon / geometry Polygon,
 *   - anillo suelto [[lng,lat], ...].
 *
 * @param {*} data
 * @returns {Array<[number, number]>} anillo (sin cerrar; el cierre se agrega al construir el GeoJSON)
 */
function toRing(data) {
    if (!data) {
        return [];
    }
    let coords = null;
    if (data.type === 'Feature' && data.geometry) {
        coords = data.geometry.type === 'Polygon' ? data.geometry.coordinates : null;
    } else if (data.type === 'Polygon') {
        coords = data.coordinates;
    } else if (Array.isArray(data)) {
        // Puede ser el anillo directo o un arreglo de anillos.
        coords = (data.length && Array.isArray(data[0]) && typeof data[0][0] === 'number') ? [data] : data;
    }
    const ring = (coords && coords[0]) ? coords[0].slice() : [];
    // Quitar el vértice de cierre duplicado si vino cerrado (lo re-cerramos nosotros).
    if (ring.length > 1) {
        const a = ring[0];
        const b = ring[ring.length - 1];
        if (a[0] === b[0] && a[1] === b[1]) {
            ring.pop();
        }
    }
    return ring.map(function (p) { return [Number(p[0]), Number(p[1])]; })
        .filter(function (p) { return Number.isFinite(p[0]) && Number.isFinite(p[1]); });
}

/**
 * Crea un editor de geocerca 3D sobre el mapa dado.
 *
 * @param {object} map   instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} [opts]  {color, outlineColor, height, opacity, editable, onChange, beforeId}
 * @returns {{setData: Function, getGeoJson: Function, setHeight: Function, setExtruded: Function,
 *           setEditable: Function, setVisible: Function, dispose: Function}}
 */
export function createGeofence3DEditor(map, opts) {
    opts = opts || {};
    const color = opts.color || '#E30613';
    const outlineColor = opts.outlineColor || color;
    let height = typeof opts.height === 'number' ? opts.height : 150;
    const opacity = typeof opts.opacity === 'number' ? opts.opacity : 0.45;
    let editable = opts.editable !== false;
    let extruded = true;

    const polySrc = 'gf3d-poly__src';
    const vertSrc = 'gf3d-vert__src';
    const extrusionId = 'gf3d-extrusion';
    const fillId = 'gf3d-fill';
    const lineId = 'gf3d-line';
    const vertId = 'gf3d-verts';
    const midId = 'gf3d-mids';

    let ring = toRing(opts.data);      // vértices actuales [[lng,lat], ...]
    let dragIndex = -1;                // índice del vértice en arrastre (-1 = ninguno)

    // ---- GeoJSON derivado del anillo ----
    const closedRing = function () {
        if (ring.length < 3) {
            return [];
        }
        const r = ring.slice();
        r.push(r[0]); // cerrar
        return r;
    };

    const polygonFeature = function () {
        const r = closedRing();
        return {
            type: 'Feature',
            properties: {},
            geometry: { type: 'Polygon', coordinates: r.length ? [r] : [] },
        };
    };

    // Puntos de vértice (círculos arrastrables) y puntos medios (para insertar).
    const vertexFeatures = function () {
        return ring.map(function (p, i) {
            return { type: 'Feature', properties: { i: i }, geometry: { type: 'Point', coordinates: p } };
        });
    };

    const midFeatures = function () {
        const out = [];
        for (let i = 0; i < ring.length; i++) {
            const a = ring[i];
            const b = ring[(i + 1) % ring.length];
            out.push({
                type: 'Feature',
                properties: { i: i }, // insertar DESPUÉS del vértice i
                geometry: { type: 'Point', coordinates: [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2] },
            });
        }
        return out;
    };

    // ---- Montaje de fuentes y capas ----
    const ensureLayers = function () {
        if (!map.getSource(polySrc)) {
            map.addSource(polySrc, { type: 'geojson', data: polygonFeature() });
        }
        if (!map.getSource(vertSrc)) {
            map.addSource(vertSrc, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
        }

        if (!map.getLayer(extrusionId)) {
            map.addLayer({
                id: extrusionId,
                type: 'fill-extrusion',
                source: polySrc,
                paint: {
                    'fill-extrusion-color': color,
                    'fill-extrusion-height': height,
                    'fill-extrusion-base': 0,
                    'fill-extrusion-opacity': opacity,
                },
            }, opts.beforeId);
        }
        // Relleno al ras: se usa en modo plano (extruded=false) y como sombra de la base en 3D.
        if (!map.getLayer(fillId)) {
            map.addLayer({
                id: fillId,
                type: 'fill',
                source: polySrc,
                layout: { visibility: 'none' },
                paint: { 'fill-color': color, 'fill-opacity': 0.15 },
            }, opts.beforeId);
        }
        if (!map.getLayer(lineId)) {
            map.addLayer({
                id: lineId,
                type: 'line',
                source: polySrc,
                paint: { 'line-color': outlineColor, 'line-width': 2 },
            }, opts.beforeId);
        }
        // Puntos medios (insertar): un poco más chicos y traslúcidos.
        if (!map.getLayer(midId)) {
            map.addLayer({
                id: midId,
                type: 'circle',
                source: vertSrc,
                filter: ['==', ['get', 'kind'], 'mid'],
                paint: {
                    'circle-radius': 4,
                    'circle-color': '#ffffff',
                    'circle-opacity': 0.75,
                    'circle-stroke-color': outlineColor,
                    'circle-stroke-width': 1.5,
                },
            });
        }
        // Vértices (mover/borrar): círculos sólidos.
        if (!map.getLayer(vertId)) {
            map.addLayer({
                id: vertId,
                type: 'circle',
                source: vertSrc,
                filter: ['==', ['get', 'kind'], 'vertex'],
                paint: {
                    'circle-radius': 6,
                    'circle-color': '#ffffff',
                    'circle-stroke-color': outlineColor,
                    'circle-stroke-width': 2,
                },
            });
        }
    };

    // Redibuja fuentes a partir del anillo y notifica al consumidor.
    const refresh = function (notify) {
        const poly = map.getSource(polySrc);
        if (poly) {
            poly.setData(polygonFeature());
        }
        const verts = map.getSource(vertSrc);
        if (verts) {
            const features = [];
            if (editable) {
                vertexFeatures().forEach(function (f) { f.properties.kind = 'vertex'; features.push(f); });
                midFeatures().forEach(function (f) { f.properties.kind = 'mid'; features.push(f); });
            }
            verts.setData({ type: 'FeatureCollection', features: features });
        }
        if (notify && typeof opts.onChange === 'function') {
            opts.onChange(polygonFeature());
        }
    };

    // ---- Edición por arrastre ----
    const onVertDown = function (e) {
        if (!editable) {
            return;
        }
        const f = e.features && e.features[0];
        if (!f) {
            return;
        }
        e.preventDefault(); // evita que el mapa haga pan durante el arrastre
        dragIndex = f.properties.i;
        map.getCanvas().style.cursor = 'grabbing';
        map.on('mousemove', onDragMove);
        map.once('mouseup', onDragUp);
    };

    const onDragMove = function (e) {
        if (dragIndex < 0) {
            return;
        }
        ring[dragIndex] = [e.lngLat.lng, e.lngLat.lat];
        refresh(false); // durante el arrastre no spameamos onChange
    };

    const onDragUp = function () {
        if (dragIndex < 0) {
            return;
        }
        dragIndex = -1;
        map.getCanvas().style.cursor = '';
        map.off('mousemove', onDragMove);
        refresh(true); // al soltar sí notificamos el cambio final
    };

    // Insertar un vértice al tomar un punto medio: se convierte en vértice y queda listo para arrastrar.
    const onMidDown = function (e) {
        if (!editable) {
            return;
        }
        const f = e.features && e.features[0];
        if (!f) {
            return;
        }
        e.preventDefault();
        const after = f.properties.i;
        const coord = f.geometry.coordinates.slice();
        ring.splice(after + 1, 0, [coord[0], coord[1]]);
        dragIndex = after + 1;
        map.getCanvas().style.cursor = 'grabbing';
        refresh(false);
        map.on('mousemove', onDragMove);
        map.once('mouseup', onDragUp);
    };

    // Doble clic en un vértice: lo borra (si quedan al menos 3 después de borrar).
    const onVertDblClick = function (e) {
        if (!editable) {
            return;
        }
        const f = e.features && e.features[0];
        if (!f) {
            return;
        }
        e.preventDefault();
        if (ring.length <= 3) {
            return; // un polígono necesita al menos 3 vértices
        }
        ring.splice(f.properties.i, 1);
        refresh(true);
    };

    const cursorMove = function () { if (editable && dragIndex < 0) { map.getCanvas().style.cursor = 'move'; } };
    const cursorReset = function () { if (dragIndex < 0) { map.getCanvas().style.cursor = ''; } };

    const ready = function (cb) {
        if (map.isStyleLoaded()) { cb(); } else { map.once('load', cb); }
    };

    ready(function () {
        ensureLayers();
        refresh(false);
        map.on('mousedown', vertId, onVertDown);
        map.on('mousedown', midId, onMidDown);
        map.on('dblclick', vertId, onVertDblClick);
        map.on('mouseenter', vertId, cursorMove);
        map.on('mouseleave', vertId, cursorReset);
        map.on('mouseenter', midId, cursorMove);
        map.on('mouseleave', midId, cursorReset);
    });

    // Aplica la visibilidad según el modo (prisma 3D vs relleno plano).
    const applyMode = function () {
        if (map.getLayer(extrusionId)) {
            map.setLayoutProperty(extrusionId, 'visibility', extruded ? 'visible' : 'none');
        }
        if (map.getLayer(fillId)) {
            map.setLayoutProperty(fillId, 'visibility', extruded ? 'none' : 'visible');
        }
    };

    return {
        /**
         * Carga una geocerca (Feature Polygon, geometry Polygon o anillo [[lng,lat],...]).
         *
         * @param {*} data
         */
        setData: function (data) {
            ring = toRing(data);
            ready(function () { ensureLayers(); refresh(false); });
        },

        // Devuelve la geocerca actual como Feature Polygon cerrado.
        getGeoJson: function () { return polygonFeature(); },

        // Cambia la altura del prisma (metros).
        setHeight: function (meters) {
            height = typeof meters === 'number' ? meters : height;
            if (map.getLayer(extrusionId)) {
                map.setPaintProperty(extrusionId, 'fill-extrusion-height', height);
            }
        },

        // Conmuta entre prisma 3D (true) y relleno plano al ras (false).
        setExtruded: function (on) {
            extruded = !!on;
            ready(applyMode);
        },

        // Activa/desactiva la edición de vértices (sin desmontar la vista extruida).
        setEditable: function (on) {
            editable = !!on;
            ready(function () { refresh(false); });
        },

        setVisible: function (visible) {
            const v = visible ? 'visible' : 'none';
            ready(function () {
                [lineId, vertId, midId].forEach(function (id) {
                    if (map.getLayer(id)) { map.setLayoutProperty(id, 'visibility', v); }
                });
                if (map.getLayer(extrusionId)) {
                    map.setLayoutProperty(extrusionId, 'visibility', (visible && extruded) ? 'visible' : 'none');
                }
                if (map.getLayer(fillId)) {
                    map.setLayoutProperty(fillId, 'visibility', (visible && !extruded) ? 'visible' : 'none');
                }
            });
        },

        dispose: function () {
            map.off('mousedown', vertId, onVertDown);
            map.off('mousedown', midId, onMidDown);
            map.off('dblclick', vertId, onVertDblClick);
            map.off('mouseenter', vertId, cursorMove);
            map.off('mouseleave', vertId, cursorReset);
            map.off('mouseenter', midId, cursorMove);
            map.off('mouseleave', midId, cursorReset);
            map.off('mousemove', onDragMove);
            [extrusionId, fillId, lineId, vertId, midId].forEach(function (id) {
                if (map.getLayer(id)) { map.removeLayer(id); }
            });
            if (map.getSource(polySrc)) { map.removeSource(polySrc); }
            if (map.getSource(vertSrc)) { map.removeSource(vertSrc); }
        },
    };
}
