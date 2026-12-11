/**
 * coverage-map.js — Cockpit geográfico (zonas de cobertura + nodos) sobre dismac-map-core (Ola 1).
 * ------------------------------------------------------------------------------------------------
 * Migra la página "Geography" (CoverageMap) a MapLibre con respaldo automático a Leaflet (sin WebGL).
 * Con MapLibre materializa:
 *   - MP-002/008: zonas de cobertura como VOLÚMENES 3D (fill-extrusion), coloreadas por estado, y dibujo
 *     de un polígono nuevo + arrastre de vértices (edición vendor-free; la edición Geoman completa queda
 *     en el respaldo Leaflet).
 *   - MP-005: capas temáticas CONMUTABLES (zonas 3D, nodos, densidad de pedidos/heatmap) con un control
 *     de capas estilo GIS.
 *   - MP-006: nodos como clustering GPU (ver cluster.js).
 *
 * CERO CDN: teselas de config/maps.php, MapLibre/Leaflet vendorizados. Sin UUID visible. Comentarios en
 * español; el texto visible lo inyecta el blade (labels).
 */

import { createMap } from '../dismac-map-core.js';
import { addClusterLayer } from './cluster.js';
import { createServiceAreas } from './service-areas.js';
import { createShipmentArcs } from '../deckgl/shipment-arcs.js';
import { registerTileCache } from './tile-cache.js';

'use strict';

function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function isActive(status) {
    return String(status || '').toLowerCase() === 'active';
}

// Parsea un GeoJSON (string u objeto) y devuelve su geometría si trae coordenadas usables; si no, null.
function safeGeometry(raw) {
    let gj = raw;
    if (typeof raw === 'string') {
        if (!raw) {
            return null;
        }
        try { gj = JSON.parse(raw); } catch (error) { return null; }
    }
    if (!gj || typeof gj !== 'object') {
        return null;
    }
    const geom = gj.type === 'Feature' ? gj.geometry : gj;
    if (!geom || !Array.isArray(geom.coordinates) || geom.coordinates.length === 0) {
        return null;
    }
    return geom;
}

// Extrae el anillo exterior [[lng,lat],...] de un GeoJSON de polígono (abierto, sin el punto de cierre).
function ringFromGeo(raw) {
    const geom = safeGeometry(raw);
    if (!geom) {
        return [];
    }
    let ring = [];
    if (geom.type === 'Polygon') {
        ring = geom.coordinates[0] || [];
    } else if (geom.type === 'MultiPolygon') {
        ring = (geom.coordinates[0] && geom.coordinates[0][0]) || [];
    }
    const out = [];
    for (let i = 0; i < ring.length; i++) {
        const p = ring[i];
        if (Array.isArray(p) && Number.isFinite(Number(p[0])) && Number.isFinite(Number(p[1]))) {
            out.push([Number(p[0]), Number(p[1])]);
        }
    }
    // Quitar el punto de cierre duplicado (para editar vértices sin un vértice "fantasma" encima del primero).
    if (out.length > 1) {
        const a = out[0];
        const b = out[out.length - 1];
        if (a[0] === b[0] && a[1] === b[1]) {
            out.pop();
        }
    }
    return out;
}

/**
 * Monta el cockpit geográfico. Idempotente por navegación SPA.
 *
 * @param {{containerId: string, wire: object, component: object, data: object, labels: object}} opts
 */
