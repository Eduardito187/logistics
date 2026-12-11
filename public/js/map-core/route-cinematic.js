/**
 * route-cinematic.js — Vuelo cinematográfico de ruta (CT-005).
 * ------------------------------------------------------------
 * Submódulo REUTILIZABLE del núcleo: reproduce un "vuelo" de cámara que SIGUE al vehículo a lo largo de la
 * geometría de una ruta (la misma LineString por calles que ya persiste OSRM). Encadena movimientos de
 * cámara MapLibre-nativos (easeTo) cuadro a cuadro: la cámara se coloca detrás del punto actual, inclinada
 * (pitch) y orientada (bearing) según el rumbo del tramo, dando la sensación de recorrido en 3D.
 *
 * MapLibre-NATIVO: solo easeTo/jumpTo y un marcador DOM opcional para el vehículo. CERO CDN, sin libs
 * externas. Respeta prefers-reduced-motion (si el sistema pide menos animación, no reproduce: salta al
 * final). DismacLive cancela el bucle al navegar (SPA). No modifica el núcleo.
 *
 * Datos: geometría de la ruta como GeoJSON LineString (Feature, geometry o arreglo [[lng,lat],...]).
 *
 * Uso:
 *   import { createRouteCinematic } from '{{ asset('js/map-core/route-cinematic.js') }}';
 *   const cine = createRouteCinematic(ctrl.map, window.maplibregl, live, {
 *       pitch: 60, zoom: 16, durationSeconds: 40, showVehicle: true,
 *   });
 *   cine.load(routeGeoJson);
 *   cine.play();      // reproducir
 *   cine.pause();     // pausar en el punto actual
 *   cine.stop();      // volver al inicio y encuadrar la ruta
 *   cine.dispose();
 */

'use strict';

// Radio terrestre (m) para distancias; a escala de ruta urbana alcanza el modelo esférico.
const EARTH_M = 6371000;
const DEG = Math.PI / 180;

/**
 * Extrae el arreglo de coordenadas [[lng,lat],...] de una ruta en cualquiera de las formas aceptadas.
 *
 * @param {*} data   Feature LineString | geometry LineString | [[lng,lat],...]
 * @returns {Array<[number, number]>}
 */
function toLine(data) {
    if (!data) {
        return [];
    }
    let coords = null;
    if (data.type === 'Feature' && data.geometry) {
        coords = data.geometry.type === 'LineString' ? data.geometry.coordinates : null;
    } else if (data.type === 'LineString') {
        coords = data.coordinates;
    } else if (Array.isArray(data)) {
        coords = data;
    }
    return (Array.isArray(coords) ? coords : [])
        .map(function (p) { return [Number(p[0]), Number(p[1])]; })
        .filter(function (p) { return Number.isFinite(p[0]) && Number.isFinite(p[1]); });
}

/**
 * Distancia aproximada (m) entre dos puntos [lng,lat] (equirectangular, suficiente a escala urbana).
 *
 * @param {number[]} a
 * @param {number[]} b
 * @returns {number}
 */
function distance(a, b) {
    const latMid = (a[1] + b[1]) / 2 * DEG;
    const x = (b[0] - a[0]) * DEG * Math.cos(latMid);
    const y = (b[1] - a[1]) * DEG;
    return Math.sqrt(x * x + y * y) * EARTH_M;
}

/**
 * Rumbo (grados, 0 = norte, horario) del segmento a→b, para orientar la cámara hacia adelante.
 *
 * @param {number[]} a
 * @param {number[]} b
 * @returns {number}
 */
function bearing(a, b) {
    const y = Math.sin((b[0] - a[0]) * DEG) * Math.cos(b[1] * DEG);
    const x = Math.cos(a[1] * DEG) * Math.sin(b[1] * DEG)
        - Math.sin(a[1] * DEG) * Math.cos(b[1] * DEG) * Math.cos((b[0] - a[0]) * DEG);
    return (Math.atan2(y, x) / DEG + 360) % 360;
}

/**
 * Crea el controlador de vuelo cinematográfico.
 *
 * @param {object} map   instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} maplibregl   namespace global (window.maplibregl), para el marcador del vehículo.
 * @param {object} [live]  sesión DismacLive (cancela el bucle al navegar). Opcional.
 * @param {object} [opts]  {pitch, zoom, durationSeconds, showVehicle, vehicleColor, onEnd, reducedMotion}
 * @returns {{load: Function, play: Function, pause: Function, stop: Function, isPlaying: Function, dispose: Function}}
 */
