/**
 * dismac-map-core — Núcleo de mapas de DisTrack sobre MapLibre GL JS (self-host, CERO CDN).
 * ---------------------------------------------------------------------------------------
 * Ola 0 fundacional (MP-001 del roadmap 3D/mapas). Este módulo ESM es el único punto por el que
 * las páginas de mapas (cobertura, nodos, flota en vivo) crean y manipulan un mapa. Reemplaza el uso
 * directo de Leaflet por MapLibre GL, habilitando pitch/bearing (3D), fill-extrusion para
 * edificios/geocercas y zoom fluido, sin perder la regla dura del proyecto:
 *
 *   CERO CDN en runtime. Todo asset (MapLibre dist + css, teselas) se sirve desde el propio origen
 *   vía `asset()`. El estilo NUNCA referencia demotiles de MapLibre ni Mapbox: solo las teselas
 *   raster OSM self-host que ya usa Leaflet (config/maps.php → MAP_TILE_URL).
 *
 * No asume bundler: se sirve como archivo estático. MapLibre GL se carga aparte por <script> (build
 * UMD vendorizado, que publica `window.maplibregl`); este núcleo lo toma de `window`. Así el núcleo
 * es ESM puro y la librería pesada queda cacheable e independiente.
 *
 * ====================== API pública (resumen) ======================
 *
 *   import { createMap, supportsWebGL, buildOsmRasterStyle, fitToFeatures }
 *     from '{{ asset('js/map-core/dismac-map-core.js') }}';
 *
 *   supportsWebGL(): boolean
 *       true si el navegador puede crear un contexto WebGL/WebGL2. Si es false, el consumidor DEBE
 *       caer a Leaflet (que sigue vendorizado en public/vendor/leaflet).
 *
 *   createMap(container, opts): MapController
 *       Crea el mapa raster OSM self-host con controles y 3D listos. Si no hay WebGL (o falta
 *       `window.maplibregl`) devuelve un controlador con `.fallback === true` y métodos no-op:
 *       el consumidor comprueba `.fallback` y, si es true, dibuja su mapa Leaflet de respaldo.
 *       opts admitidos (todos opcionales):
 *         tileUrl       plantilla de teselas {z}/{x}/{y} (por defecto config/maps.tile_url del blade)
 *         attribution   atribución ODbL (obligatoria por licencia OSM)
 *         maxZoom       zoom máximo de las teselas (def. 19)
 *         center        [lng, lat] (def. Bolivia)
 *         zoom          nivel inicial (def. 5)
 *         pitch         inclinación 0..85 (def. 0)
 *         bearing       rotación en grados (def. 0)
 *         theme         'light' | 'dark' (def. 'light')
 *         interactive   habilita gestos (def. true)
 *         ariaLabel     etiqueta accesible del contenedor
 *         glyphs        URL self-host de glifos PBF; solo si se usarán etiquetas de texto (sin CDN)
 *
 *   MapController (lo que devuelve createMap):
 *       .map                   instancia maplibregl.Map (o null en fallback)
 *       .fallback              true si NO hay WebGL: usar Leaflet
 *       .ready(cb)             ejecuta cb cuando el estilo terminó de cargar (o ya)
 *       .addGeoJsonLayer(id, data, opts)   capa genérica (fill/line/circle/fill-extrusion/symbol)
 *       .addGeofenceLayer(id, geojson, opts)   geocerca extruida (prisma 3D) + contorno
 *       .addRouteLayer(id, geojson, opts)      línea de ruta por calles (OSRM)
 *       .addMarkers(id, points, opts)          miles de puntos como capa circle (GPU, no DOM)
 *       .removeLayer(id)       quita capa+fuente agregada por los helpers de arriba
 *       .flyTo(opts)           vuelo animado (acepta {center,zoom,pitch,bearing,...})
 *       .fitBounds(bounds, opts)   encuadra [[w,s],[e,n]] o LngLatBounds
 *       .fitToFeatures(data, opts) encuadra a un GeoJSON (Feature/Collection/geometry)
 *       .setTheme('light'|'dark')  cambia el tratamiento claro/oscuro del raster y el fondo
 *       .resize()              recalcula tamaño (llamar al mostrar un contenedor antes oculto)
 *       .dispose()            libera el mapa y sus recursos (llamar al navegar en SPA)
 *
 *   buildOsmRasterStyle({tileUrl, attribution, maxZoom, theme}): object
 *       Devuelve un style spec de MapLibre con UNA sola raster source apuntando a tileUrl. Sin CDN.
 *
 *   fitToFeatures(map, data, opts): void
 *       Encuadra la cámara al bounding box de cualquier GeoJSON. Reutilizable fuera del controlador.
 *
 * Accesibilidad: el contenedor recibe role/aria-label y tabindex; MapLibre ya trae navegación por
 * teclado (flechas = pan, +/- = zoom) y los controles con aria-label. La escala va en metros.
 */