export function initCoverageMap(opts) {
    opts = opts || {};
    const container = document.getElementById(opts.containerId);
    if (!container) {
        return;
    }

    const data = opts.data || {};
    const labels = opts.labels || {};
    const wire = opts.wire || null;
    let zones = Array.isArray(data.zones) ? data.zones : [];
    const nodes = Array.isArray(data.nodes) ? data.nodes : [];
    const demand = Array.isArray(data.demand) ? data.demand : [];
    // Flujos de envíos origen→destino entre nodos (CT-002), para los arcos deck.gl.
    const flows = Array.isArray(data.flows) ? data.flows : [];

    // Caché offline de teselas (MP-010): registra el SW self-host si el blade pasó su URL.
    if (data.swUrl) {
        registerTileCache(data.swUrl);
    }

    const live = window.DismacLive
        ? window.DismacLive.session({ el: container, component: opts.component })
        : { onDispose: function () {}, timeout: function (ms, fn) { return window.setTimeout(fn, ms); } };

    const ctrl = createMap(container, {
        tileUrl: data.tileUrl,
        attribution: data.tileAttribution,
        maxZoom: typeof data.tileMaxZoom === 'number' ? data.tileMaxZoom : 19,
        center: [-68.15, -16.5], // La Paz / Bolivia
        zoom: 11,
        pitch: 45, // Inclinado de entrada para que se lean los volúmenes 3D de las zonas (MP-002).
        ariaLabel: labels.mapAria || 'Coverage and nodes map',
    });

    // Sin WebGL: respaldo Leaflet con la experiencia previa (incluye el editor Geoman completo).
    if (ctrl.fallback) {
        initCoverageMapLeaflet(container, { zones: zones, nodes: nodes }, data, labels, wire, live);
        return;
    }

    live.onDispose(function () { ctrl.dispose(); });
    const map = ctrl.map;
    const maplibregl = window.maplibregl;

    // ----- Zonas de cobertura como volúmenes 3D (MP-002/008): activas en rojo de marca, inactivas en gris.
    const zonesToFeatures = function (list, active) {
        const features = [];
        (list || []).forEach(function (z) {
            if (!!z.active !== active) {
                return;
            }
            const geom = safeGeometry(z.geojson);
            if (!geom) {
                return;
            }
            features.push({ type: 'Feature', geometry: geom, properties: { name: z.name } });
        });
        return { type: 'FeatureCollection', features: features };
    };

    const renderZones = function (list) {
        ctrl.addGeofenceLayer('zones-active', zonesToFeatures(list, true), {
            color: '#E2231A', outlineColor: '#E2231A', height: 160, opacity: 0.4,
        });
        ctrl.addGeofenceLayer('zones-inactive', zonesToFeatures(list, false), {
            color: '#9a9a9a', outlineColor: '#9a9a9a', height: 90, opacity: 0.3,
        });
    };

    // FeatureCollection de TODAS las zonas con geometría (para encuadrar).
    const allZonesFc = function (list) {
        const features = [];
        (list || []).forEach(function (z) {
            const geom = safeGeometry(z.geojson);
            if (geom) {
                features.push({ type: 'Feature', geometry: geom, properties: {} });
            }
        });
        return { type: 'FeatureCollection', features: features };
    };

    // ----- Nodos (capa conmutable) con clustering GPU (MP-006).
    const nodeFeatures = [];
    nodes.forEach(function (n) {
        const lng = Number(n.lng);
        const lat = Number(n.lat);
        if (!Number.isFinite(lng) || !Number.isFinite(lat)) {
            return;
        }
        nodeFeatures.push({
            type: 'Feature', geometry: { type: 'Point', coordinates: [lng, lat] },
            properties: { code: n.code, name: n.name, type: n.type, status: n.status, url: n.url || '', active: isActive(n.status) ? 1 : 0 },
        });
    });

    // ----- Densidad de pedidos / heatmap (MP-005): puntos de entrega recientes.
    const demandFeatures = [];
    demand.forEach(function (d) {
        const lng = Number(d.lng);
        const lat = Number(d.lat);
        if (Number.isFinite(lng) && Number.isFinite(lat)) {
            demandFeatures.push({ type: 'Feature', geometry: { type: 'Point', coordinates: [lng, lat] }, properties: {} });
        }
    });

    let nodesCluster = null;
    // Áreas de servicio (MP-007) y arcos de envíos (CT-002): se crean con el estilo cargado.
    let serviceAreas = null;
    let serviceAreasOn = false;
    let arcs = null;

    ctrl.ready(function () {
        renderZones(zones);

        nodesCluster = addClusterLayer(map, maplibregl, 'coverage-nodes', { type: 'FeatureCollection', features: nodeFeatures }, {
            pointColorExpression: ['case', ['==', ['get', 'active'], 1], '#16a34a', '#9a9a9a'],
            radius: 7,
            onClick: function (props, lngLat) {
                const title = props.url
                    ? '<a href="' + escapeHtml(props.url) + '"><strong>' + escapeHtml(props.code) + '</strong></a>'
                    : '<strong>' + escapeHtml(props.code) + '</strong>';
                new maplibregl.Popup({ closeButton: true })
                    .setLngLat(lngLat)
                    .setHTML(title + '<br>' + escapeHtml(props.name) + '<br><span style="font-size:11px;color:#6b7280">'
                        + escapeHtml(props.type) + ' · ' + escapeHtml(props.status) + '</span>')
                    .addTo(map);
                // Si la capa de áreas de servicio está activa, pinta la isócrona aproximada del nodo clicado.
                if (serviceAreasOn && serviceAreas) {
                    serviceAreas.showForNode({ lng: lngLat.lng, lat: lngLat.lat });
                }
            },
        });
        live.onDispose(function () { if (nodesCluster) { nodesCluster.dispose(); } });

        // Áreas de servicio aproximadas (MP-007): bajo la capa de nodos para no tapar los puntos.
        serviceAreas = createServiceAreas(map, { beforeId: 'coverage-nodes__clusters' });
        serviceAreas.setVisible(false);
        live.onDispose(function () { if (serviceAreas) { serviceAreas.dispose(); } });

        // Arcos de envíos origen→destino (CT-002, deck.gl self-host). Inertes si deck.gl no está vendorizado.
        arcs = createShipmentArcs(map, live);
        if (arcs.available) {
            arcs.setData(flows);
            arcs.setVisible(false);
        }

        // Heatmap de densidad (oculto de entrada para no tapar las zonas; se activa desde el control de capas).
        map.addSource('demand__src', { type: 'geojson', data: { type: 'FeatureCollection', features: demandFeatures } });
        map.addLayer({
            id: 'demand-heat',
            type: 'heatmap',
            source: 'demand__src',
            layout: { visibility: 'none' },
            paint: {
                'heatmap-radius': 22,
                'heatmap-opacity': 0.75,
                'heatmap-intensity': 1,
                'heatmap-color': [
                    'interpolate', ['linear'], ['heatmap-density'],
                    0, 'rgba(0,0,0,0)',
                    0.2, '#2563eb',
                    0.4, '#22c55e',
                    0.6, '#eab308',
                    0.8, '#f97316',
                    1, '#E2231A',
                ],
            },
        });

        // Control de capas conmutables (MP-005) + botón de dibujo (MP-008). Accesible (checkboxes/botón nativos).
        addLayerControl(map, labels, {
            onToggleZones: function (visible) { setZonesVisible(map, visible); },
            onToggleNodes: function (visible) { if (nodesCluster) { nodesCluster.setVisible(visible); } },
            onToggleHeat: function (visible) {
                if (map.getLayer('demand-heat')) {
                    map.setLayoutProperty('demand-heat', 'visibility', visible ? 'visible' : 'none');
                }
            },
            hasHeat: demandFeatures.length > 0,
            // Áreas de servicio (MP-007): al activar, se pide clicar un nodo; al desactivar, se limpian.
            onToggleServiceAreas: function (visible) {
                serviceAreasOn = visible;
                if (serviceAreas) {
                    serviceAreas.setVisible(visible);
                    if (!visible) { serviceAreas.clear(); }
                }
            },
            hasServiceAreas: nodeFeatures.length > 0,
            // Arcos de flujos de envíos (CT-002): solo si deck.gl está disponible y hay flujos.
            onToggleFlows: function (visible) { if (arcs && arcs.available) { arcs.setVisible(visible); } },
            hasFlows: !!(arcs && arcs.available) && flows.length > 0,
            onDraw: function () { draw.start(); },
        });

        // Encuadra a las zonas; si no hay, a los nodos.
        const zfc = allZonesFc(zones);
        if (zfc.features.length) {
            ctrl.fitToFeatures(zfc, { maxZoom: 14 });
        } else if (nodeFeatures.length) {
            ctrl.fitToFeatures({ type: 'FeatureCollection', features: nodeFeatures }, { maxZoom: 12 });
        }
    });

    // ----- Editor vendor-free de polígono (dibujo nuevo + arrastre de vértices) — MP-008.
    const draw = createDrawController(map, live, function (coords) {
        if (!wire) {
            return;
        }
        // Empuja al servidor el polígono dibujado como GeoJSON Feature (anillo cerrado).
        try { wire.set('drawnGeoJson', JSON.stringify(drawnFeature(coords)), true); } catch (error) { /* noop */ }
    });
    live.onDispose(function () { draw.dispose(); });

    // ----- Eventos del servidor (Livewire) — mismos nombres que la versión Leaflet.
    if (wire) {
        wire.on('zone-loaded', function (ev) {
            const raw = Array.isArray(ev) ? (ev[0] && ev[0].geojson) : ev.geojson;
            const ring = ringFromGeo(raw);
            if (ring.length >= 3) {
                draw.load(ring);
                ctrl.fitToFeatures(safeGeometry(raw), { maxZoom: 15 });
            }
        });

        wire.on('focus-area', function (ev) {
            const list = Array.isArray(ev) ? (ev[0] && ev[0].geojsons) : ev.geojsons;
            if (!Array.isArray(list) || !list.length) {
                return;
            }
            const features = [];
            list.forEach(function (raw) {
                const geom = safeGeometry(raw);
                if (geom) {
                    features.push({ type: 'Feature', geometry: geom, properties: {} });
                }
            });
            if (features.length) {
                ctrl.fitToFeatures({ type: 'FeatureCollection', features: features }, { maxZoom: 14 });
            }
        });

        wire.on('focus-reset', function () {
            const zfc = allZonesFc(zones);
            if (zfc.features.length) {
                ctrl.fitToFeatures(zfc, { maxZoom: 14 });
            }
        });

        wire.on('zone-reset', function () { draw.clear(); });

        wire.on('zones-updated', function (ev) {
            const list = Array.isArray(ev) ? (ev[0] && ev[0].zones) : ev.zones;
            if (Array.isArray(list)) {
                zones = list;
                renderZones(zones);
            }
            draw.clear();
        });
    }

    live.timeout(300, function () { ctrl.resize(); });
}

