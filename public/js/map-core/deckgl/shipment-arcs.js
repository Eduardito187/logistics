/**
 * shipment-arcs.js — Arcos origen→destino de envíos entre nodos (CT-002), animados.
 * ---------------------------------------------------------------------------------
 * Dibuja el FLUJO de envíos entre nodos/ciudades como arcos deck.gl (ArcLayer) sobre MapLibre, con:
 *   - grosor del arco por VOLUMEN del flujo (cantidad de envíos entre el par de nodos),
 *   - color por origen/destino (degradado del rojo de marca al azul),
 *   - PULSO ANIMADO: puntos que viajan del origen al destino (ScatterplotLayer actualizado por rAF),
 *     para que el sentido del flujo se lea de un vistazo.
 *
 * Se apoya en createDeckOverlay (deck-overlay.js). Si deck.gl no está vendorizado, el overlay es inerte y
 * este módulo no pinta nada (sin romper). CERO CDN: deck.gl es self-host.
 *
 * Datos (del read-side CQRS, sin PII ni UUID visible): lista de flujos
 *   { from: [lng,lat], to: [lng,lat], fromName, toName, count }.
 */

'use strict';

import { createDeckOverlay } from './deck-overlay.js';

// Paleta: rojo de marca en el origen, azul en el destino (RGBA 0..255 que espera deck.gl).
var ORIGIN_RGBA = [226, 35, 26, 220];
var DEST_RGBA = [37, 99, 235, 220];

/**
 * Normaliza la lista de flujos descartando los que no tengan dos extremos válidos.
 *
 * @param {Array} flows
 * @returns {Array<{from: number[], to: number[], fromName: string, toName: string, count: number}>}
 */
function sanitize(flows) {
    var out = [];
    (Array.isArray(flows) ? flows : []).forEach(function (f) {
        if (!f) { return; }
        var from = f.from || [Number(f.fromLng), Number(f.fromLat)];
        var to = f.to || [Number(f.toLng), Number(f.toLat)];
        if (!Array.isArray(from) || !Array.isArray(to)) { return; }
        if (!Number.isFinite(Number(from[0])) || !Number.isFinite(Number(from[1]))) { return; }
        if (!Number.isFinite(Number(to[0])) || !Number.isFinite(Number(to[1]))) { return; }
        out.push({
            from: [Number(from[0]), Number(from[1])],
            to: [Number(to[0]), Number(to[1])],
            fromName: String(f.fromName || ''),
            toName: String(f.toName || ''),
            count: Math.max(1, Number(f.count) || 1),
        });
    });
    return out;
}

/**
 * Crea la capa de arcos de envíos sobre un mapa MapLibre.
 *
 * @param {object} map  instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} live  sesión DismacLive (para cancelar el rAF al navegar).
 * @param {object} [opts]  {reducedMotion}
 * @returns {{available: boolean, setData: Function, setVisible: Function, dispose: Function}}
 */
export function createShipmentArcs(map, live, opts) {
    opts = opts || {};
    var overlay = createDeckOverlay(map);
    if (!overlay.available) {
        return { available: false, setData: function () {}, setVisible: function () {}, dispose: function () {} };
    }

    var deck = window.deck;
    var flows = [];
    var visible = true;
    var maxCount = 1;
    // Respeta prefers-reduced-motion: sin pulso si el sistema pide menos animación.
    var reduceMotion = opts.reducedMotion === true
        || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    var t = 0;          // fase del pulso 0..1
    var rafId = null;

    // Punto interpolado a lo largo del segmento origen→destino (el pulso viaja en línea recta sobre el suelo;
    // el arco curvo lo dibuja ArcLayer aparte, esto solo marca el sentido del flujo).
    var pulsePoints = function () {
        var pts = [];
        flows.forEach(function (f) {
            var k = t;
            pts.push({
                position: [f.from[0] + (f.to[0] - f.from[0]) * k, f.from[1] + (f.to[1] - f.from[1]) * k],
                count: f.count,
            });
        });
        return pts;
    };

    var buildLayers = function () {
        if (!visible || !flows.length) { return []; }
        var arc = new deck.ArcLayer({
            id: 'shipment-arcs',
            data: flows,
            pickable: true,
            greatCircle: true,
            getSourcePosition: function (d) { return d.from; },
            getTargetPosition: function (d) { return d.to; },
            getSourceColor: ORIGIN_RGBA,
            getTargetColor: DEST_RGBA,
            // Grosor por volumen, acotado para no saturar (1..8 px).
            getWidth: function (d) { return 1 + 7 * Math.min(1, d.count / maxCount); },
            widthMinPixels: 1,
        });
        var layers = [arc];
        if (!reduceMotion) {
            layers.push(new deck.ScatterplotLayer({
                id: 'shipment-arc-pulse',
                data: pulsePoints(),
                getPosition: function (d) { return d.position; },
                getRadius: function (d) { return 2 + 3 * Math.min(1, d.count / maxCount); },
                radiusUnits: 'pixels',
                radiusMinPixels: 2,
                getFillColor: [255, 255, 255, 230],
                stroked: true,
                getLineColor: DEST_RGBA,
                lineWidthMinPixels: 1,
            }));
        }
        return layers;
    };

    var pushLayers = function () { overlay.setLayers(buildLayers()); };

    // Bucle de animación del pulso (solo si hay movimiento permitido). DismacLive cancela el rAF al salir.
    var animate = function () {
        t += 0.006;
        if (t > 1) { t = 0; }
        pushLayers();
        if (live && live.alive === false) { return; }
        rafId = window.requestAnimationFrame(animate);
    };

    if (live && typeof live.onDispose === 'function') {
        live.onDispose(function () { if (rafId) { window.cancelAnimationFrame(rafId); } overlay.dispose(); });
    }

    return {
        available: true,
        setData: function (nextFlows) {
            flows = sanitize(nextFlows);
            maxCount = flows.reduce(function (m, f) { return Math.max(m, f.count); }, 1);
            pushLayers();
            if (!reduceMotion && flows.length && rafId === null) {
                rafId = window.requestAnimationFrame(animate);
            }
        },
        setVisible: function (v) {
            visible = !!v;
            pushLayers();
            if (!visible && rafId) { window.cancelAnimationFrame(rafId); rafId = null; }
            else if (visible && !reduceMotion && flows.length && rafId === null) {
                rafId = window.requestAnimationFrame(animate);
            }
        },
        dispose: function () {
            if (rafId) { window.cancelAnimationFrame(rafId); rafId = null; }
            overlay.dispose();
        },
    };
}
