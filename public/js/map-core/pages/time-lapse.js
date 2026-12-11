/**
 * time-lapse.js — Reproducción temporal del día (MP-009).
 * -------------------------------------------------------
 * Añade un SCRUBBER temporal al mapa de flota: reproduce la jornada (salidas, entregas e incidentes) y
 * mueve cada vehículo por su traza GPS a la posición que tenía en el instante elegido. Controles DOM
 * (play/pausa, barra deslizante, reloj) — sin glifos de texto en el lienzo (el reloj es HTML, accesible).
 *
 * Se apoya en la instancia `map` del núcleo dismac-map-core; no lo modifica. DismacLive cancela el bucle
 * de reproducción al navegar (SPA). CERO CDN. Sin UUID visible: cada evento ya trae la placa resuelta.
 *
 * Datos (del backend, read-side CQRS):
 *   {
 *     from, to            // ISO 8601 del rango del día (opcional; se derivan si faltan)
 *     events: [{ t, type: 'departure'|'delivery'|'incident', vehicle, lat, lng, label }]
 *     tracks: [{ vehicle, points: [{ t, lat, lng }] }]   // muestreadas, [lng,lat] se arma aquí
 *   }
 */

'use strict';

function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

// Convierte ISO 8601 a epoch ms; NaN si no parsea.
function ms(iso) {
    var n = Date.parse(iso);
    return Number.isNaN(n) ? NaN : n;
}

// Reloj legible HH:MM a partir de epoch ms (hora local del navegador).
function clock(epoch) {
    var d = new Date(epoch);
    var h = String(d.getHours()).padStart(2, '0');
    var m = String(d.getMinutes()).padStart(2, '0');
    return h + ':' + m;
}

// Color del punto de evento por tipo.
function eventColor(type) {
    if (type === 'delivery') { return '#16a34a'; }
    if (type === 'incident') { return '#E2231A'; }
    return '#2563eb'; // departure u otro
}

/**
 * Crea el controlador de time-lapse.
 *
 * @param {object} map  instancia maplibregl.Map.
 * @param {object} maplibregl  namespace global (para marcadores DOM).
 * @param {object} live  sesión DismacLive.
 * @param {object} [labels]  textos ya traducidos (title, play, pause, replayDay, noData).
 * @returns {{load: Function, open: Function, close: Function, dispose: Function}}
 */