// Construye un Feature de polígono (anillo cerrado) a partir de los vértices abiertos del editor.
function drawnFeature(coords) {
    const ring = coords.slice();
    if (ring.length && (ring[0][0] !== ring[ring.length - 1][0] || ring[0][1] !== ring[ring.length - 1][1])) {
        ring.push(ring[0]);
    }
    return { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [ring] } };
}

// Conmuta la visibilidad de las dos capas de zonas 3D (activas/inactivas) y sus contornos.
function setZonesVisible(map, visible) {
    const v = visible ? 'visible' : 'none';
    ['zones-active__extrusion', 'zones-active__outline', 'zones-inactive__extrusion', 'zones-inactive__outline']
        .forEach(function (layerId) {
            if (map.getLayer(layerId)) {
                map.setLayoutProperty(layerId, 'visibility', v);
            }
        });
}

/**
 * Control de capas estilo GIS (MP-005): checkboxes para conmutar zonas 3D / nodos / heatmap, más un botón
 * para iniciar el dibujo de una zona (MP-008). Controles nativos (accesibles por teclado y lector de pantalla).
 */
function addLayerControl(map, labels, handlers) {
    const control = {
        onAdd: function () {
            const el = document.createElement('div');
            el.className = 'maplibregl-ctrl maplibregl-ctrl-group';
            el.style.cssText = 'padding:8px 10px;background:var(--dismac-map-panel,#fff);font:12px/1.4 system-ui,sans-serif;'
                + 'color:#111827;max-width:200px;';
            el.setAttribute('role', 'group');
            el.setAttribute('aria-label', labels.layersTitle || 'Layers');

            const title = document.createElement('div');
            title.textContent = labels.layersTitle || 'Layers';
            title.style.cssText = 'font-weight:700;margin-bottom:6px;';
            el.appendChild(title);

            const addToggle = function (labelText, checked, enabled, onChange) {
                const row = document.createElement('label');
                row.style.cssText = 'display:flex;align-items:center;gap:6px;margin:3px 0;cursor:pointer;'
                    + (enabled ? '' : 'opacity:.5;cursor:not-allowed;');
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = !!checked;
                cb.disabled = !enabled;
                cb.addEventListener('change', function () { onChange(cb.checked); });
                const span = document.createElement('span');
                span.textContent = labelText;
                row.appendChild(cb);
                row.appendChild(span);
                el.appendChild(row);
            };

            addToggle(labels.layerZones || 'Coverage zones', true, true, handlers.onToggleZones);
            addToggle(labels.layerNodes || 'Nodes', true, true, handlers.onToggleNodes);
            addToggle(labels.layerHeat || 'Order density', false, handlers.hasHeat, handlers.onToggleHeat);
            addToggle(labels.layerServiceAreas || 'Service areas (approx.)', false, handlers.hasServiceAreas, handlers.onToggleServiceAreas);
            addToggle(labels.layerFlows || 'Shipment flows', false, handlers.hasFlows, handlers.onToggleFlows);

            // Pista de uso de las áreas de servicio: hay que elegir un nodo para centrar la isócrona.
            const hint = document.createElement('p');
            hint.textContent = labels.serviceAreasHint || 'Enable, then click a node to show its reach.';
            hint.style.cssText = 'margin:4px 0 0;font-size:10px;color:#6b7280;';
            el.appendChild(hint);

            const drawBtn = document.createElement('button');
            drawBtn.type = 'button';
            drawBtn.textContent = labels.drawZone || 'Draw zone';
            drawBtn.style.cssText = 'margin-top:8px;width:100%;padding:5px 8px;border-radius:6px;border:1px solid #E2231A;'
                + 'background:#E2231A;color:#fff;font-weight:600;cursor:pointer;';
            drawBtn.addEventListener('click', function () { handlers.onDraw(); });
            el.appendChild(drawBtn);

            // No propagar gestos del mapa al interactuar con el control.
            el.addEventListener('mousedown', function (e) { e.stopPropagation(); });
            el.addEventListener('dblclick', function (e) { e.stopPropagation(); });

            this._el = el;
            return el;
        },
        onRemove: function () {
            if (this._el && this._el.parentNode) {
                this._el.parentNode.removeChild(this._el);
            }
        },
    };
    map.addControl(control, 'top-left');
    return control;
}

