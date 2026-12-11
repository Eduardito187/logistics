/**
 * live-fleet-map.js — Cockpit de flota en vivo sobre dismac-map-core (Ola 1, MP-003/004).
 * ---------------------------------------------------------------------------------------
 * Mapa en vivo de toda la flota + panel de excepciones accionables. Con WebGL usa MapLibre (núcleo
 * dismac-map-core); sin WebGL cae automáticamente a Leaflet (la experiencia previa, intacta).
 *
 * MapLibre aporta:
 *   - MP-003: movimiento SUAVE de cada camión (interpolación entre pings), rumbo del ícono (heading) y
 *     ESTELA (trail) de las últimas posiciones.
 *   - MP-004: RUTA del día pegada a calles (tramo recorrido en negro, por recorrer en rojo), PARADAS
 *     numeradas y resaltado de OFF-ROUTE (el camión coloreado cuando su GPS se aleja de la ruta).
 *
 * El refresco es por polling (DismacLive): cada 10 s vuelve a pedir posiciones y excepciones. CERO CDN:
 * teselas de config/maps.php; MapLibre/Leaflet vendorizados. OSRM es un servicio de ruteo (host
 * configurable), no un CDN de teselas. Sin UUID visible: la placa se resuelve server-side. Comentarios en
 * español; el texto visible lo inyecta el blade (labels).
 */

import { createMap } from '../dismac-map-core.js';
import { createTimeLapse } from './time-lapse.js';
import { registerTileCache } from './tile-cache.js';

'use strict';

function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

// Antigüedad legible a partir de minutos (fallback '—'). labels.justNow/m/h vienen traducidos del blade.
function ageText(m, labels) {
    if (m == null || m < 0) { return '—'; }
    if (m < 1) { return labels.justNow || 'just now'; }
    if (m < 60) { return m + (labels.m || 'm'); }
    const h = Math.floor(m / 60);
    const r = m % 60;
    return r ? (h + (labels.h || 'h') + ' ' + r + (labels.m || 'm')) : (h + (labels.h || 'h'));
}

// Clases Tailwind del badge de severidad (el panel se arma en JS, sin el helper de badges de Filament).
function sevClass(color) {
    return ({
        danger: 'bg-red-100 text-red-700 dark:bg-red-500/20 dark:text-red-300',
        warning: 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
        info: 'bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300',
    })[color] || 'bg-gray-100 text-gray-700 dark:bg-gray-500/20 dark:text-gray-300';
}

// Índice del vértice de la ruta MÁS CERCANO a un punto (para ubicar el avance del camión sobre la ruta).
function nearestIndex(coords, point) {
    let best = 0;
    let bestD = Infinity;
    for (let i = 0; i < coords.length; i++) {
        const dLat = coords[i][0] - point[0];
        const dLng = coords[i][1] - point[1];
        const d = dLat * dLat + dLng * dLng;
        if (d < bestD) { bestD = d; best = i; }
    }
    return best;
}

/**
 * Panel de excepciones (DOM puro, común a ambos motores). Arma el HTML y engancha los handlers:
 * Acknowledge (onAck) y drill-down al vehículo (onFocus). ctx = {labels, onFocus, onAck}.
 */
