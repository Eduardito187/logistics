/**
 * webgpu.js — E3D-008: selección de renderer con WebGPU y degradación en cascada.
 *
 * Estrategia de capacidades (feature-detection, NUNCA rompe donde no hay WebGPU):
 *   WebGPU  → si `navigator.gpu` existe Y hay adaptador → WebGPURenderer (three/addons).
 *   WebGL2  → si no, un WebGLRenderer sobre contexto webgl2.
 *   WebGL   → si no, WebGLRenderer sobre webgl1.
 *   none    → si no hay ningún contexto → el consumidor cae al fallback 2D (tabla/plano SVG).
 *
 * CERO CDN: el WebGPURenderer se carga con `import('three/addons/renderers/webgpu/WebGPURenderer.js')`, un
 * especificador NUDO que resuelve el importmap SELF-HOST del consumidor. Si ese addon NO está vendorizado (o la
 * resolución falla), el `import()` lanza y se cae a WebGL2 — jamás se busca nada en un CDN. Para habilitar
 * WebGPU de verdad hay que vendorizar el árbol de `renderers/webgpu` (ver el reporte del agente).
 *
 * Octane-safe / cliente: sin estado global mutable; cada llamada devuelve su propio renderer.
 */

import * as THREE from 'three';

/**
 * Detección SÍNCRONA y barata (sin pedir adaptador): devuelve la mejor API *candidata*. Para WebGPU solo mira
 * si `navigator.gpu` existe (no confirma que haya adaptador; eso lo hace `probeRenderCapability`).
 *
 * @returns {'webgpu' | 'webgl2' | 'webgl' | 'none'}
 */
export function detectRenderCapability() {
    try {
        if (typeof navigator !== 'undefined' && navigator.gpu) { return 'webgpu'; }
    } catch (e) { /* navigator.gpu puede lanzar en contextos restringidos */ }
    try {
        const canvas = document.createElement('canvas');
        if (canvas.getContext('webgl2')) { return 'webgl2'; }
        if (canvas.getContext('webgl') || canvas.getContext('experimental-webgl')) { return 'webgl'; }
    } catch (e) { /* sin WebGL */ }
    return 'none';
}

/**
 * Detección ASÍNCRONA y precisa: para WebGPU PIDE un adaptador de verdad (puede no haberlo aunque exista la
 * API). Cae a la detección WebGL síncrona para el resto.
 *
 * @returns {Promise<'webgpu' | 'webgl2' | 'webgl' | 'none'>}
 */
export async function probeRenderCapability() {
    try {
        if (typeof navigator !== 'undefined' && navigator.gpu && typeof navigator.gpu.requestAdapter === 'function') {
            const adapter = await navigator.gpu.requestAdapter();
            if (adapter) { return 'webgpu'; }
        }
    } catch (e) { /* sin adaptador WebGPU: seguimos con WebGL */ }
    const sync = detectRenderCapability();
    return sync === 'webgpu' ? 'webgl2' : sync;
}

/**
 * Intenta crear un WebGPURenderer (three/addons). Devuelve el renderer ya inicializado, o `null` si WebGPU no
 * está disponible, el addon no está vendorizado, o la inicialización falla. Nunca lanza hacia afuera.
 *
 * @param {HTMLCanvasElement} canvas  canvas destino
 * @param {Object}            opts    { antialias }
 * @returns {Promise<object|null>}    WebGPURenderer o null
 */
export async function tryCreateWebGPURenderer(canvas, opts) {
    opts = opts || {};
    try {
        if (typeof navigator === 'undefined' || !navigator.gpu) { return null; }
        const adapter = await navigator.gpu.requestAdapter();
        if (!adapter) { return null; }
        // Import dinámico del addon SELF-HOST (resuelto por importmap). Si no está vendorizado, lanza → null.
        const moduleNs = await import('three/addons/renderers/webgpu/WebGPURenderer.js');
        const WebGPURenderer = moduleNs.default || moduleNs.WebGPURenderer;
        if (!WebGPURenderer) { return null; }
        const renderer = new WebGPURenderer({ canvas: canvas, antialias: opts.antialias !== false });
        if (typeof renderer.init === 'function') { await renderer.init(); }
        return renderer;
    } catch (e) {
        return null;
    }
}

/**
 * Crea el MEJOR renderer disponible, en cascada WebGPU → WebGL2 → WebGL. Devuelve `{ renderer, api }` o
 * `{ renderer: null, api: 'none' }` si no hay ningún contexto (el consumidor cae al fallback 2D).
 *
 * El renderer devuelto expone la API mínima común usada por el núcleo/consumidor (setSize, setPixelRatio,
 * render, dispose, domElement), así que sirve tanto para WebGPU como para WebGL.
 *
 * @param {HTMLCanvasElement} canvas  canvas destino
 * @param {Object}            opts    { antialias, preferWebGPU, pixelRatioCap }
 * @returns {Promise<{renderer: object|null, api: 'webgpu' | 'webgl2' | 'webgl' | 'none'}>}
 */
export async function createBestRenderer(canvas, opts) {
    opts = opts || {};
    const pixelRatioCap = typeof opts.pixelRatioCap === 'number' ? opts.pixelRatioCap : 2;

    if (opts.preferWebGPU !== false) {
        const gpu = await tryCreateWebGPURenderer(canvas, opts);
        if (gpu) {
            if (typeof gpu.setPixelRatio === 'function') {
                gpu.setPixelRatio(Math.min(window.devicePixelRatio || 1, pixelRatioCap));
            }
            return { renderer: gpu, api: 'webgpu' };
        }
    }

    // WebGL2 / WebGL: un WebGLRenderer estándar. three elige webgl2 si el contexto lo soporta.
    try {
        const renderer = new THREE.WebGLRenderer({ canvas: canvas, antialias: opts.antialias !== false, alpha: false });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, pixelRatioCap));
        const api = renderer.capabilities && renderer.capabilities.isWebGL2 ? 'webgl2' : 'webgl';
        return { renderer: renderer, api: api };
    } catch (e) {
        return { renderer: null, api: 'none' };
    }
}

export default { detectRenderCapability, probeRenderCapability, tryCreateWebGPURenderer, createBestRenderer };