/**
 * Editor vendor-free de un polígono sobre MapLibre: dibujo por clics (doble clic cierra) y arrastre de
 * vértices. No usa ningún plugin externo (la edición Geoman completa vive en el respaldo Leaflet). Empuja
 * cada cambio al servidor vía el callback onChange(coords).
 */
function createDrawController(map, live, onChange) {
    const fillSrc = 'draw-fill__src';
    const vertSrc = 'draw-vert__src';
    let coords = [];      // vértices abiertos [lng,lat]
    let drawing = false;  // true mientras se dibuja un polígono nuevo
    let dragIndex = -1;   // índice del vértice que se está arrastrando (-1 = ninguno)

    const ensureSources = function () {
        if (!map.getSource(fillSrc)) {
            map.addSource(fillSrc, { type: 'geojson', data: emptyFc() });
            map.addLayer({ id: 'draw-fill', type: 'fill', source: fillSrc, paint: { 'fill-color': '#E2231A', 'fill-opacity': 0.15 } });
            map.addLayer({ id: 'draw-line', type: 'line', source: fillSrc, paint: { 'line-color': '#E2231A', 'line-width': 2 } });
        }
        if (!map.getSource(vertSrc)) {
            map.addSource(vertSrc, { type: 'geojson', data: emptyFc() });
            map.addLayer({
                id: 'draw-verts', type: 'circle', source: vertSrc,
                paint: { 'circle-radius': 6, 'circle-color': '#ffffff', 'circle-stroke-color': '#E2231A', 'circle-stroke-width': 2 },
            });
        }
    };

    const emptyFc = function () { return { type: 'FeatureCollection', features: [] }; };

    const render = function () {
        ensureSources();
        // Relleno/contorno: polígono si hay >=3 vértices, si no una línea.
        const fillData = coords.length >= 3
            ? { type: 'Feature', geometry: { type: 'Polygon', coordinates: [coords.concat([coords[0]])] }, properties: {} }
            : { type: 'Feature', geometry: { type: 'LineString', coordinates: coords }, properties: {} };
        map.getSource(fillSrc).setData(coords.length ? fillData : emptyFc());
        // Vértices.
        map.getSource(vertSrc).setData({
            type: 'FeatureCollection',
            features: coords.map(function (c, i) {
                return { type: 'Feature', geometry: { type: 'Point', coordinates: c }, properties: { i: i } };
            }),
        });
    };

    // Clic: agrega un vértice mientras se dibuja.
    const onClick = function (e) {
        if (!drawing) {
            return;
        }
        coords.push([e.lngLat.lng, e.lngLat.lat]);
        render();
    };

    // Doble clic: cierra el polígono (el zoom por doble clic se desactiva al entrar en modo dibujo).
    const onDblClick = function (e) {
        if (!drawing) {
            return;
        }
        e.preventDefault();
        drawing = false;
        try { map.doubleClickZoom.enable(); } catch (error) { /* noop */ }
        map.getCanvas().style.cursor = '';
        if (coords.length >= 3) {
            render();
            onChange(coords.slice());
        }
    };

    // Arrastre de un vértice existente: mousedown en la capa de vértices.
    const onVertDown = function (e) {
        if (drawing) {
            return;
        }
        const f = e.features && e.features[0];
        if (!f) {
            return;
        }
        e.preventDefault();
        dragIndex = typeof f.properties.i === 'number' ? f.properties.i : Number(f.properties.i);
        map.dragPan.disable();
        map.getCanvas().style.cursor = 'grabbing';
    };

    const onMouseMove = function (e) {
        if (dragIndex < 0) {
            return;
        }
        coords[dragIndex] = [e.lngLat.lng, e.lngLat.lat];
        render();
    };

    const onMouseUp = function () {
        if (dragIndex < 0) {
            return;
        }
        dragIndex = -1;
        map.dragPan.enable();
        map.getCanvas().style.cursor = '';
        onChange(coords.slice());
    };

    const onVertEnter = function () { if (!drawing) { map.getCanvas().style.cursor = 'move'; } };
    const onVertLeave = function () { if (dragIndex < 0 && !drawing) { map.getCanvas().style.cursor = ''; } };

    // Los handlers por capa ('draw-verts') se registran aunque la capa aún no exista: MapLibre los liga en
    // cuanto se agrega. Las fuentes/capas se crean de forma perezosa (render/start/load), ya con el estilo
    // cargado, para no llamar addSource antes del evento 'load' (lanzaría "Style is not done loading").
    map.on('click', onClick);
    map.on('dblclick', onDblClick);
    map.on('mousedown', 'draw-verts', onVertDown);
    map.on('mousemove', onMouseMove);
    map.on('mouseup', onMouseUp);
    map.on('mouseenter', 'draw-verts', onVertEnter);
    map.on('mouseleave', 'draw-verts', onVertLeave);

    return {
        // Inicia el dibujo de un polígono NUEVO (descarta el anterior). Desactiva el zoom por doble clic
        // mientras se dibuja (el doble clic cierra el polígono).
        start: function () {
            coords = [];
            drawing = true;
            dragIndex = -1;
            try { map.doubleClickZoom.disable(); } catch (error) { /* noop */ }
            map.getCanvas().style.cursor = 'crosshair';
            render();
        },
        // Carga un anillo existente para editar sus vértices (arrastre), sin estar en modo dibujo.
        load: function (ring) {
            coords = (ring || []).slice();
            drawing = false;
            dragIndex = -1;
            render();
        },
        clear: function () {
            coords = [];
            drawing = false;
            dragIndex = -1;
            if (map.getSource(fillSrc)) { map.getSource(fillSrc).setData(emptyFc()); }
            if (map.getSource(vertSrc)) { map.getSource(vertSrc).setData(emptyFc()); }
        },
        dispose: function () {
            map.off('click', onClick);
            map.off('dblclick', onDblClick);
            map.off('mousedown', 'draw-verts', onVertDown);
            map.off('mousemove', onMouseMove);
            map.off('mouseup', onMouseUp);
            map.off('mouseenter', 'draw-verts', onVertEnter);
            map.off('mouseleave', 'draw-verts', onVertLeave);
        },
    };
}