function renderExceptionsPanel(panel, exceptions, ctx) {
    const labels = ctx.labels;
    const alerts = (exceptions && exceptions.alerts) || [];
    const idle = (exceptions && exceptions.idle) || [];
    let html = '';

    html += '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + escapeHtml(labels.exceptions) + '</h3>';

    if (!alerts.length && !idle.length) {
        html += '<p class="mt-3 text-sm text-gray-500 dark:text-gray-400">' + escapeHtml(labels.allClear) + '</p>';
        panel.innerHTML = html;
        return;
    }

    html += '<p class="mt-3 text-xs font-medium uppercase tracking-wide text-gray-400">'
        + escapeHtml(labels.unackAlerts) + ' (' + alerts.length + ')</p>';
    html += '<ul class="mt-1 divide-y divide-gray-100 dark:divide-white/5">';
    alerts.forEach(function (a, i) {
        html += '<li class="flex items-start justify-between gap-2 py-2">'
            + '<button type="button" data-focus-alert="' + i + '" class="min-w-0 flex-1 text-left">'
            + '<span class="block truncate text-sm font-medium text-gray-800 dark:text-gray-100">' + escapeHtml(a.vehicle) + '</span>'
            + '<span class="mt-0.5 inline-flex items-center gap-1">'
            + '<span class="rounded px-1.5 py-0.5 text-[10px] font-semibold ' + sevClass(a.severity_color) + '">' + escapeHtml(a.severity_label) + '</span>'
            + '<span class="text-xs text-gray-500 dark:text-gray-400">' + escapeHtml(a.type) + '</span>'
            + '</span>'
            + '<span class="mt-0.5 block text-[11px] text-gray-400">' + escapeHtml(ageText(a.age_minutes, labels)) + '</span>'
            + '</button>'
            + '<button type="button" data-ack="' + escapeHtml(a.id) + '" class="shrink-0 rounded-md bg-green-600 px-2 py-1 text-xs font-medium text-white hover:bg-green-700">'
            + escapeHtml(labels.acknowledge) + '</button>'
            + '</li>';
    });
    html += '</ul>';

    html += '<p class="mt-4 text-xs font-medium uppercase tracking-wide text-gray-400">'
        + escapeHtml(labels.idleVehicles) + ' (' + idle.length + ')</p>';
    html += '<ul class="mt-1 divide-y divide-gray-100 dark:divide-white/5">';
    idle.forEach(function (v, i) {
        const state = v.idling ? labels.idling : labels.stopped;
        const dot = v.idling ? '#f59e0b' : '#6b7280';
        html += '<li class="py-2">'
            + '<button type="button" data-focus-idle="' + i + '" class="flex w-full items-center justify-between gap-2 text-left">'
            + '<span class="min-w-0 flex-1">'
            + '<span class="block truncate text-sm font-medium text-gray-800 dark:text-gray-100">' + escapeHtml(v.vehicle) + '</span>'
            + '<span class="mt-0.5 inline-flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">'
            + '<span style="display:inline-block;width:8px;height:8px;border-radius:9999px;background:' + dot + ';"></span>'
            + escapeHtml(state) + '</span>'
            + '</span>'
            + '<span class="shrink-0 text-[11px] text-gray-400">' + escapeHtml(ageText(v.age_minutes, labels)) + '</span>'
            + '</button>'
            + '</li>';
    });
    html += '</ul>';

    panel.innerHTML = html;

    panel.querySelectorAll('[data-ack]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            ctx.onAck(btn.getAttribute('data-ack'), btn);
        });
    });
    panel.querySelectorAll('[data-focus-alert]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const a = alerts[parseInt(btn.getAttribute('data-focus-alert'), 10)];
            if (a) { ctx.onFocus(a.vehicle_id, a.lat, a.lng); }
        });
    });
    panel.querySelectorAll('[data-focus-idle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const v = idle[parseInt(btn.getAttribute('data-focus-idle'), 10)];
            if (v) { ctx.onFocus(v.vehicle_id, v.lat, v.lng); }
        });
    });
}

/**
 * Monta el cockpit de flota en vivo. Idempotente por navegación SPA.
 *
 * @param {{containerId: string, panelId: string, wire: object, component: object, data: object, labels: object}} opts
 */
export function initLiveFleetMap(opts) {
    opts = opts || {};
    const container = document.getElementById(opts.containerId);
    const panel = document.getElementById(opts.panelId);
    if (!container || !panel) {
        return;
    }

    const data = opts.data || {};
    const labels = opts.labels || {};
    const wire = opts.wire || null;
    const plates = data.plates || {};
    const osrmHost = String(data.osrmHost || '').replace(/\/+$/, '');

    let positions = Array.isArray(data.positions) ? data.positions : [];
    let exceptions = data.exceptions || { alerts: [], idle: [] };

    const plate = function (id) { return plates[id] || '—'; };

    // Caché offline de teselas (MP-010): registra el SW self-host si el blade pasó su URL.
    if (data.swUrl) {
        registerTileCache(data.swUrl);
    }

    const live = window.DismacLive
        ? window.DismacLive.session({ el: container, component: opts.component })
        : { alive: true, onDispose: function () {}, timeout: function (ms, fn) { return window.setTimeout(fn, ms); },
            every: function () {}, call: function (invoke, onResult) { const r = invoke(); if (r && r.then) { r.then(onResult); } return r; } };

    const ctrl = createMap(container, {
        tileUrl: data.tileUrl,
        attribution: data.tileAttribution,
        maxZoom: typeof data.tileMaxZoom === 'number' ? data.tileMaxZoom : 19,
        center: [-68.15, -16.5],
        zoom: 11,
        ariaLabel: labels.mapAria || 'Live fleet map',
    });

    // El motor concreto rellena renderMap/focusVehicle; el panel y el polling son comunes.
    const engine = { renderMap: function () {}, focusVehicle: function () {} };

    // Acknowledge de una alerta (CommandBus server-side); al volver, refresca el panel.
    const onAck = function (id, btn) {
        live.call(function () { return wire.acknowledge(id); }, function (fresh) {
            exceptions = fresh || { alerts: [], idle: [] };
            renderPanel();
        }, function () { if (btn) { btn.disabled = false; } });
    };

    const renderPanel = function () {
        renderExceptionsPanel(panel, exceptions, {
            labels: labels,
            onFocus: function (vehicleId, lat, lng) { engine.focusVehicle(vehicleId, lat, lng); },
            onAck: onAck,
        });
    };

    if (ctrl.fallback) {
        initLeafletEngine(container, data, labels, wire, live, osrmHost, plate, engine,
            function () { return positions; }, function (p) { positions = p; });
    } else {
        initMapLibreEngine(ctrl, data, labels, wire, live, osrmHost, plate,
            function () { return positions; });
        engine.renderMap = ctrl.__fleetRenderMap;
        engine.focusVehicle = ctrl.__fleetFocusVehicle;
    }

    // Primer pintado.
    engine.renderMap();
    renderPanel();

    // Polling cada 10 s: posiciones + excepciones; sin solaparse ni correr con la pestaña oculta (DismacLive).
    live.every(10000, function () {
        return Promise.all([
            live.call(function () { return wire.positions(); }, function (fresh) {
                positions = fresh || [];
                engine.renderMap();
            }),
            live.call(function () { return wire.exceptions(); }, function (fresh) {
                exceptions = fresh || { alerts: [], idle: [] };
                renderPanel();
            }),
        ]);
    });
}

