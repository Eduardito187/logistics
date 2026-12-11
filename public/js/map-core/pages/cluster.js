/**
 * cluster.js — Clustering de miles de puntos sobre MapLibre GL (MP-006).
 * ----------------------------------------------------------------------
 * Helper de PÁGINA (no es el núcleo): agrupa miles de puntos por zoom usando una fuente GeoJSON NATIVA
 * de MapLibre (`cluster: true`), sin matar el fps. Se apoya en la instancia `map` que expone el núcleo
 * dismac-map-core (controller.map); NO modifica el núcleo.
 *
 * Decisión clave (regla CERO CDN): los NÚMEROS de cada cluster se dibujan como marcadores HTML (DOM), no
 * como capa `symbol`. Un estilo raster self-host no trae glifos de texto, así que una capa symbol no
 * mostraría número sin vendorizar glifos. Los marcadores DOM muestran el conteo sin glifos y sin CDN.
 *
 * Uso:
 *   const handle = addClusterLayer(ctrl.map, window.maplibregl, 'network-nodes', featureCollection, {
 *       pointColorExpression: ['case', ['==', ['get', 'active'], 1], '#16a34a', '#9a9a9a'],
 *       radius: 7,
 *       onClick: (props, lngLat) => { ... }, // clic en un punto suelto (no en un cluster)
 *   });
 *   handle.setData(fc);        // refrescar los puntos
 *   handle.setVisible(false);  // ocultar/mostrar (control de capas GIS, MP-005)
 *   handle.dispose();          // quitar capas, fuente, listeners y marcadores DOM
 *
 * El clic en un cluster hace zoom para expandirlo (getClusterExpansionZoom, compatible con la API de
 * promesa de MapLibre v5 y con la de callback de versiones previas).
 */

'use strict';

/**
 * @param {object} map   instancia maplibregl.Map (controller.map del núcleo).
 * @param {object} maplibregl   namespace global de MapLibre (window.maplibregl), para los marcadores DOM.
 * @param {string} id    prefijo lógico único de la capa.
 * @param {object} featureCollection   FeatureCollection de puntos.
 * @param {object} [opts]  {clusterRadius, clusterMaxZoom, clusterColor, clusterTextColor, color,
 *                          pointColorExpression, radius, onClick}
 * @returns {{setData: Function, setVisible: Function, dispose: Function}}
 */
