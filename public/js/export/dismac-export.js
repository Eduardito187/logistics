/**
 * dismac-export — Captura e impresión a PNG de visores (EX-001).
 * ─────────────────────────────────────────────────────────────────────────────────────────────────────
 * Módulo ESM self-host (CERO CDN) y AGNÓSTICO del dominio: convierte el canvas de un visor (grafo 2D, mapa
 * o escena 3D) en un PNG descargable, sin librerías externas. Usa las APIs nativas del navegador
 * (`canvas.toBlob`, `URL.createObjectURL`, `<a download>`).
 *
 * NOTA sobre WebGL (three-core / MapLibre): un contexto WebGL sin `preserveDrawingBuffer: true` descarta el
 * buffer tras pintar, así que `toDataURL()`/`toBlob()` sobre él salen en BLANCO salvo que se lea en el MISMO
 * tick del render. Por eso:
 *   - `exportViewer()` fuerza `viewer.renderOnce()` y captura de inmediato (sirve aun sin el flag).
 *   - `exportMap()` requiere que el mapa se haya creado con `preserveDrawingBuffer: true` (flag del núcleo
 *     map-core; ver el snippet en el reporte). Si no, dispara un render y captura best-effort.
 * El grafo propio (canvas 2D) no tiene esta limitación: se exporta siempre fiel.
 * ────────────────────────────────────────────────────────────────────────────────────────────────────
 */

'use strict';

/** Nombre de archivo seguro con marca de tiempo (p. ej. "dismac-network-20261211-1530.png"). */
function stampedName(prefix) {
    const d = new Date();
    const p2 = function (n) { return String(n).padStart(2, '0'); };
    const stamp = d.getFullYear() + p2(d.getMonth() + 1) + p2(d.getDate()) + '-' + p2(d.getHours()) + p2(d.getMinutes());
    const safe = String(prefix || 'dismac-view').replace(/[^a-z0-9_-]+/gi, '-').replace(/^-+|-+$/g, '').toLowerCase();
    return (safe || 'dismac-view') + '-' + stamp + '.png';
}

/** Dispara la descarga de un Blob como archivo. Libera el object URL tras el click. */
function triggerDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.rel = 'noopener';
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    // Dar tiempo al navegador a iniciar la descarga antes de revocar.
    window.setTimeout(function () {
        try { document.body.removeChild(a); } catch (error) { /* noop */ }
        URL.revokeObjectURL(url);
    }, 1000);
}

/**
 * Exporta un <canvas> a PNG. Devuelve una Promise que resuelve true si se descargó, false si no pudo.
 * @param {HTMLCanvasElement} canvas
 * @param {string} [prefix]  base del nombre de archivo
 * @returns {Promise<boolean>}
 */
export function exportCanvas(canvas, prefix) {
    return new Promise(function (resolve) {
        if (!canvas || typeof canvas.toBlob !== 'function') {
            resolve(false);
            return;
        }
        try {
            canvas.toBlob(function (blob) {
                if (!blob) {
                    resolve(false);
                    return;
                }
                triggerDownload(blob, stampedName(prefix));
                resolve(true);
            }, 'image/png');
        } catch (error) {
            resolve(false);
        }
    });
}

/**
 * Exporta la escena de un visor three-core. Fuerza un render síncrono y captura su canvas de inmediato, así
 * funciona aunque el renderer NO tenga `preserveDrawingBuffer`.
 * @param {{renderOnce?: Function, renderer?: object}} viewer
 * @param {string} [prefix]
 * @returns {Promise<boolean>}
 */
export function exportViewer(viewer, prefix) {
    if (!viewer) {
        return Promise.resolve(false);
    }
    const canvas = viewer.renderer && viewer.renderer.domElement ? viewer.renderer.domElement : null;
    if (!canvas) {
        return Promise.resolve(false);
    }
    try {
        if (typeof viewer.renderOnce === 'function') {
            viewer.renderOnce();
        }
    } catch (error) {
        /* si el render falla seguimos: al menos intentamos capturar lo que haya. */
    }
    // Capturamos en el MISMO tick que el render para no perder el buffer (WebGL sin preserve).
    return exportCanvas(canvas, prefix || 'dismac-3d');
}

/**
 * Exporta el canvas de un mapa MapLibre. REQUIERE que el mapa se haya creado con
 * `preserveDrawingBuffer: true`; si no, el PNG puede salir en blanco (ver nota del encabezado).
 * @param {{getCanvas?: Function, triggerRepaint?: Function, redraw?: Function}} map  instancia MapLibre
 * @param {string} [prefix]
 * @returns {Promise<boolean>}
 */
export function exportMap(map, prefix) {
    if (!map || typeof map.getCanvas !== 'function') {
        return Promise.resolve(false);
    }
    try {
        // Forzar un repintado para tener el frame más reciente en el buffer.
        if (typeof map.redraw === 'function') {
            map.redraw();
        } else if (typeof map.triggerRepaint === 'function') {
            map.triggerRepaint();
        }
    } catch (error) {
        /* best-effort */
    }
    return exportCanvas(map.getCanvas(), prefix || 'dismac-map');
}

export default { exportCanvas, exportViewer, exportMap };