export function createRouteCinematic(map, maplibregl, live, opts) {
    opts = opts || {};
    const pitch = typeof opts.pitch === 'number' ? opts.pitch : 60;
    const zoom = typeof opts.zoom === 'number' ? opts.zoom : 16;
    const durationSeconds = typeof opts.durationSeconds === 'number' && opts.durationSeconds > 0
        ? opts.durationSeconds : 40;
    const reduceMotion = opts.reducedMotion === true
        || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

    let line = [];          // [[lng,lat], ...]
    let cumulative = [];    // distancia acumulada hasta cada vértice (m)
    let total = 0;          // longitud total (m)
    let progress = 0;       // metros recorridos
    let playing = false;
    let rafId = null;
    let lastFrame = 0;
    let vehicle = null;     // marcador DOM del vehículo

    // Punto interpolado y rumbo a `meters` metros del inicio de la ruta.
    const sampleAt = function (meters) {
        if (!line.length) {
            return null;
        }
        if (meters <= 0) {
            return { pos: line[0], brng: line.length > 1 ? bearing(line[0], line[1]) : 0 };
        }
        if (meters >= total) {
            const last = line.length - 1;
            return { pos: line[last], brng: last > 0 ? bearing(line[last - 1], line[last]) : 0 };
        }
        for (let i = 1; i < line.length; i++) {
            if (meters <= cumulative[i]) {
                const a = line[i - 1];
                const b = line[i];
                const span = cumulative[i] - cumulative[i - 1];
                const k = span > 0 ? (meters - cumulative[i - 1]) / span : 0;
                return {
                    pos: [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k],
                    brng: bearing(a, b),
                };
            }
        }
        const last = line.length - 1;
        return { pos: line[last], brng: bearing(line[last - 1], line[last]) };
    };

    const ensureVehicle = function (pos) {
        if (opts.showVehicle === false || !maplibregl) {
            return;
        }
        if (!vehicle) {
            const el = document.createElement('div');
            el.className = 'dismac-cine-vehicle';
            el.setAttribute('aria-hidden', 'true');
            el.style.cssText = 'width:16px;height:16px;border-radius:9999px;border:2px solid #fff;'
                + 'box-shadow:0 1px 5px rgba(0,0,0,.5);background:' + (opts.vehicleColor || '#E30613') + ';';
            vehicle = new maplibregl.Marker({ element: el }).setLngLat(pos).addTo(map);
        } else {
            vehicle.setLngLat(pos);
        }
    };

    // Coloca la cámara (y el vehículo) en el instante dado, con transición corta para que fluya.
    const renderAt = function (meters, animate) {
        const s = sampleAt(meters);
        if (!s) {
            return;
        }
        ensureVehicle(s.pos);
        const camera = { center: s.pos, zoom: zoom, pitch: pitch, bearing: s.brng };
        if (animate) {
            map.easeTo(Object.assign({ duration: 120, easing: function (t) { return t; } }, camera));
        } else {
            map.jumpTo(camera);
        }
    };

    const stopLoop = function () {
        playing = false;
        if (rafId) { window.cancelAnimationFrame(rafId); rafId = null; }
    };

    const tick = function (now) {
        if (!playing) {
            return;
        }
        if (live && live.alive === false) {
            stopLoop();
            return;
        }
        const dt = lastFrame ? (now - lastFrame) : 16;
        lastFrame = now;
        // Avance proporcional para cubrir toda la ruta en durationSeconds, cualquiera sea su longitud.
        progress += dt * (total / (durationSeconds * 1000));
        if (progress >= total) {
            progress = total;
            renderAt(progress, true);
            stopLoop();
            if (typeof opts.onEnd === 'function') { opts.onEnd(); }
            return;
        }
        renderAt(progress, true);
        rafId = window.requestAnimationFrame(tick);
    };

    if (live && typeof live.onDispose === 'function') {
        live.onDispose(function () {
            stopLoop();
            if (vehicle) { vehicle.remove(); vehicle = null; }
        });
    }

    return {
        /**
         * Carga la geometría de la ruta y precalcula distancias. No arranca la reproducción.
         *
         * @param {*} data   Feature LineString | geometry | [[lng,lat],...]
         */
        load: function (data) {
            stopLoop();
            line = toLine(data);
            cumulative = [];
            total = 0;
            for (let i = 0; i < line.length; i++) {
                if (i === 0) {
                    cumulative.push(0);
                } else {
                    total += distance(line[i - 1], line[i]);
                    cumulative.push(total);
                }
            }
            progress = 0;
            if (line.length) {
                renderAt(0, false);
            }
        },

        play: function () {
            if (line.length < 2 || total <= 0) {
                return;
            }
            // Sin animación permitida: saltamos al final (muestra el recorrido completo sin movimiento).
            if (reduceMotion) {
                progress = total;
                renderAt(progress, false);
                if (typeof opts.onEnd === 'function') { opts.onEnd(); }
                return;
            }
            if (progress >= total) { progress = 0; }
            playing = true;
            lastFrame = 0;
            rafId = window.requestAnimationFrame(tick);
        },

        pause: function () { stopLoop(); },

        // Detiene y vuelve al inicio, encuadrando toda la ruta en vista cenital.
        stop: function () {
            stopLoop();
            progress = 0;
            if (line.length) {
                let minLng = Infinity, minLat = Infinity, maxLng = -Infinity, maxLat = -Infinity;
                line.forEach(function (p) {
                    if (p[0] < minLng) { minLng = p[0]; }
                    if (p[1] < minLat) { minLat = p[1]; }
                    if (p[0] > maxLng) { maxLng = p[0]; }
                    if (p[1] > maxLat) { maxLat = p[1]; }
                });
                map.fitBounds([[minLng, minLat], [maxLng, maxLat]], { padding: 60, pitch: 0, bearing: 0, duration: 800 });
            }
        },

        isPlaying: function () { return playing; },

        dispose: function () {
            stopLoop();
            if (vehicle) { vehicle.remove(); vehicle = null; }
        },
    };
}