'use strict';

// Centro por defecto: Bolivia (misma vista que los mapas Leaflet actuales, pero en orden [lng, lat]).
const DEFAULT_CENTER = [-64.9, -16.5];
const DEFAULT_ZOOM = 5;
// Inclinación máxima para el 3D (fill-extrusion de edificios/geocercas en olas siguientes).
const MAX_PITCH = 85;

/**
 * Toma MapLibre del objeto global que publica el build UMD vendorizado (public/vendor/maplibre).
 * Se resuelve de forma perezosa: el <script> de MapLibre debe cargarse ANTES de usar createMap.
 *
 * @returns {object|null} el namespace maplibregl, o null si aún no se cargó la librería.
 */
function getMapLibre() {
    return (typeof window !== 'undefined' && window.maplibregl) ? window.maplibregl : null;
}

/**
 * Detección de WebGL. Si devuelve false, el consumidor debe caer a Leaflet (bandera de fallback).
 * No usa `maplibregl.supported()` porque ese helper se eliminó en MapLibre GL v5.
 *
 * @returns {boolean}
 */
export function supportsWebGL() {
    try {
        const canvas = document.createElement('canvas');
        const gl = canvas.getContext('webgl2')
            || canvas.getContext('webgl')
            || canvas.getContext('experimental-webgl');

        return !!gl && typeof gl.getParameter === 'function';
    } catch (error) {
        return false;
    }
}

/**
 * Construye el estilo base de MapLibre con UNA sola raster source (teselas OSM self-host). CERO CDN:
 * la única URL es la que pasa el consumidor desde config/maps.tile_url; no hay demotiles ni Mapbox.
 *
 * El modo oscuro no cambia de teselas (son las mismas raster): aplica un tratamiento sutil al raster
 * (menos brillo/saturación) y un color de fondo oscuro, suficiente para que overlays claros resalten.
 *
 * glyphs (opcional): URL self-host de glifos PBF ({fontstack}/{range}.pbf). Solo necesaria si se van a
 * usar etiquetas de texto (capas symbol / addMarkers con labelField). Un estilo raster puro NO trae
 * glifos, así que sin esta URL el texto no se dibuja. NO se pone un glyphs de CDN (regla cero CDN):
 * para habilitar etiquetas, vendorizar los glifos y pasar su asset() aquí.
 *
 * @param {{tileUrl?: string, attribution?: string, maxZoom?: number, theme?: string, glyphs?: string}} opts
 * @returns {object} style spec de MapLibre GL.
 */