export function addClusterLayer(map, maplibregl, id, featureCollection, opts) {
    opts = opts || {};

    const sourceId = id + '__src';
    const clusterCircle = id + '__clusters';
    const unclustered = id + '__points';
    const clusterColor = opts.clusterColor || '#1d4ed8';
    const textColor = opts.clusterTextColor || '#ffffff';
    const pointColor = opts.pointColorExpression || opts.color || '#E30613';
    const radius = typeof opts.radius === 'number' ? opts.radius : 6;

    // Fuente agrupable. clusterRadius/clusterMaxZoom controlan la agresividad del clustering por zoom.
    map.addSource(sourceId, {
        type: 'geojson',
        data: featureCollection,
        cluster: true,
        clusterRadius: typeof opts.clusterRadius === 'number' ? opts.clusterRadius : 55,
        clusterMaxZoom: typeof opts.clusterMaxZoom === 'number' ? opts.clusterMaxZoom : 14,
    });

    // Círculo del cluster (tamaño escalonado por cantidad). El número va en un marcador DOM aparte.
    map.addLayer({
        id: clusterCircle,
        type: 'circle',
        source: sourceId,
        filter: ['has', 'point_count'],
        paint: {
            'circle-color': clusterColor,
            'circle-opacity': 0.85,
            'circle-stroke-color': '#ffffff',
            'circle-stroke-width': 2,
            'circle-radius': ['step', ['get', 'point_count'], 16, 10, 22, 50, 30],
        },
    });

    // Punto suelto (no agrupado) como círculo GPU. color admite expresión data-driven (p. ej. por estado).
    map.addLayer({
        id: unclustered,
        type: 'circle',
        source: sourceId,
        filter: ['!', ['has', 'point_count']],
        paint: {
            'circle-color': pointColor,
            'circle-radius': radius,
            'circle-stroke-color': '#ffffff',
            'circle-stroke-width': 1.5,
        },
    });

    // ---- Marcadores DOM con el conteo de cada cluster (sin glifos) ----
    const countMarkers = {}; // cluster_id → maplibregl.Marker
    let rafPending = false;

    const syncCounts = function () {
        rafPending = false;
        if (!map.getSource(sourceId)) {
            return;
        }
        let features;
        try {
            features = map.querySourceFeatures(sourceId);
        } catch (error) {
            return;
        }
        const present = {};
        for (let i = 0; i < features.length; i++) {
            const f = features[i];
            if (!f.properties || f.properties.point_count === undefined) {
                continue;
            }
            const cid = f.properties.cluster_id;
            // querySourceFeatures puede devolver el mismo cluster varias veces: deduplicamos por id.
            if (present[cid]) {
                continue;
            }
            present[cid] = true;
            const coords = f.geometry.coordinates;
            const text = String(f.properties.point_count_abbreviated || f.properties.point_count);
            if (countMarkers[cid]) {
                countMarkers[cid].setLngLat(coords);
                countMarkers[cid].getElement().textContent = text;
            } else {
                const elm = document.createElement('div');
                elm.className = 'dismac-cluster-count';
                elm.setAttribute('aria-hidden', 'true');
                elm.style.cssText = 'color:' + textColor + ';font:700 12px/1 system-ui,sans-serif;'
                    + 'pointer-events:none;text-shadow:0 1px 2px rgba(0,0,0,.5);';
                elm.textContent = text;
                countMarkers[cid] = new maplibregl.Marker({ element: elm }).setLngLat(coords).addTo(map);
            }
        }
        // Quitar los marcadores de clusters que ya no están en pantalla (o que se fundieron/expandieron).
        Object.keys(countMarkers).forEach(function (cid) {
            if (!present[cid]) {
                countMarkers[cid].remove();
                delete countMarkers[cid];
            }
        });
    };

    const scheduleSync = function () {
        if (rafPending) {
            return;
        }
        rafPending = true;
        window.requestAnimationFrame(syncCounts);
    };

    const onSourceData = function (e) {
        if (e.sourceId === sourceId && e.isSourceLoaded) {
            scheduleSync();
        }
    };

    map.on('move', scheduleSync);
    map.on('moveend', scheduleSync);
    map.on('sourcedata', onSourceData);

    // Clic en un cluster: hace zoom para expandirlo (soporta la API de promesa de v5 y la de callback vieja).
    const onClusterClick = function (e) {
        const feats = map.queryRenderedFeatures(e.point, { layers: [clusterCircle] });
        const f = feats && feats[0];
        if (!f) {
            return;
        }
        const cid = f.properties.cluster_id;
        const src = map.getSource(sourceId);
        if (!src || typeof src.getClusterExpansionZoom !== 'function') {
            return;
        }
        const ease = function (zoom) {
            if (typeof zoom === 'number') {
                map.easeTo({ center: f.geometry.coordinates, zoom: zoom });
            }
        };
        const maybePromise = src.getClusterExpansionZoom(cid, function (err, zoom) {
            if (!err) {
                ease(zoom);
            }
        });
        if (maybePromise && typeof maybePromise.then === 'function') {
            maybePromise.then(ease).catch(function () {});
        }
    };
    map.on('click', clusterCircle, onClusterClick);

    // Clic en un punto suelto: callback con sus propiedades (para popup/drill-down).
    let onPointClick = null;
    if (typeof opts.onClick === 'function') {
        onPointClick = function (e) {
            const f = e.features && e.features[0];
            if (f) {
                opts.onClick(f.properties || {}, e.lngLat);
            }
        };
        map.on('click', unclustered, onPointClick);
    }

    const cursorOn = function () { map.getCanvas().style.cursor = 'pointer'; };
    const cursorOff = function () { map.getCanvas().style.cursor = ''; };
    map.on('mouseenter', clusterCircle, cursorOn);
    map.on('mouseleave', clusterCircle, cursorOff);
    map.on('mouseenter', unclustered, cursorOn);
    map.on('mouseleave', unclustered, cursorOff);

    scheduleSync();

    return {
        // Refresca los puntos de la capa (p. ej. tras un guardado) y re-sincroniza los conteos.
        setData: function (fc) {
            const src = map.getSource(sourceId);
            if (src) {
                src.setData(fc);
                scheduleSync();
            }
        },
        // Conmuta la visibilidad de la capa (control de capas estilo GIS, MP-005).
        setVisible: function (visible) {
            const v = visible ? 'visible' : 'none';
            [clusterCircle, unclustered].forEach(function (layerId) {
                if (map.getLayer(layerId)) {
                    map.setLayoutProperty(layerId, 'visibility', v);
                }
            });
            Object.keys(countMarkers).forEach(function (cid) {
                countMarkers[cid].getElement().style.display = visible ? '' : 'none';
            });
        },
        dispose: function () {
            map.off('move', scheduleSync);
            map.off('moveend', scheduleSync);
            map.off('sourcedata', onSourceData);
            map.off('click', clusterCircle, onClusterClick);
            if (onPointClick) {
                map.off('click', unclustered, onPointClick);
            }
            map.off('mouseenter', clusterCircle, cursorOn);
            map.off('mouseleave', clusterCircle, cursorOff);
            map.off('mouseenter', unclustered, cursorOn);
            map.off('mouseleave', unclustered, cursorOff);
            Object.keys(countMarkers).forEach(function (cid) { countMarkers[cid].remove(); });
            [clusterCircle, unclustered].forEach(function (layerId) {
                if (map.getLayer(layerId)) {
                    map.removeLayer(layerId);
                }
            });
            if (map.getSource(sourceId)) {
                map.removeSource(sourceId);
            }
        },
    };
}
