/**
 * benchmark.js — E3D-013: benchmark + presupuesto de fps.
 *
 * Da dos piezas:
 *   1) `FpsMeter` — medidor de fps por ventanas de tiempo: acumula frames y reporta fps promedio, mínimo y el
 *      percentil 1 (los peores frames, que es lo que se siente como "tirones").
 *   2) `runBenchmark(viewer, opts)` — monta una escena de ESTRÉS de N cajas instanciadas, la hace girar, mide
 *      durante `durationMs` y resuelve con el resultado. Deja el resultado en `window.__DISMAC_BENCH__` para que
 *      un runner headless (CI) lo lea y compare contra un umbral (presupuesto de fps). Limpia lo que montó.
 *
 * CERO CDN: importa `three` y el núcleo self-host. Sin estado global mutable salvo el punto de lectura
 * explícito para CI (`window.__DISMAC_BENCH__`), que es un resultado, no estado compartido entre requests.
 */

import * as THREE from 'three';
import { InstancedBoxes } from './dismac-three-core.js';

/** Clave global donde se publica el último resultado del benchmark, para lectura headless en CI. */
export const BENCH_RESULT_KEY = '__DISMAC_BENCH__';

/**
 * Medidor de fps: alimentá `sample(dt)` cada frame (dt en segundos). Reporta promedio, mínimo (peor frame) y
 * el percentil 1 de fps, además del conteo de frames.
 */
export class FpsMeter {
    constructor() {
        this._frames = 0;
        this._elapsed = 0;
        this._worstDt = 0;
        this._dts = [];
    }

    /**
     * Registra un frame.
     *
     * @param {number} dt  segundos del frame
     * @returns {void}
     */
    sample(dt) {
        if (!(dt > 0)) { return; }
        this._frames++;
        this._elapsed += dt;
        if (dt > this._worstDt) { this._worstDt = dt; }
        this._dts.push(dt);
    }

    /**
     * Resultado acumulado.
     *
     * @returns {{frames: number, seconds: number, fps: number, minFps: number, p1Fps: number}}
     */
    result() {
        const fps = this._elapsed > 0 ? this._frames / this._elapsed : 0;
        const minFps = this._worstDt > 0 ? 1 / this._worstDt : 0;
        // Percentil 1 de fps = el fps de los frames más LENTOS (dt más grande). Ordenamos dt descendente.
        let p1Fps = fps;
        if (this._dts.length > 0) {
            const sorted = this._dts.slice().sort(function (a, b) { return b - a; });
            const idx = Math.min(sorted.length - 1, Math.floor(sorted.length * 0.01));
            const dtP1 = sorted[idx];
            p1Fps = dtP1 > 0 ? 1 / dtP1 : fps;
        }
        return {
            frames: this._frames,
            seconds: Math.round(this._elapsed * 1000) / 1000,
            fps: Math.round(fps * 10) / 10,
            minFps: Math.round(minFps * 10) / 10,
            p1Fps: Math.round(p1Fps * 10) / 10,
        };
    }

    /**
     * Reinicia el acumulado.
     *
     * @returns {void}
     */
    reset() {
        this._frames = 0;
        this._elapsed = 0;
        this._worstDt = 0;
        this._dts = [];
    }
}

/**
 * Corre el benchmark de estrés. Monta N cajas instanciadas en una grilla cúbica, las rota y mide fps durante
 * `durationMs`. Resuelve con el resultado y lo publica en `window.__DISMAC_BENCH__`.
 *
 * @param {Object} viewer  visor de createViewer (debe ser `.supported`)
 * @param {Object} opts
 *   - count       int     cantidad de cajas (por defecto 50000)
 *   - durationMs  int     duración de la medición en ms (por defecto 5000)
 *   - warmupMs    int     ms de calentamiento sin medir (por defecto 600)
 *   - spin        boolean rotar la grilla para estrés de transform/draw (por defecto true)
 *   - gap         number  separación entre cajas en metros (por defecto 1.3)
 *   - onProgress(p)  hook con el avance 0..1 de la medición
 * @returns {Promise<{count: number} & ReturnType<FpsMeter['result']>>}
 */
export function runBenchmark(viewer, opts) {
    opts = opts || {};
    const count = Math.max(1, opts.count | 0 || 50000);
    const durationMs = Math.max(500, opts.durationMs | 0 || 5000);
    const warmupMs = Math.max(0, opts.warmupMs | 0 || 600);
    const spin = opts.spin !== false;
    const gap = typeof opts.gap === 'number' ? opts.gap : 1.3;

    const THREE_COLORS = [0x16a34a, 0xf59e0b, 0xe2231a, 0x38bdf8, 0x8b5cf6, 0xd4a373];

    // Grilla cúbica que contenga `count` cajas: lado = ceil(cuberaíz(count)).
    const side = Math.max(1, Math.ceil(Math.cbrt(count)));
    const span = (side - 1) * gap;

    const boxes = new InstancedBoxes({ count: count });
    let i = 0;
    for (let x = 0; x < side && i < count; x++) {
        for (let y = 0; y < side && i < count; y++) {
            for (let z = 0; z < side && i < count; z++) {
                boxes.set(i, {
                    position: [x * gap - span / 2, y * gap - span / 2, z * gap - span / 2],
                    size: [1, 1, 1],
                    color: THREE_COLORS[(x + y + z) % THREE_COLORS.length],
                });
                i++;
            }
        }
    }
    boxes.commit();
    viewer.add(boxes.object3d);
    if (viewer.resources && typeof viewer.resources.track === 'function') {
        viewer.resources.track(boxes.object3d);
    }
    viewer.frameSphere(new THREE.Vector3(0, 0, 0), span * 0.9);

    const meter = new FpsMeter();

    return new Promise(function (resolve) {
        let startedAt = null;

        // Medir desde dentro del bucle del núcleo vía onFrame (no abrimos un rAF propio).
        const prevOnFrame = viewer.onFrame;
        viewer.onFrame = function (dt, elapsed, v) {
            if (typeof prevOnFrame === 'function') { prevOnFrame(dt, elapsed, v); }
            if (spin) { boxes.object3d.rotation.y += dt * 0.3; }
            const now = (typeof performance !== 'undefined' ? performance.now() : Date.now());
            if (startedAt === null) { startedAt = now; }
            const sinceStart = now - startedAt;
            if (sinceStart < warmupMs) { return; }
            meter.sample(dt);
            const measured = sinceStart - warmupMs;
            if (typeof opts.onProgress === 'function') { opts.onProgress(Math.min(1, measured / durationMs)); }
            if (measured >= durationMs) { finish(); }
        };

        let done = false;
        function finish() {
            if (done) { return; }
            done = true;
            viewer.onFrame = prevOnFrame;
            const result = Object.assign({ count: count }, meter.result());
            // Publicar para lectura headless (CI).
            if (typeof window !== 'undefined') { window[BENCH_RESULT_KEY] = result; }
            // Limpiar lo que montó el benchmark.
            viewer.remove(boxes.object3d);
            if (viewer.resources && typeof viewer.resources.untrack === 'function') {
                viewer.resources.untrack(boxes.object3d);
            }
            boxes.dispose();
            resolve(result);
        }

        // Red de seguridad: si el bucle estuviera detenido, cerrar por tiempo de pared.
        if (typeof setTimeout === 'function') {
            setTimeout(finish, warmupMs + durationMs + 2000);
        }
    });
}

export default { FpsMeter, runBenchmark, BENCH_RESULT_KEY };