export function buildOsmRasterStyle(opts) {
    opts = opts || {};
    const tileUrl = opts.tileUrl || '';
    const attribution = opts.attribution || '&copy; OpenStreetMap';
    const maxZoom = typeof opts.maxZoom === 'number' ? opts.maxZoom : 19;
    const dark = opts.theme === 'dark';

    // Tratamiento del raster según el tema. En claro, neutro; en oscuro, apagado para fondo Noche.
    const rasterPaint = dark
        ? { 'raster-brightness-max': 0.65, 'raster-saturation': -0.35, 'raster-contrast': -0.05 }
        : {};

    const style = {
        version: 8,
        sources: {
            'osm-raster': {
                type: 'raster',
                // Una sola plantilla de teselas: la self-host de config/maps.php. Sin CDN, sin fallback.
                tiles: tileUrl ? [tileUrl] : [],
                tileSize: 256,
                maxzoom: maxZoom,
                attribution: attribution,
            },
        },
        layers: [
            {
                id: 'background',
                type: 'background',
                paint: { 'background-color': dark ? '#141414' : '#f3f3f1' },
            },
            {
                id: 'osm-raster',
                type: 'raster',
                source: 'osm-raster',
                paint: rasterPaint,
            },
        ],
    };

    // Solo se declara glyphs si el consumidor pasó una URL self-host (habilita etiquetas de texto).
    if (opts.glyphs) {
        style.glyphs = opts.glyphs;
    }

    return style;
}

/**
 * Recorre cualquier GeoJSON (FeatureCollection, Feature, geometry, o arreglo de coords) acumulando el
 * bounding box [minLng, minLat, maxLng, maxLat]. Tolerante a geometrías anidadas (Polygon, MultiPolygon,
 * LineString, etc.).
 *
 * @param {*} data
 * @returns {[number, number, number, number]|null} bbox o null si no hay coordenadas válidas.
 */
export function boundsOfGeoJson(data) {
    let minLng = Infinity, minLat = Infinity, maxLng = -Infinity, maxLat = -Infinity;
    let found = false;

    const visit = function (node) {
        if (!node) {
            return;
        }
        // Par [lng, lat] como hoja del árbol de coordenadas.
        if (Array.isArray(node) && typeof node[0] === 'number' && typeof node[1] === 'number') {
            const lng = node[0];
            const lat = node[1];
            if (lng < minLng) { minLng = lng; }
            if (lat < minLat) { minLat = lat; }
            if (lng > maxLng) { maxLng = lng; }
            if (lat > maxLat) { maxLat = lat; }
            found = true;
            return;
        }
        if (Array.isArray(node)) {
            node.forEach(visit);
            return;
        }
        // Objetos GeoJSON: descender por las propiedades que contienen geometría.
        if (node.type === 'FeatureCollection' && Array.isArray(node.features)) {
            node.features.forEach(visit);
        } else if (node.type === 'Feature') {
            visit(node.geometry);
        } else if (node.geometry) {
            visit(node.geometry);
        } else if (Array.isArray(node.coordinates)) {
            visit(node.coordinates);
        } else if (Array.isArray(node.geometries)) {
            node.geometries.forEach(visit);
        }
    };

    visit(data);

    return found ? [minLng, minLat, maxLng, maxLat] : null;
}

/**
 * Encuadra la cámara al GeoJSON dado. Reutilizable fuera del controlador (helper suelto del núcleo).
 *
 * @param {object} map   instancia maplibregl.Map
 * @param {*} data        GeoJSON (Feature/Collection/geometry)
 * @param {{padding?: number, maxZoom?: number, duration?: number}} [opts]
 */
export function fitToFeatures(map, data, opts) {
    opts = opts || {};
    const bbox = boundsOfGeoJson(data);
    if (!map || !bbox) {
        return;
    }

    map.fitBounds([[bbox[0], bbox[1]], [bbox[2], bbox[3]]], {
        padding: typeof opts.padding === 'number' ? opts.padding : 48,
        maxZoom: typeof opts.maxZoom === 'number' ? opts.maxZoom : 16,
        duration: typeof opts.duration === 'number' ? opts.duration : 800,
    });
}

/**
 * Normaliza una lista de puntos a un GeoJSON FeatureCollection de Point. Acepta:
 *   - ya un FeatureCollection/Feature → se devuelve tal cual envuelto,
 *   - [{lng, lat, ...props}] o [{lon, lat}] o [[lng, lat], ...].
 *
 * @param {*} points
 * @returns {object} FeatureCollection
 */
