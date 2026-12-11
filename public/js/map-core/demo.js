/**
 * demo.js — Demo de prueba del núcleo dismac-map-core (MP-001, Ola 0).
 * --------------------------------------------------------------------
 * Monta el mapa MapLibre self-host y ejercita las tres capacidades clave del núcleo:
 *   1. Pitch/bearing (3D): arranca inclinado para ver la extrusión.
 *   2. Una geocerca extruida (fill-extrusion) alrededor de La Paz.
 *   3. 1000 marcadores como capa circle (GPU), para demostrar que escala sin matar el fps.
 *
 * Se carga como módulo ESM desde la vista dev/map-core-demo.blade.php. No es parte del admin ni de la
 * app: es una pantalla de verificación para desarrollo. CERO CDN: todo asset viene de asset().
 *
 * El objeto global `window.DismacMapCoreDemo` lleva la configuración que inyecta el blade
 * (tileUrl/attribution/maxZoom desde config/maps.php) para no hardcodear teselas aquí.
 */

import { createMap } from './dismac-map-core.js';

'use strict';

(function () {
    const config = window.DismacMapCoreDemo || {};
    const statusEl = document.getElementById('demo-status');

    const setStatus = function (text) {
        if (statusEl) {
            statusEl.textContent = text;
        }
    };

    // Centro de la demo: La Paz, Bolivia.
    const LA_PAZ = [-68.119, -16.5];

    const controller = createMap('map-core-demo', {
        tileUrl: config.tileUrl,
        attribution: config.attribution,
        maxZoom: config.maxZoom,
        center: LA_PAZ,
        zoom: 12,
        pitch: 55, // Inclinado de entrada para ver el 3D (fill-extrusion).
        bearing: -20,
        theme: config.theme === 'dark' ? 'dark' : 'light',
        ariaLabel: 'Map core demo',
    });

    // Fallback: sin WebGL el núcleo no crea mapa; aquí solo avisamos (en producción se caería a Leaflet).
    if (controller.fallback) {
        setStatus('WebGL not available — a real page would fall back to Leaflet here.');
        return;
    }

    setStatus('Loading map…');

    // Geocerca de ejemplo (un polígono cuadrado alrededor de La Paz) para extruir como prisma 3D.
    const d = 0.03;
    const geofence = {
        type: 'Feature',
        properties: { name: 'La Paz coverage' },
        geometry: {
            type: 'Polygon',
            coordinates: [[
                [LA_PAZ[0] - d, LA_PAZ[1] - d],
                [LA_PAZ[0] + d, LA_PAZ[1] - d],
                [LA_PAZ[0] + d, LA_PAZ[1] + d],
                [LA_PAZ[0] - d, LA_PAZ[1] + d],
                [LA_PAZ[0] - d, LA_PAZ[1] - d],
            ]],
        },
    };

    // 1000 puntos pseudo-aleatorios alrededor de La Paz, con una propiedad para colorear/etiquetar.
    const markers = [];
    for (let i = 0; i < 1000; i++) {
        markers.push({
            lng: LA_PAZ[0] + (Math.random() - 0.5) * 0.12,
            lat: LA_PAZ[1] + (Math.random() - 0.5) * 0.12,
            code: 'PKG-' + (1000 + i),
        });
    }

    controller.ready(function () {
        // Geocerca extruida: prisma semitransparente con contorno a nivel de piso.
        controller.addGeofenceLayer('demo-geofence', geofence, {
            color: '#E30613',
            height: 400,
            opacity: 0.35,
        });

        // 1000 marcadores como capa circle (eficiente); clic muestra el código del paquete.
        controller.addMarkers('demo-markers', markers, {
            color: '#FFB000',
            radius: 4,
            strokeColor: '#141414',
            strokeWidth: 0.5,
            onClick: function (props) {
                setStatus('Clicked ' + (props.code || 'marker'));
            },
        });

        setStatus('Ready — ' + markers.length + ' markers, one extruded geofence. Drag with right button to rotate/tilt.');
    });

    // Limpieza al cerrar/navegar: libera el contexto WebGL (patrón de dispose, como dismac-live.js).
    window.addEventListener('beforeunload', function () {
        controller.dispose();
    });
})();