/**
 * Motor MapLibre: marcadores DOM animados (interpolación + rumbo), estela, ruta por calles, paradas y
 * off-route. Expone __fleetRenderMap / __fleetFocusVehicle en el controller para que el init los use.
 */
function initMapLibreEngine(ctrl, data, labels, wire, live, osrmHost, plate, getPositions) {
    const map = ctrl.map;
    const maplibregl = window.maplibregl;
    live.onDispose(function () { ctrl.dispose(); });

    const markers = {}; // vehicle_id → {marker, el, svgPath, cur:[lng,lat], animId, moving, offRoute}
    const trails = {};  // vehicle_id → [[lng,lat], ...] (estela, últimas posiciones)
    const stopMarkers = [];
    let routeTruck = null;
    let focusedOnRoute = null;
    let fitted = false;

    // Fuente/capa de estelas: una LineString por vehículo, color según movimiento, baja opacidad.
    const ensureTrailLayer = function () {
        if (!map.getSource('fleet-trails__src')) {
            map.addSource('fleet-trails__src', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
            map.addLayer({
                id: 'fleet-trails',
                type: 'line',
                source: 'fleet-trails__src',
                layout: { 'line-cap': 'round', 'line-join': 'round' },
                paint: { 'line-color': '#16a34a', 'line-width': 2, 'line-opacity': 0.5 },
            });
        }
    };

    const refreshTrails = function () {
        if (!map.getSource('fleet-trails__src')) { return; }
        const features = [];
        Object.keys(trails).forEach(function (id) {
            const line = trails[id];
            if (line && line.length >= 2) {
                features.push({ type: 'Feature', geometry: { type: 'LineString', coordinates: line }, properties: {} });
            }
        });
        map.getSource('fleet-trails__src').setData({ type: 'FeatureCollection', features: features });
    };

    // Elemento DOM del camión. OJO: MapLibre escribe `transform: translate(...)` SOBRE el elemento que se
    // le pasa al Marker para posicionarlo; por eso el giro por rumbo va en un div INTERNO (si rotáramos el
    // externo, pisaríamos el translate y el marcador quedaría clavado en 0,0). El externo solo recibe el
    // tamaño y el cursor; el interno lleva la flecha SVG y la rotación animada.
    const makeVehicleEl = function () {
        const el = document.createElement('div');
        el.style.cssText = 'width:24px;height:24px;cursor:pointer;';
        const inner = document.createElement('div');
        inner.style.cssText = 'width:24px;height:24px;transition:transform .35s ease-out;';
        inner.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">'
            + '<circle cx="12" cy="12" r="10" fill="rgba(255,255,255,.85)" stroke="#fff" stroke-width="1"></circle>'
            + '<path d="M12 4 L17 18 L12 14 L7 18 Z" fill="#16a34a"></path></svg>';
        el.appendChild(inner);
        return el;
    };

    const setVehicleStyle = function (state, moving, heading, offRoute) {
        const inner = state.el.firstChild;
        const path = inner && inner.querySelector('path');
        if (path) {
            path.setAttribute('fill', offRoute ? '#E2231A' : (moving ? '#16a34a' : '#6b7280'));
        }
        const h = (typeof heading === 'number' && isFinite(heading)) ? heading : 0;
        if (inner) {
            inner.style.transform = 'rotate(' + h + 'deg)';
        }
    };

    // Interpola el marcador de su posición actual a la nueva (MP-003: movimiento suave entre pings).
    const animateTo = function (state, to) {
        if (state.animId) { window.cancelAnimationFrame(state.animId); }
        const from = state.cur.slice();
        const t0 = (window.performance && performance.now) ? performance.now() : Date.now();
        const dur = 900;
        const step = function (now) {
            const k = Math.min(1, (now - t0) / dur);
            const lng = from[0] + (to[0] - from[0]) * k;
            const lat = from[1] + (to[1] - from[1]) * k;
            state.marker.setLngLat([lng, lat]);
            state.cur = [lng, lat];
            if (k < 1 && live.alive) {
                state.animId = window.requestAnimationFrame(step);
            } else {
                state.animId = null;
            }
        };
        state.animId = window.requestAnimationFrame(step);
    };

    // Rumbo calculado a partir del movimiento si el ping no lo trae (grados desde el norte).
    const bearing = function (from, to) {
        const toRad = Math.PI / 180;
        const y = Math.sin((to[0] - from[0]) * toRad) * Math.cos(to[1] * toRad);
        const x = Math.cos(from[1] * toRad) * Math.sin(to[1] * toRad)
            - Math.sin(from[1] * toRad) * Math.cos(to[1] * toRad) * Math.cos((to[0] - from[0]) * toRad);
        return (Math.atan2(y, x) / toRad + 360) % 360;
    };

    const popupHtml = function (p) {
        return '<strong>' + escapeHtml(plate(p.vehicle_id)) + '</strong><br>'
            + escapeHtml(p.moving ? labels.moving : labels.idle) + '<br>'
            + escapeHtml(labels.speed) + ': ' + escapeHtml(p.speed_kph != null ? p.speed_kph + ' km/h' : '—') + '<br>'
            + escapeHtml(labels.recordedAt) + ': ' + escapeHtml(p.recorded_at);
    };

    const renderMap = function () {
        ensureTrailLayer();
        const present = {};
        const pts = [];
        (getPositions() || []).forEach(function (p) {
            if (p.lng == null || p.lat == null) { return; }
            const target = [Number(p.lng), Number(p.lat)];
            if (!Number.isFinite(target[0]) || !Number.isFinite(target[1])) { return; }
            present[p.vehicle_id] = true;
            pts.push(target);

            // Estela: acumula las últimas posiciones por vehículo (tope 25 puntos).
            const trail = trails[p.vehicle_id] || (trails[p.vehicle_id] = []);
            const last = trail[trail.length - 1];
            if (!last || last[0] !== target[0] || last[1] !== target[1]) {
                trail.push(target);
                if (trail.length > 25) { trail.shift(); }
            }

            let state = markers[p.vehicle_id];
            const heading = (typeof p.heading === 'number') ? p.heading
                : (last ? bearing(last, target) : 0);

            if (!state) {
                const el = makeVehicleEl();
                const marker = new maplibregl.Marker({ element: el, rotationAlignment: 'map' })
                    .setLngLat(target)
                    .setPopup(new maplibregl.Popup({ closeButton: true }).setHTML(popupHtml(p)))
                    .addTo(map);
                el.addEventListener('click', function () { focusVehicle(p.vehicle_id, target[1], target[0]); });
                state = markers[p.vehicle_id] = { marker: marker, el: el, cur: target.slice(), animId: null };
            } else {
                state.marker.setPopup(new maplibregl.Popup({ closeButton: true }).setHTML(popupHtml(p)));
                animateTo(state, target);
            }
            setVehicleStyle(state, p.moving, heading, false);

            // El vehículo enfocado se dibuja SOBRE su ruta: oculta su marcador GPS crudo.
            state.el.style.display = (p.vehicle_id === focusedOnRoute) ? 'none' : '';
        });

        // Quita marcadores de vehículos que ya no están.
        Object.keys(markers).forEach(function (id) {
            if (!present[id]) {
                if (markers[id].animId) { window.cancelAnimationFrame(markers[id].animId); }
                markers[id].marker.remove();
                delete markers[id];
                delete trails[id];
            }
        });

        refreshTrails();

        // Encuadra la flota la PRIMERA vez que hay posiciones.
        if (!fitted && pts.length) {
            fitted = true;
            if (pts.length === 1) {
                map.easeTo({ center: pts[0], zoom: 13 });
            } else {
                ctrl.fitToFeatures({ type: 'FeatureCollection', features: pts.map(function (c) {
                    return { type: 'Feature', geometry: { type: 'Point', coordinates: c }, properties: {} };
                }) }, { maxZoom: 14 });
            }
        }
    };

    // ----- Drill-down a un vehículo (MP-004) -----
    const clearFocusLayers = function () {
        ['fleet-route-traveled', 'fleet-route-remaining', 'fleet-track'].forEach(function (id) { ctrl.removeLayer(id); });
        if (routeTruck) { routeTruck.remove(); routeTruck = null; }
        stopMarkers.splice(0).forEach(function (mk) { mk.remove(); });
    };

    const lineFc = function (coords) {
        return { type: 'Feature', geometry: { type: 'LineString', coordinates: coords }, properties: {} };
    };

    // Dibuja la RUTA del plan: recorrido en negro, por recorrer en rojo, camión SOBRE la ruta en el avance.
    const drawRoute = function (points, truck) {
        const coords = (points || []).map(function (p) { return [Number(p.lng), Number(p.lat)]; })
            .filter(function (c) { return Number.isFinite(c[0]) && Number.isFinite(c[1]); });
        if (coords.length < 2) {
            if (coords.length === 1) { map.easeTo({ center: coords[0], zoom: Math.max(map.getZoom(), 14) }); }
            return false;
        }
        // El avance = vértice más cercano a la posición del camión ([lat,lng] → [lng,lat]).
        const truckLngLat = (truck && truck.length === 2) ? [truck[1], truck[0]] : null;
        const k = truckLngLat ? nearestIndex(coords.map(function (c) { return [c[1], c[0]]; }), [truckLngLat[1], truckLngLat[0]]) : coords.length - 1;
        const traveled = coords.slice(0, k + 1);
        const remaining = coords.slice(k);
        if (traveled.length >= 2) {
            ctrl.addRouteLayer('fleet-route-traveled', lineFc(traveled), { color: '#111827', width: 5 });
        }
        if (remaining.length >= 2) {
            ctrl.addRouteLayer('fleet-route-remaining', lineFc(remaining), { color: '#E2231A', width: 4 });
        }
        // Off-route: si el GPS del camión está lejos del vértice de avance, lo marcamos (MP-004).
        let offRoute = false;
        if (truckLngLat) {
            const dLng = coords[k][0] - truckLngLat[0];
            const dLat = coords[k][1] - truckLngLat[1];
            offRoute = (dLng * dLng + dLat * dLat) > (0.003 * 0.003); // ~300 m aprox.
        }
        // Camión sobre la ruta (DOM marker).
        const truckEl = makeVehicleEl();
        truckEl.querySelector('path').setAttribute('fill', offRoute ? '#E2231A' : '#16a34a');
        routeTruck = new maplibregl.Marker({ element: truckEl }).setLngLat(coords[k]).addTo(map);
        ctrl.fitToFeatures(lineFc(coords), { maxZoom: 15 });
        return true;
    };

    // Dibuja la traza GPS cruda pegada a calles con OSRM /match; si falla, traza cruda.
    const drawTrack = function (points) {
        const latlngs = (points || []).map(function (p) { return [Number(p.lat), Number(p.lng)]; })
            .filter(function (c) { return Number.isFinite(c[0]) && Number.isFinite(c[1]); });
        if (latlngs.length < 2) {
            if (latlngs.length === 1) { map.easeTo({ center: [latlngs[0][1], latlngs[0][0]], zoom: Math.max(map.getZoom(), 14) }); }
            return;
        }
        const raw = function () {
            const coords = latlngs.map(function (c) { return [c[1], c[0]]; });
            ctrl.addRouteLayer('fleet-track', lineFc(coords), { color: '#E2231A', width: 4 });
            ctrl.fitToFeatures(lineFc(coords), { maxZoom: 15 });
        };

        // OSRM limita ~100 coordenadas: submuestreamos conservando extremos.
        const maxN = 100;
        let pts = latlngs;
        if (latlngs.length > maxN) {
            const stepN = (latlngs.length - 1) / (maxN - 1);
            pts = [];
            for (let i = 0; i < maxN; i++) { pts.push(latlngs[Math.round(i * stepN)]); }
        }
        const coordsParam = pts.map(function (p) { return p[1] + ',' + p[0]; }).join(';');
        const radiuses = pts.map(function () { return '25'; }).join(';');
        const url = osrmHost + '/match/v1/driving/' + coordsParam
            + '?geometries=geojson&overview=full&tidy=true&gaps=ignore&radiuses=' + radiuses;

        fetch(url)
            .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('match http ' + r.status)); })
            .then(function (res) {
                if (!live.alive) { return; }
                if (!res || res.code !== 'Ok' || !Array.isArray(res.matchings) || !res.matchings.length) {
                    throw new Error('match sin geometría');
                }
                let snapped = [];
                res.matchings.forEach(function (m) {
                    const line = m && m.geometry && m.geometry.coordinates;
                    if (Array.isArray(line)) { snapped = snapped.concat(line); }
                });
                if (snapped.length < 2) { throw new Error('match vacío'); }
                ctrl.addRouteLayer('fleet-track', lineFc(snapped), { color: '#E2231A', width: 4 });
                ctrl.fitToFeatures(lineFc(snapped), { maxZoom: 15 });
            })
            .catch(function () { if (live.alive) { raw(); } });
    };

    // Paradas numeradas (pedidos): marcador DOM con el nº de reparto; verde=entregada, rojo=pendiente.
    const drawStops = function (stops) {
        stopMarkers.splice(0).forEach(function (mk) { mk.remove(); });
        (stops || []).forEach(function (s) {
            if (s.lat == null || s.lng == null) { return; }
            const el = document.createElement('div');
            el.style.cssText = 'background:' + (s.done ? '#16a34a' : '#E2231A') + ';color:#fff;width:24px;height:24px;'
                + 'border-radius:9999px;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.45);'
                + 'font:700 12px/24px system-ui,sans-serif;text-align:center;cursor:pointer;';
            el.textContent = String(s.sequence);
            const mk = new maplibregl.Marker({ element: el })
                .setLngLat([Number(s.lng), Number(s.lat)])
                .setPopup(new maplibregl.Popup({ closeButton: true }).setHTML(
                    '<strong>#' + escapeHtml(String(s.sequence)) + ' · ' + escapeHtml(s.order || '—') + '</strong><br>'
                    + escapeHtml(s.customer || '—') + '<br>'
                    + escapeHtml(s.done ? labels.delivered : labels.pending)))
                .addTo(map);
            stopMarkers.push(mk);
        });
    };

    const dayOf = function (vehicleId) {
        const p = (getPositions() || []).find(function (x) { return x.vehicle_id === vehicleId; });
        return p && typeof p.recorded_at === 'string' ? p.recorded_at.slice(0, 10) : null;
    };

    const focusVehicle = function (vehicleId, lat, lng) {
        if (!vehicleId || !wire) { return; }
        const day = dayOf(vehicleId);
        // Devuelve a la flota el marcador del vehículo antes enfocado.
        if (focusedOnRoute && focusedOnRoute !== vehicleId && markers[focusedOnRoute]) {
            markers[focusedOnRoute].el.style.display = '';
        }
        focusedOnRoute = null;
        clearFocusLayers();

        live.call(function () { return wire.vehicleRoute(vehicleId, day); }, function (route) {
            if (route && route.length >= 2) {
                const drawn = drawRoute(route, (lat != null && lng != null) ? [lat, lng] : null);
                if (drawn) {
                    focusedOnRoute = vehicleId;
                    if (markers[vehicleId]) { markers[vehicleId].el.style.display = 'none'; }
                }
            } else {
                if (lat != null && lng != null) { map.easeTo({ center: [lng, lat], zoom: Math.max(map.getZoom(), 14) }); }
                live.call(function () { return wire.vehicleTrack(vehicleId, day); }, function (pings) { drawTrack(pings || []); });
            }
        });
        live.call(function () { return wire.vehicleStops(vehicleId, day); }, function (stops) { drawStops(stops || []); });
    };

    live.onDispose(function () {
        Object.keys(markers).forEach(function (id) {
            if (markers[id].animId) { window.cancelAnimationFrame(markers[id].animId); }
            markers[id].marker.remove();
        });
        clearFocusLayers();
    });

    // ----- Time-lapse del día (MP-009): scrubber que reproduce salidas/entregas/incidentes -----
    let timeLapse = null;
    let timeLapseOpen = false;

    // Día a reproducir: el de la posición en vivo más reciente (los pings llegan hasta 48 h); si no hay
    // posiciones, el backend cae a "hoy".
    const replayDay = function () {
        let day = null;
        (getPositions() || []).forEach(function (p) {
            if (typeof p.recorded_at === 'string' && p.recorded_at.length >= 10) {
                const d = p.recorded_at.slice(0, 10);
                if (!day || d > day) { day = d; }
            }
        });
        return day;
    };

    const openTimeLapse = function () {
        if (!timeLapse) {
            timeLapse = createTimeLapse(map, maplibregl, live, (labels && labels.timeLapse) || {});
        }
        timeLapse.open();
        timeLapseOpen = true;
        if (wire) {
            live.call(function () { return wire.replay(replayDay()); }, function (data) {
                if (timeLapse) { timeLapse.load(data || {}); }
            });
        }
    };

    const closeTimeLapse = function () {
        if (timeLapse) { timeLapse.close(); }
        timeLapseOpen = false;
    };

    // Botón de control (MapLibre IControl, accesible) para abrir/cerrar el time-lapse.
    const timeLapseLabel = (labels && labels.timeLapse && labels.timeLapse.replayDay) || 'Replay day';
    const timeLapseControl = {
        onAdd: function () {
            const group = document.createElement('div');
            group.className = 'maplibregl-ctrl maplibregl-ctrl-group';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('aria-label', timeLapseLabel);
            btn.title = timeLapseLabel;
            btn.textContent = '⏱';
            btn.style.cssText = 'font-size:15px;';
            btn.addEventListener('click', function () {
                if (timeLapseOpen) { closeTimeLapse(); } else { openTimeLapse(); }
            });
            group.appendChild(btn);
            this._el = group;
            return group;
        },
        onRemove: function () {
            if (this._el && this._el.parentNode) { this._el.parentNode.removeChild(this._el); }
        },
    };
    ctrl.ready(function () { map.addControl(timeLapseControl, 'top-left'); });
    live.onDispose(function () { if (timeLapse) { timeLapse.dispose(); } });

    ctrl.__fleetRenderMap = function () { ctrl.ready(renderMap); };
    ctrl.__fleetFocusVehicle = focusVehicle;
    live.timeout(300, function () { ctrl.resize(); });
}