function pointsToFeatureCollection(points) {
    if (points && points.type === 'FeatureCollection') {
        return points;
    }
    if (points && points.type === 'Feature') {
        return { type: 'FeatureCollection', features: [points] };
    }

    const list = Array.isArray(points) ? points : [];
    const features = [];
    for (let i = 0; i < list.length; i++) {
        const p = list[i];
        let lng, lat, props;
        if (Array.isArray(p)) {
            lng = Number(p[0]);
            lat = Number(p[1]);
            props = {};
        } else if (p && typeof p === 'object') {
            lng = Number(p.lng !== undefined ? p.lng : p.lon);
            lat = Number(p.lat);
            // El resto de claves viajan como propiedades (para popups/estilo data-driven).
            props = {};
            for (const key in p) {
                if (Object.prototype.hasOwnProperty.call(p, key) && key !== 'lng' && key !== 'lon' && key !== 'lat') {
                    props[key] = p[key];
                }
            }
        } else {
            continue;
        }
        if (!Number.isFinite(lng) || !Number.isFinite(lat)) {
            continue;
        }
        features.push({ type: 'Feature', geometry: { type: 'Point', coordinates: [lng, lat] }, properties: props });
    }

    return { type: 'FeatureCollection', features: features };
}

/**
 * Controlador de respaldo cuando NO hay WebGL o falta MapLibre: expone la misma forma de API pero sin
 * efecto, con `.fallback === true` para que el consumidor dibuje Leaflet. No lanza excepciones.
 *
 * @param {string} reason  motivo del fallback (para log).
 * @returns {object}
 */
function fallbackController(reason) {
    if (window.console && typeof window.console.warn === 'function') {
        window.console.warn('dismac-map-core: usando fallback a Leaflet (' + reason + ').');
    }
    const noop = function () { return undefined; };

    return {
        map: null,
        fallback: true,
        fallbackReason: reason,
        ready: function (cb) { if (typeof cb === 'function') { cb(); } },
        addGeoJsonLayer: noop,
        addGeofenceLayer: noop,
        addRouteLayer: noop,
        addMarkers: noop,
        removeLayer: noop,
        flyTo: noop,
        fitBounds: noop,
        fitToFeatures: noop,
        setTheme: noop,
        resize: noop,
        dispose: noop,
    };
}

/**
 * Crea el mapa MapLibre con teselas raster OSM self-host, controles y 3D listos.
 *
 * @param {string|HTMLElement} container  id o elemento del contenedor del mapa.
 * @param {object} [opts]  ver cabecera del archivo.
 * @returns {object} MapController (ver cabecera).
 */
