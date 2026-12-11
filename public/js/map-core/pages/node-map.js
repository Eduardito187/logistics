/**
 * node-map.js — Mapa de nodos de la red sobre dismac-map-core (Ola 1, MP-006).
 * ---------------------------------------------------------------------------
 * Plotea cada nodo de la red como un punto. Con WebGL usa MapLibre (núcleo dismac-map-core) con
 * clustering GPU (MP-006); sin WebGL cae automáticamente a Leaflet (misma experiencia que antes).
 *
 * CERO CDN: las teselas salen de config/maps.php (inyectadas por el blade); MapLibre y Leaflet están
 * vendorizados. Sin UUID visible: el popup muestra código/nombre/tipo/estado, no el id. Comentarios en
 * español, texto visible en inglés (lo arma el blade).
 */

import { createMap } from '../dismac-map-core.js';
import { addClusterLayer } from './cluster.js';
import { registerTileCache } from './tile-cache.js';

'use strict';

// Escapa texto para los popups (los datos vienen de la lectura, pero no rompemos el HTML).
function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

// Un nodo "activo" se pinta verde; el resto, gris.
function isActive(status) {
    return String(status || '').toLowerCase() === 'active';
}

/**
 * Monta el mapa de nodos. Idempotente por navegación SPA (DismacLive libera el mapa al salir).
 *
 * @param {{containerId: string, component: object, data: object, labels: object}} opts
 */
export function initNodeMap(opts) {
    opts = opts || {};
    const container = document.getElementById(opts.containerId);
    if (!container) {
        return; // navegamos a otra página: no hay mapa que montar
    }

    const data = opts.data || {};
    const labels = opts.labels || {};
    const nodes = Array.isArray(data.nodes) ? data.nodes : [];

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
        center: [-64.9, -16.5],
        zoom: 5,
        ariaLabel: labels.mapAria || 'Network nodes map',
    });

    // Sin WebGL: el núcleo no crea mapa (ctrl.fallback). Dibujamos el mapa Leaflet de respaldo.
    if (ctrl.fallback) {
        initNodeMapLeaflet(container, nodes, data, live);
        return;
    }

    live.onDispose(function () { ctrl.dispose(); });
    const maplibregl = window.maplibregl;

    const features = [];
    nodes.forEach(function (n) {
        const lng = Number(n.lng);
        const lat = Number(n.lat);
        if (!Number.isFinite(lng) || !Number.isFinite(lat)) {
            return;
        }
        features.push({
            type: 'Feature',
            geometry: { type: 'Point', coordinates: [lng, lat] },
            properties: {
                code: n.code, name: n.name, type: n.type, status: n.status,
                url: n.url || '', active: isActive(n.status) ? 1 : 0,
            },
        });
    });
    const fc = { type: 'FeatureCollection', features: features };

    ctrl.ready(function () {
        const cluster = addClusterLayer(ctrl.map, maplibregl, 'network-nodes', fc, {
            // Verde si el nodo está activo, gris si no (coloreo data-driven sobre la capa circle GPU).
            pointColorExpression: ['case', ['==', ['get', 'active'], 1], '#16a34a', '#9a9a9a'],
            radius: 7,
            onClick: function (props, lngLat) {
                const title = props.url
                    ? '<a href="' + escapeHtml(props.url) + '"><strong>' + escapeHtml(props.code) + '</strong></a>'
                    : '<strong>' + escapeHtml(props.code) + '</strong>';
                new maplibregl.Popup({ closeButton: true, closeOnClick: true })
                    .setLngLat(lngLat)
                    .setHTML(
                        title + '<br>' + escapeHtml(props.name) + '<br>'
                        + '<span style="font-size:11px;color:#6b7280">'
                        + escapeHtml(props.type) + ' · ' + escapeHtml(props.status) + '</span>'
                    )
                    .addTo(ctrl.map);
            },
        });
        live.onDispose(function () { cluster.dispose(); });

        if (features.length) {
            ctrl.fitToFeatures(fc, { maxZoom: 12 });
        }
    });

    // El contenedor puede estar oculto al crearse; recalcular tamaño cuando ya es visible.
    live.timeout(300, function () { ctrl.resize(); });
}

/**
 * Respaldo Leaflet (sin WebGL): porta la lógica previa de node-map.blade.php. Marcadores circulares con
 * popup y auto-zoom. Usa los helpers globales window.L y window.DismacMaps (vendorizados, CERO CDN).
 */
function initNodeMapLeaflet(container, nodes, data, live) {
    const L = window.L;
    if (!L) {
        return;
    }

    if (container._dismacLeaflet) {
        try { container._dismacLeaflet.remove(); } catch (error) { /* noop */ }
        container._dismacLeaflet = null;
    }

    const map = L.map(container).setView([-16.5, -68.15], 6); // Bolivia
    container._dismacLeaflet = map;
    live.onDispose(function () { try { map.remove(); } catch (error) { /* noop */ } container._dismacLeaflet = null; });

    const tiles = window.DismacMaps ? window.DismacMaps.tileLayer(L, {
        url: data.tileUrl || null,
        attribution: data.tileAttribution || '&copy; OpenStreetMap',
        maxZoom: typeof data.tileMaxZoom === 'number' ? data.tileMaxZoom : 19,
    }) : null;
    if (tiles) { tiles.addTo(map); }

    const colorFor = function (status) { return isActive(status) ? '#16a34a' : '#9a9a9a'; };
    const group = L.featureGroup().addTo(map);

    (nodes || []).forEach(function (n) {
        const lat = Number(n.lat);
        const lng = Number(n.lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
            return;
        }
        const marker = L.circleMarker([lat, lng], {
            radius: 8, color: colorFor(n.status), fillColor: colorFor(n.status), fillOpacity: 0.85, weight: 2,
        });
        const title = n.url
            ? '<a href="' + escapeHtml(n.url) + '"><strong>' + escapeHtml(n.code) + '</strong></a>'
            : '<strong>' + escapeHtml(n.code) + '</strong>';
        marker.bindPopup(
            title + '<br>' + escapeHtml(n.name) + '<br>'
            + '<span class="text-xs text-gray-500">' + escapeHtml(n.type) + ' · ' + escapeHtml(n.status) + '</span>'
        );
        marker.addTo(group);
    });

    if (group.getLayers().length) {
        try { map.fitBounds(group.getBounds().pad(0.2)); } catch (error) { /* noop */ }
    }

    if (window.DismacMaps && window.DismacMaps.keepSized) {
        window.DismacMaps.keepSized(map);
    }
}