/**
 * Motor Leaflet (sin WebGL): porta la lógica previa de live-fleet-map.blade.php. Marcadores por vehículo,
 * ruta del plan (recorrido/por recorrer), track OSRM y paradas numeradas. Usa window.L / window.DismacMaps.
 */
function initLeafletEngine(container, data, labels, wire, live, osrmHost, plate, engine, getPositions, setPositions) {
    const L = window.L;
    if (!L) {
        return;
    }
    if (container._dismacLeaflet) {
        try { container._dismacLeaflet.remove(); } catch (error) { /* noop */ }
        container._dismacLeaflet = null;
    }

    const map = L.map(container).setView([-16.5, -68.15], 11);
    container._dismacLeaflet = map;
    live.onDispose(function () { try { map.remove(); } catch (error) { /* noop */ } container._dismacLeaflet = null; });

    const tiles = window.DismacMaps ? window.DismacMaps.tileLayer(L, {
        url: data.tileUrl || null,
        attribution: data.tileAttribution || '&copy; OpenStreetMap',
        maxZoom: typeof data.tileMaxZoom === 'number' ? data.tileMaxZoom : 19,
    }) : null;
    if (tiles) { tiles.addTo(map); }

    const fleetLayer = L.layerGroup().addTo(map);
    const trackLayer = L.layerGroup().addTo(map);
    const stopsLayer = L.layerGroup().addTo(map);
    let fitted = false;
    const markersById = {};
    let focusedOnRoute = null;

    const vehicleIcon = function (moving) {
        return L.divIcon({
            className: 'fleet-vehicle-marker',
            html: '<div style="background:' + (moving ? '#16a34a' : '#6b7280') + ';width:16px;height:16px;'
                + 'border-radius:9999px;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>',
            iconSize: [16, 16], iconAnchor: [8, 8],
        });
    };

    const nearestIdx = function (latlngs, point) { return nearestIndex(latlngs, point); };

    const drawTrack = function (points) {
        trackLayer.clearLayers();
        const latlngs = points.map(function (p) { return [p.lat, p.lng]; });
        if (latlngs.length < 2) {
            if (latlngs.length === 1) { map.setView(latlngs[0], Math.max(map.getZoom(), 14)); }
            return;
        }
        const raw = function () {
            const line = L.polyline(latlngs, { color: '#E2231A', weight: 4, opacity: 0.9 }).addTo(trackLayer);
            try { map.fitBounds(line.getBounds().pad(0.2)); } catch (error) { /* noop */ }
        };
        const maxN = 100;
        let pts = latlngs;
        if (latlngs.length > maxN) {
            const stepN = (latlngs.length - 1) / (maxN - 1);
            pts = [];
            for (let i = 0; i < maxN; i++) { pts.push(latlngs[Math.round(i * stepN)]); }
        }
        const coords = pts.map(function (p) { return p[1] + ',' + p[0]; }).join(';');
        const radiuses = pts.map(function () { return '25'; }).join(';');
        const url = osrmHost + '/match/v1/driving/' + coords + '?geometries=geojson&overview=full&tidy=true&gaps=ignore&radiuses=' + radiuses;
        fetch(url)
            .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('match http ' + r.status)); })
            .then(function (res) {
                if (!live.alive) { return; }
                if (!res || res.code !== 'Ok' || !Array.isArray(res.matchings) || !res.matchings.length) { throw new Error('match sin geometría'); }
                let snapped = [];
                res.matchings.forEach(function (m) {
                    const line = m && m.geometry && m.geometry.coordinates;
                    if (Array.isArray(line)) { snapped = snapped.concat(line.map(function (c) { return [c[1], c[0]]; })); }
                });
                if (snapped.length < 2) { throw new Error('match vacío'); }
                const line = L.polyline(snapped, { color: '#E2231A', weight: 4, opacity: 0.9 }).addTo(trackLayer);
                try { map.fitBounds(line.getBounds().pad(0.2)); } catch (error) { /* noop */ }
            })
            .catch(function () { if (live.alive) { raw(); } });
    };

    const drawRoute = function (points, truck) {
        trackLayer.clearLayers();
        const latlngs = (points || []).map(function (p) { return [p.lat, p.lng]; });
        if (latlngs.length < 2) {
            if (latlngs.length === 1) { map.setView(latlngs[0], Math.max(map.getZoom(), 14)); }
            return;
        }
        const k = (truck && truck.length === 2) ? nearestIdx(latlngs, truck) : latlngs.length - 1;
        const traveled = latlngs.slice(0, k + 1);
        const remaining = latlngs.slice(k);
        if (traveled.length >= 2) { L.polyline(traveled, { color: '#111827', weight: 5, opacity: 0.95 }).addTo(trackLayer); }
        if (remaining.length >= 2) { L.polyline(remaining, { color: '#E2231A', weight: 4, opacity: 0.9 }).addTo(trackLayer); }
        L.marker(latlngs[k], { icon: vehicleIcon(true) }).addTo(trackLayer);
        try { map.fitBounds(L.latLngBounds(latlngs).pad(0.2)); } catch (error) { /* noop */ }
    };

    const stopIcon = function (seq, done) {
        return L.divIcon({
            className: 'fleet-stop-marker',
            html: '<div style="background:' + (done ? '#16a34a' : '#E2231A') + ';color:#fff;width:22px;height:22px;'
                + 'border-radius:9999px;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.45);'
                + 'font:700 12px/22px system-ui,sans-serif;text-align:center">' + escapeHtml(String(seq)) + '</div>',
            iconSize: [22, 22], iconAnchor: [11, 11],
        });
    };

    const drawStops = function (stops) {
        stopsLayer.clearLayers();
        (stops || []).forEach(function (s) {
            if (s.lat == null || s.lng == null) { return; }
            L.marker([s.lat, s.lng], { icon: stopIcon(s.sequence, s.done), zIndexOffset: 1000 })
                .bindPopup('<strong>#' + escapeHtml(String(s.sequence)) + ' · ' + escapeHtml(s.order || '—') + '</strong><br>'
                    + escapeHtml(s.customer || '—') + '<br>' + escapeHtml(s.done ? labels.delivered : labels.pending))
                .addTo(stopsLayer);
        });
    };

    const dayOf = function (vehicleId) {
        const p = (getPositions() || []).find(function (x) { return x.vehicle_id === vehicleId; });
        return p && typeof p.recorded_at === 'string' ? p.recorded_at.slice(0, 10) : null;
    };

    const focusVehicle = function (vehicleId, lat, lng) {
        if (!vehicleId || !wire) { return; }
        const day = dayOf(vehicleId);
        const prev = focusedOnRoute;
        if (prev && prev !== vehicleId && markersById[prev]) { fleetLayer.addLayer(markersById[prev]); }
        focusedOnRoute = null;
        trackLayer.clearLayers();
        stopsLayer.clearLayers();
        live.call(function () { return wire.vehicleRoute(vehicleId, day); }, function (route) {
            if (route && route.length >= 2) {
                focusedOnRoute = vehicleId;
                drawRoute(route, (lat != null && lng != null) ? [lat, lng] : null);
                if (markersById[vehicleId]) { fleetLayer.removeLayer(markersById[vehicleId]); }
            } else {
                if (lat != null && lng != null) { map.setView([lat, lng], Math.max(map.getZoom(), 14)); }
                live.call(function () { return wire.vehicleTrack(vehicleId, day); }, function (pings) { drawTrack(pings || []); });
            }
        });
        live.call(function () { return wire.vehicleStops(vehicleId, day); }, function (stops) { drawStops(stops || []); });
    };

    const render = function () {
        fleetLayer.clearLayers();
        const pts = [];
        Object.keys(markersById).forEach(function (id) { delete markersById[id]; });
        (getPositions() || []).forEach(function (p) {
            if (p.lat == null || p.lng == null) { return; }
            const marker = L.marker([p.lat, p.lng], { icon: vehicleIcon(p.moving) })
                .bindPopup('<strong>' + escapeHtml(plate(p.vehicle_id)) + '</strong><br>'
                    + escapeHtml(p.moving ? labels.moving : labels.idle) + '<br>'
                    + escapeHtml(labels.speed) + ': ' + escapeHtml(p.speed_kph != null ? p.speed_kph + ' km/h' : '—') + '<br>'
                    + escapeHtml(labels.recordedAt) + ': ' + escapeHtml(p.recorded_at))
                .addTo(fleetLayer);
            marker.on('click', function () { focusVehicle(p.vehicle_id, p.lat, p.lng); });
            markersById[p.vehicle_id] = marker;
            if (p.vehicle_id === focusedOnRoute) { fleetLayer.removeLayer(marker); }
            pts.push([p.lat, p.lng]);
        });
        if (!fitted && pts.length) {
            try {
                fitted = true;
                if (pts.length === 1) { map.setView(pts[0], 13); } else { map.fitBounds(L.latLngBounds(pts).pad(0.25)); }
            } catch (error) { /* noop */ }
        }
    };

    if (window.DismacMaps && window.DismacMaps.keepSized) { window.DismacMaps.keepSized(map); }
    live.timeout(300, function () { try { map.invalidateSize(); } catch (error) { /* noop */ } });

    engine.renderMap = render;
    engine.focusVehicle = focusVehicle;
}