/**
 * Respaldo Leaflet (sin WebGL): porta la lógica previa de coverage-map.blade.php — zonas, nodos y el
 * editor Geoman completo. Usa window.L / window.DismacMaps (vendorizados, CERO CDN).
 */
function initCoverageMapLeaflet(container, payload, data, labels, wire, live) {
    const L = window.L;
    if (!L) {
        return;
    }

    let zones = Array.isArray(payload.zones) ? payload.zones : [];
    const nodes = Array.isArray(payload.nodes) ? payload.nodes : [];
    const zonesLabel = labels.layerZones || 'Coverage Zones';
    const nodesLabel = labels.layerNodes || 'Nodes';

    if (container._dismacLeaflet) {
        try { container._dismacLeaflet.remove(); } catch (error) { /* noop */ }
        container._dismacLeaflet = null;
    }

    const map = L.map(container).setView([-16.5, -68.15], 11);
    container._dismacLeaflet = map;
    live.onDispose(function () { try { map.remove(); } catch (error) { /* noop */ } container._dismacLeaflet = null; });
    if (window.DismacMaps && window.DismacMaps.keepSized) { window.DismacMaps.keepSized(map); }

    const tiles = window.DismacMaps ? window.DismacMaps.tileLayer(L, {
        url: data.tileUrl || null,
        attribution: data.tileAttribution || '&copy; OpenStreetMap',
        maxZoom: typeof data.tileMaxZoom === 'number' ? data.tileMaxZoom : 19,
    }) : null;
    if (tiles) { tiles.addTo(map); }

    const safeGeo = function (raw) {
        if (!raw || typeof raw !== 'string') { return null; }
        let gj;
        try { gj = JSON.parse(raw); } catch (error) { return null; }
        const geom = gj && (gj.geometry || gj);
        if (!geom || !Array.isArray(geom.coordinates) || geom.coordinates.length === 0) { return null; }
        return gj;
    };
    const safeFit = function (layer, fitOpts) {
        try {
            const b = layer.getBounds();
            if (b && b.isValid()) { map.fitBounds(b.pad(0.2), fitOpts || {}); }
        } catch (error) { /* noop */ }
    };
    const nodeColor = function (status) { return isActive(status) ? '#16a34a' : '#9a9a9a'; };

    const zonesLayer = L.featureGroup().addTo(map);
    let editLayer = null;

    const renderZones = function (list) {
        zonesLayer.clearLayers();
        (list || []).forEach(function (z) {
            const g = safeGeo(z.geojson);
            if (!g) { return; }
            try {
                L.geoJSON(g, { style: { color: z.active ? '#E2231A' : '#9a9a9a', weight: 2, fillColor: '#E2231A', fillOpacity: 0.12 } })
                    .bindPopup('<strong>' + escapeHtml(z.name) + '</strong>').addTo(zonesLayer);
            } catch (error) { /* noop */ }
        });
        if (zonesLayer.getLayers().length) { safeFit(zonesLayer); }
    };

    const nodesLayer = L.featureGroup().addTo(map);
    (nodes || []).forEach(function (n) {
        const lat = Number(n.lat);
        const lng = Number(n.lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) { return; }
        const marker = L.circleMarker([lat, lng], { radius: 7, color: nodeColor(n.status), fillColor: nodeColor(n.status), fillOpacity: 0.85, weight: 2 });
        const title = n.url
            ? '<a href="' + escapeHtml(n.url) + '"><strong>' + escapeHtml(n.code) + '</strong></a>'
            : '<strong>' + escapeHtml(n.code) + '</strong>';
        marker.bindPopup(title + '<br>' + escapeHtml(n.name) + '<br><span class="text-xs text-gray-500">' + escapeHtml(n.type) + ' · ' + escapeHtml(n.status) + '</span>');
        marker.addTo(nodesLayer);
    });

    const overlays = {};
    overlays[zonesLabel] = zonesLayer;
    overlays[nodesLabel] = nodesLayer;
    L.control.layers(null, overlays, { collapsed: false }).addTo(map);

    renderZones(zones);
    if (!zonesLayer.getLayers().length && nodesLayer.getLayers().length) { safeFit(nodesLayer); }

    try { map.pm.setLang('en'); } catch (error) { /* noop */ }
    try {
        map.pm.addControls({
            position: 'topleft',
            drawMarker: false, drawPolyline: false, drawCircle: false, drawCircleMarker: false,
            drawRectangle: false, drawText: false, cutPolygon: false, rotateMode: false, dragMode: false,
        });
    } catch (error) { /* noop */ }

    const pushDrawn = function (layer) {
        if (!wire) { return; }
        try { wire.set('drawnGeoJson', JSON.stringify(layer.toGeoJSON()), true); } catch (error) { /* noop */ }
    };

    map.on('pm:create', function (e) {
        if (editLayer) { try { map.removeLayer(editLayer); } catch (error) { /* noop */ } }
        editLayer = e.layer;
        pushDrawn(editLayer);
        editLayer.on('pm:edit', function () { pushDrawn(editLayer); });
    });

    if (wire) {
        wire.on('zone-loaded', function (ev) {
            const raw = Array.isArray(ev) ? (ev[0] && ev[0].geojson) : ev.geojson;
            const gj = safeGeo(raw);
            if (editLayer) { try { map.removeLayer(editLayer); } catch (error) { /* noop */ } editLayer = null; }
            if (!gj) { return; }
            try {
                editLayer = L.geoJSON(gj, { style: { color: '#E2231A', weight: 3 } }).addTo(map);
                editLayer.eachLayer(function (l) {
                    if (l.pm) { l.pm.enable({ allowSelfIntersection: false }); l.on('pm:edit', function () { pushDrawn(l); }); }
                });
                safeFit(editLayer, { animate: true, duration: 0.8 });
            } catch (error) { /* noop */ }
        });

        wire.on('focus-area', function (ev) {
            const geojsons = Array.isArray(ev) ? (ev[0] && ev[0].geojsons) : ev.geojsons;
            if (!Array.isArray(geojsons) || !geojsons.length) { return; }
            try {
                const group = L.featureGroup();
                geojsons.forEach(function (raw) {
                    const gj = safeGeo(raw);
                    if (gj) { try { L.geoJSON(gj).addTo(group); } catch (error) { /* noop */ } }
                });
                if (group.getLayers().length) { safeFit(group, { animate: true, duration: 0.8 }); }
            } catch (error) { /* noop */ }
        });

        wire.on('focus-reset', function () {
            if (zonesLayer.getLayers().length) { safeFit(zonesLayer, { animate: true, duration: 0.8 }); }
        });

        wire.on('zone-reset', function () {
            if (editLayer) { try { map.removeLayer(editLayer); } catch (error) { /* noop */ } editLayer = null; }
        });

        wire.on('zones-updated', function (ev) {
            const list = Array.isArray(ev) ? (ev[0] && ev[0].zones) : ev.zones;
            if (list) { zones = list; renderZones(zones); }
            if (editLayer) { try { map.removeLayer(editLayer); } catch (error) { /* noop */ } editLayer = null; }
        });
    }

    live.timeout(250, function () { try { map.invalidateSize(); } catch (error) { /* noop */ } });
}