export function createTimeLapse(map, maplibregl, live, labels) {
    labels = labels || {};
    var container = map.getContainer();

    var events = [];     // [{t, tMs, type, vehicle, lngLat:[lng,lat], label}]
    var tracks = {};      // vehicle → [{tMs, lngLat}]
    var tMin = 0;
    var tMax = 0;
    var cursor = 0;       // epoch ms actual
    var playing = false;
    var rafId = null;
    var lastFrame = 0;
    // Toda la jornada se reproduce en ~45 s reales, cualquiera sea su duración (ritmo cómodo de lectura).
    var PLAY_SECONDS = 45;
    var eventMarkers = []; // marcadores DOM de eventos visibles
    var vehMarkers = {};   // vehicle → marcador DOM

    // ---- UI (barra inferior, DOM accesible) ----
    var bar = document.createElement('div');
    bar.className = 'dismac-timelapse';
    bar.style.cssText = 'position:absolute;left:12px;right:12px;bottom:12px;z-index:5;display:none;'
        + 'background:rgba(255,255,255,.95);color:#111827;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,.2);'
        + 'padding:8px 12px;font:12px/1.4 system-ui,sans-serif;';
    bar.setAttribute('role', 'group');
    bar.setAttribute('aria-label', labels.title || 'Day time-lapse');

    var playBtn = document.createElement('button');
    playBtn.type = 'button';
    playBtn.style.cssText = 'flex:0 0 auto;border:none;background:#E2231A;color:#fff;border-radius:6px;'
        + 'width:34px;height:34px;cursor:pointer;font-size:14px;';
    playBtn.setAttribute('aria-label', labels.play || 'Play');
    playBtn.textContent = '▶';

    var slider = document.createElement('input');
    slider.type = 'range';
    slider.min = '0';
    slider.max = '1000';
    slider.value = '0';
    slider.step = '1';
    slider.style.cssText = 'flex:1 1 auto;margin:0 10px;cursor:pointer;';
    slider.setAttribute('aria-label', labels.title || 'Day time-lapse');

    var readout = document.createElement('span');
    readout.style.cssText = 'flex:0 0 auto;font-weight:700;min-width:44px;text-align:right;font-variant-numeric:tabular-nums;';
    readout.textContent = '--:--';

    var row = document.createElement('div');
    row.style.cssText = 'display:flex;align-items:center;';
    row.appendChild(playBtn);
    row.appendChild(slider);
    row.appendChild(readout);
    bar.appendChild(row);

    var empty = document.createElement('div');
    empty.style.cssText = 'display:none;color:#6b7280;padding:2px 0;';
    empty.textContent = labels.noData || 'No activity to replay for this day';
    bar.appendChild(empty);

    // No propagar gestos del mapa a la barra.
    ['mousedown', 'dblclick', 'wheel', 'touchstart'].forEach(function (evt) {
        bar.addEventListener(evt, function (e) { e.stopPropagation(); });
    });
    container.appendChild(bar);

    // ---- Render del estado en el instante `cursor` ----
    var vehEl = function (color) {
        var el = document.createElement('div');
        el.style.cssText = 'width:16px;height:16px;border-radius:9999px;border:2px solid #fff;'
            + 'box-shadow:0 1px 4px rgba(0,0,0,.45);background:' + color + ';';
        return el;
    };

    // Posición interpolada de un vehículo en el instante t (o null si fuera de rango).
    var posAt = function (points, t) {
        if (!points.length) { return null; }
        if (t <= points[0].tMs) { return points[0].lngLat; }
        if (t >= points[points.length - 1].tMs) { return points[points.length - 1].lngLat; }
        for (var i = 1; i < points.length; i++) {
            if (t <= points[i].tMs) {
                var a = points[i - 1];
                var b = points[i];
                var span = b.tMs - a.tMs;
                var k = span > 0 ? (t - a.tMs) / span : 0;
                return [a.lngLat[0] + (b.lngLat[0] - a.lngLat[0]) * k, a.lngLat[1] + (b.lngLat[1] - a.lngLat[1]) * k];
            }
        }
        return points[points.length - 1].lngLat;
    };

    var render = function () {
        // Vehículos: marcador en su posición interpolada.
        Object.keys(tracks).forEach(function (v) {
            var pos = posAt(tracks[v], cursor);
            if (!pos) { return; }
            if (vehMarkers[v]) {
                vehMarkers[v].setLngLat(pos);
            } else {
                vehMarkers[v] = new maplibregl.Marker({ element: vehEl('#111827') }).setLngLat(pos).addTo(map);
            }
        });

        // Eventos: se muestran los ocurridos hasta `cursor`. Redibujo simple (los eventos del día son pocos
        // comparados con los pings; recrear marcadores en cada scrub es barato y evita estado colgado).
        eventMarkers.splice(0).forEach(function (mk) { mk.remove(); });
        events.forEach(function (ev) {
            if (ev.tMs > cursor) { return; }
            var el = document.createElement('div');
            el.style.cssText = 'width:12px;height:12px;border-radius:9999px;border:2px solid #fff;'
                + 'box-shadow:0 1px 3px rgba(0,0,0,.4);background:' + eventColor(ev.type) + ';cursor:pointer;';
            var mk = new maplibregl.Marker({ element: el }).setLngLat(ev.lngLat);
            if (ev.label) {
                mk.setPopup(new maplibregl.Popup({ closeButton: true }).setHTML(
                    '<strong>' + escapeHtml(ev.vehicle || '') + '</strong><br>'
                    + escapeHtml(ev.label) + '<br><span style="font-size:11px;color:#6b7280">' + clock(ev.tMs) + '</span>'));
            }
            mk.addTo(map);
            eventMarkers.push(mk);
        });

        readout.textContent = tMax > tMin ? clock(cursor) : '--:--';
        if (tMax > tMin) {
            slider.value = String(Math.round(((cursor - tMin) / (tMax - tMin)) * 1000));
        }
    };

    // Limpia todos los marcadores (al cerrar o recargar).
    var clearMarkers = function () {
        eventMarkers.splice(0).forEach(function (mk) { mk.remove(); });
        Object.keys(vehMarkers).forEach(function (v) { vehMarkers[v].remove(); delete vehMarkers[v]; });
    };

    var stop = function () {
        playing = false;
        playBtn.textContent = '▶';
        playBtn.setAttribute('aria-label', labels.play || 'Play');
        if (rafId) { window.cancelAnimationFrame(rafId); rafId = null; }
    };

    var tick = function (now) {
        if (!playing || !live.alive) { return; }
        var dt = lastFrame ? (now - lastFrame) : 16;
        lastFrame = now;
        // Avance de jornada proporcional al tiempo real transcurrido, para cubrir todo el rango en PLAY_SECONDS.
        var span = tMax - tMin;
        cursor += dt * (span / (PLAY_SECONDS * 1000));
        if (cursor >= tMax) { cursor = tMax; render(); stop(); return; }
        render();
        rafId = window.requestAnimationFrame(tick);
    };

    var play = function () {
        if (tMax <= tMin) { return; }
        if (cursor >= tMax) { cursor = tMin; }
        playing = true;
        playBtn.textContent = '❚❚';
        playBtn.setAttribute('aria-label', labels.pause || 'Pause');
        lastFrame = 0;
        rafId = window.requestAnimationFrame(tick);
    };

    playBtn.addEventListener('click', function () { if (playing) { stop(); } else { play(); } });
    slider.addEventListener('input', function () {
        stop();
        if (tMax > tMin) {
            cursor = tMin + (Number(slider.value) / 1000) * (tMax - tMin);
            render();
        }
    });

    if (typeof live.onDispose === 'function') {
        live.onDispose(function () { stop(); clearMarkers(); if (bar.parentNode) { bar.parentNode.removeChild(bar); } });
    }

    return {
        /**
         * Carga la línea de tiempo del día. data = { from, to, events, tracks }.
         */
        load: function (data) {
            stop();
            clearMarkers();
            data = data || {};

            events = [];
            (Array.isArray(data.events) ? data.events : []).forEach(function (e) {
                var tMs = ms(e.t);
                var lat = Number(e.lat);
                var lng = Number(e.lng);
                if (Number.isNaN(tMs) || !Number.isFinite(lat) || !Number.isFinite(lng)) { return; }
                events.push({ tMs: tMs, type: e.type, vehicle: e.vehicle, lngLat: [lng, lat], label: e.label });
            });
            events.sort(function (a, b) { return a.tMs - b.tMs; });

            tracks = {};
            (Array.isArray(data.tracks) ? data.tracks : []).forEach(function (tr) {
                var pts = [];
                (Array.isArray(tr.points) ? tr.points : []).forEach(function (p) {
                    var tMs = ms(p.t);
                    var lat = Number(p.lat);
                    var lng = Number(p.lng);
                    if (Number.isNaN(tMs) || !Number.isFinite(lat) || !Number.isFinite(lng)) { return; }
                    pts.push({ tMs: tMs, lngLat: [lng, lat] });
                });
                pts.sort(function (a, b) { return a.tMs - b.tMs; });
                if (pts.length && tr.vehicle) { tracks[tr.vehicle] = pts; }
            });

            // Rango temporal: de los extremos de eventos y trazas (o from/to si vienen).
            var all = [];
            events.forEach(function (e) { all.push(e.tMs); });
            Object.keys(tracks).forEach(function (v) {
                var pts = tracks[v];
                if (pts.length) { all.push(pts[0].tMs); all.push(pts[pts.length - 1].tMs); }
            });
            var fromMs = ms(data.from);
            var toMs = ms(data.to);
            if (!Number.isNaN(fromMs)) { all.push(fromMs); }
            if (!Number.isNaN(toMs)) { all.push(toMs); }

            if (all.length) {
                tMin = Math.min.apply(null, all);
                tMax = Math.max.apply(null, all);
            } else {
                tMin = 0; tMax = 0;
            }
            cursor = tMin;

            var hasData = tMax > tMin;
            row.style.display = hasData ? 'flex' : 'none';
            empty.style.display = hasData ? 'none' : 'block';
            playBtn.disabled = !hasData;
            slider.disabled = !hasData;
            if (hasData) { render(); }
        },

        open: function () { bar.style.display = 'block'; },
        close: function () { stop(); clearMarkers(); bar.style.display = 'none'; },

        dispose: function () {
            stop();
            clearMarkers();
            if (bar.parentNode) { bar.parentNode.removeChild(bar); }
        },
    };
}