export function createMap(container, opts) {
    opts = opts || {};

    // Sin WebGL: el consumidor cae a Leaflet. No intentamos siquiera instanciar MapLibre.
    if (!supportsWebGL()) {
        return fallbackController('sin WebGL');
    }

    const maplibregl = getMapLibre();
    if (!maplibregl || typeof maplibregl.Map !== 'function') {
        return fallbackController('falta window.maplibregl (¿no se cargó el vendor?)');
    }

    const el = typeof container === 'string' ? document.getElementById(container) : container;
    if (!el) {
        return fallbackController('contenedor inexistente');
    }

    // Accesibilidad: el contenedor es una región enfocable con etiqueta. MapLibre añade su propio
    // manejo de teclado (flechas = desplazar, +/- = zoom) sobre el canvas una vez montado.
    el.setAttribute('role', 'region');
    el.setAttribute('tabindex', '0');
    el.setAttribute('aria-label', opts.ariaLabel || 'Interactive map');

    const theme = opts.theme === 'dark' ? 'dark' : 'light';
    el.classList.add('dismac-map-core', 'dismac-map-core--' + theme);

    const style = buildOsmRasterStyle({
        tileUrl: opts.tileUrl,
        attribution: opts.attribution,
        maxZoom: opts.maxZoom,
        theme: theme,
        glyphs: opts.glyphs, // URL self-host de glifos (opcional); necesaria para etiquetas de texto.
    });

    const map = new maplibregl.Map({
        container: el,
        style: style,
        center: Array.isArray(opts.center) ? opts.center : DEFAULT_CENTER,
        zoom: typeof opts.zoom === 'number' ? opts.zoom : DEFAULT_ZOOM,
        pitch: typeof opts.pitch === 'number' ? opts.pitch : 0,
        bearing: typeof opts.bearing === 'number' ? opts.bearing : 0,
        maxPitch: MAX_PITCH,
        interactive: opts.interactive !== false,
        // Atribución compacta: la cadena ODbL ya viaja en la raster source.
        attributionControl: false,
        // Sin recolección de telemetría externa de MapLibre (política de cero llamadas afuera).
        collectResourceTiming: false,
        // EX-001: conservar el buffer de dibujo WebGL para poder exportar el mapa a PNG (canvas.toDataURL).
        // Solo cuando el consumidor lo pide (tiene un costo de rendimiento): el export lo activa explícitamente.
        preserveDrawingBuffer: opts.preserveDrawingBuffer === true,
    });

    // Controles: zoom + brújula (con visualización del pitch), escala en METROS y atribución.
    // NavigationControl y ScaleControl ya traen aria-label; showCompass habilita rotar/inclinar 3D.
    map.addControl(new maplibregl.NavigationControl({ visualizePitch: true, showCompass: true }), 'top-right');
    map.addControl(new maplibregl.ScaleControl({ maxWidth: 120, unit: 'metric' }), 'bottom-left');
    map.addControl(new maplibregl.AttributionControl({ compact: true }), 'bottom-right');

    let currentTheme = theme;
    let disposed = false;
    // Capas agregadas por los helpers: id de capa → ids de recursos (source + capas) para limpiarlos.
    const owned = {};

    // Ejecuta cb cuando el estilo está listo; si ya lo está, de inmediato.
    const ready = function (cb) {
        if (typeof cb !== 'function') {
            return;
        }
        if (map.isStyleLoaded()) {
            cb();
        } else {
            map.once('load', cb);
        }
    };

    // Registra qué fuente/capas creó un id lógico, para removeLayer/dispose.
    const track = function (id, sourceId, layerIds) {
        owned[id] = { source: sourceId, layers: layerIds };
    };

    const removeLayer = function (id) {
        const rec = owned[id];
        if (!rec) {
            return;
        }
        rec.layers.forEach(function (layerId) {
            if (map.getLayer(layerId)) {
                map.removeLayer(layerId);
            }
        });
        if (rec.source && map.getSource(rec.source)) {
            map.removeSource(rec.source);
        }
        delete owned[id];
    };

    /**
     * Capa genérica desde un GeoJSON. opts.type ∈ fill|line|circle|fill-extrusion|symbol.
     * opts.paint / opts.layout se pasan tal cual a MapLibre; opts.before = id de capa sobre la que
     * insertar (para orden visual).
     */
    const addGeoJsonLayer = function (id, data, layerOpts) {
        layerOpts = layerOpts || {};
        ready(function () {
            removeLayer(id);
            const sourceId = id + '__src';
            map.addSource(sourceId, { type: 'geojson', data: data });
            const layerId = id + '__layer';
            const layer = {
                id: layerId,
                type: layerOpts.type || 'fill',
                source: sourceId,
                paint: layerOpts.paint || {},
            };
            if (layerOpts.layout) {
                layer.layout = layerOpts.layout;
            }
            map.addLayer(layer, layerOpts.before);
            track(id, sourceId, [layerId]);
        });
    };

    /**
     * Geocerca (o polígono de cobertura) como prisma 3D extruido + contorno. Convierte el GeoJSON de
     * las zonas/áreas actuales (Polygon/MultiPolygon) en una capa fill-extrusion. opts: {color, height,
     * opacity, outlineColor}.
     */
    const addGeofenceLayer = function (id, geojson, geofenceOpts) {
        geofenceOpts = geofenceOpts || {};
        const color = geofenceOpts.color || '#E30613';
        const height = typeof geofenceOpts.height === 'number' ? geofenceOpts.height : 120;
        const opacity = typeof geofenceOpts.opacity === 'number' ? geofenceOpts.opacity : 0.45;
        const outlineColor = geofenceOpts.outlineColor || color;

        ready(function () {
            removeLayer(id);
            const sourceId = id + '__src';
            map.addSource(sourceId, { type: 'geojson', data: geojson });

            const fillId = id + '__extrusion';
            map.addLayer({
                id: fillId,
                type: 'fill-extrusion',
                source: sourceId,
                paint: {
                    'fill-extrusion-color': color,
                    'fill-extrusion-height': height,
                    'fill-extrusion-base': 0,
                    'fill-extrusion-opacity': opacity,
                },
            }, geofenceOpts.before);

            // Contorno a nivel de piso para que la geocerca se lea también en vista cenital (pitch 0).
            const outlineId = id + '__outline';
            map.addLayer({
                id: outlineId,
                type: 'line',
                source: sourceId,
                paint: { 'line-color': outlineColor, 'line-width': 2 },
            }, geofenceOpts.before);

            track(id, sourceId, [fillId, outlineId]);
        });
    };

    /**
     * Línea de ruta por calles (geometría OSRM ya persistida). opts: {color, width}.
     */
    const addRouteLayer = function (id, geojson, routeOpts) {
        routeOpts = routeOpts || {};
        ready(function () {
            removeLayer(id);
            const sourceId = id + '__src';
            map.addSource(sourceId, { type: 'geojson', data: geojson });
            const layerId = id + '__line';
            map.addLayer({
                id: layerId,
                type: 'line',
                source: sourceId,
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: {
                    'line-color': routeOpts.color || '#2563eb',
                    'line-width': typeof routeOpts.width === 'number' ? routeOpts.width : 4,
                },
            }, routeOpts.before);
            track(id, sourceId, [layerId]);
        });
    };

    /**
     * Capa de miles de marcadores eficiente. Usa una capa `circle` (GPU, una sola fuente GeoJSON): a
     * diferencia de maplibregl.Marker (un nodo DOM por punto), escala a miles/decenas de miles de
     * puntos sin matar el fps. Opcionalmente agrega una capa `symbol` de etiquetas de texto.
     *
     * points: [{lng, lat, ...props}] | [[lng,lat]] | FeatureCollection.
     * opts: {color, radius, strokeColor, strokeWidth, labelField, onClick}.
     * - color/radius aceptan expresiones MapLibre (p. ej. coloreo data-driven por `props`).
     * - onClick(featureProperties, lngLat): manejador de clic sobre un punto.
     * - labelField: campo de las propiedades a mostrar como etiqueta. OJO: requiere que el mapa se
     *   haya creado con `glyphs` (URL self-host de glifos); un estilo raster puro no trae texto, así
     *   que sin glyphs la etiqueta no se dibuja (los puntos sí). No se usa un glyphs de CDN.
     */
    const addMarkers = function (id, points, markerOpts) {
        markerOpts = markerOpts || {};
        const fc = pointsToFeatureCollection(points);
        ready(function () {
            removeLayer(id);
            const sourceId = id + '__src';
            map.addSource(sourceId, { type: 'geojson', data: fc });

            const circleId = id + '__circle';
            map.addLayer({
                id: circleId,
                type: 'circle',
                source: sourceId,
                paint: {
                    'circle-color': markerOpts.color || '#E30613',
                    'circle-radius': markerOpts.radius || 5,
                    'circle-stroke-color': markerOpts.strokeColor || '#ffffff',
                    'circle-stroke-width': typeof markerOpts.strokeWidth === 'number' ? markerOpts.strokeWidth : 1,
                },
            }, markerOpts.before);

            const layerIds = [circleId];

            // Etiqueta opcional: capa symbol que lee un campo de las propiedades del punto.
            if (markerOpts.labelField) {
                const labelId = id + '__label';
                map.addLayer({
                    id: labelId,
                    type: 'symbol',
                    source: sourceId,
                    layout: {
                        'text-field': ['coalesce', ['get', markerOpts.labelField], ''],
                        'text-size': 11,
                        'text-offset': [0, 1.1],
                        'text-anchor': 'top',
                        'text-allow-overlap': false,
                    },
                    paint: {
                        'text-color': currentTheme === 'dark' ? '#f3f3f1' : '#141414',
                        'text-halo-color': currentTheme === 'dark' ? '#141414' : '#ffffff',
                        'text-halo-width': 1.2,
                    },
                }, markerOpts.before);
                layerIds.push(labelId);
            }

            track(id, sourceId, layerIds);

            // Clic sobre un punto → callback con sus propiedades. El cursor cambia al pasar por encima.
            if (typeof markerOpts.onClick === 'function') {
                map.on('click', circleId, function (e) {
                    const feature = e.features && e.features[0];
                    if (feature) {
                        markerOpts.onClick(feature.properties || {}, e.lngLat);
                    }
                });
                map.on('mouseenter', circleId, function () { map.getCanvas().style.cursor = 'pointer'; });
                map.on('mouseleave', circleId, function () { map.getCanvas().style.cursor = ''; });
            }
        });
    };

    const flyTo = function (flyOpts) {
        map.flyTo(flyOpts || {});
    };

    const fitBounds = function (bounds, boundsOpts) {
        map.fitBounds(bounds, Object.assign({ padding: 48, duration: 800 }, boundsOpts || {}));
    };

    // Cambia el tratamiento claro/oscuro del raster y el fondo sin recrear el mapa.
    const setTheme = function (nextTheme) {
        const dark = nextTheme === 'dark';
        currentTheme = dark ? 'dark' : 'light';
        el.classList.remove('dismac-map-core--light', 'dismac-map-core--dark');
        el.classList.add('dismac-map-core--' + currentTheme);
        ready(function () {
            if (map.getLayer('background')) {
                map.setPaintProperty('background', 'background-color', dark ? '#141414' : '#f3f3f1');
            }
            if (map.getLayer('osm-raster')) {
                map.setPaintProperty('osm-raster', 'raster-brightness-max', dark ? 0.65 : 1);
                map.setPaintProperty('osm-raster', 'raster-saturation', dark ? -0.35 : 0);
                map.setPaintProperty('osm-raster', 'raster-contrast', dark ? -0.05 : 0);
            }
        });
    };

    const resize = function () {
        if (!disposed) {
            map.resize();
        }
    };

    // Libera el mapa (contexto WebGL, fuentes, listeners). Idempotente: seguro llamarlo dos veces.
    const dispose = function () {
        if (disposed) {
            return;
        }
        disposed = true;
        try {
            map.remove();
        } catch (error) {
            if (window.console && typeof window.console.debug === 'function') {
                window.console.debug('dismac-map-core: error al liberar el mapa', error);
            }
        }
    };

    return {
        map: map,
        fallback: false,
        ready: ready,
        addGeoJsonLayer: addGeoJsonLayer,
        addGeofenceLayer: addGeofenceLayer,
        addRouteLayer: addRouteLayer,
        addMarkers: addMarkers,
        removeLayer: removeLayer,
        flyTo: flyTo,
        fitBounds: fitBounds,
        fitToFeatures: function (data, fitOpts) { fitToFeatures(map, data, fitOpts); },
        setTheme: setTheme,
        resize: resize,
        dispose: dispose,
    };
}
