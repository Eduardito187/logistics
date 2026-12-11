/**
 * benchmark-demo.js — controlador de la página dev de benchmark (E3D-013). Monta el visor del núcleo, aplica
 * el presupuesto de memoria (E3D-007), muestra la capacidad de render detectada (E3D-008) y corre el benchmark
 * de estrés con N cajas configurable, publicando el resultado en `window.__DISMAC_BENCH__` para CI.
 *
 * Solo dev: NO se registra en rutas de producción. `three` y OrbitControls los resuelve el importmap SELF-HOST
 * de la vista `resources/views/dev/three-benchmark-demo.blade.php` (CERO CDN).
 */
import { createViewer, supportsWebGL } from './dismac-three-core.js';
import { installMemoryBudget } from './memory.js';
import { detectRenderCapability } from './webgpu.js';
import { runBenchmark, BENCH_RESULT_KEY } from './benchmark.js';

(function () {
    'use strict';

    const canvas = document.getElementById('bench-canvas');
    const fallback = document.getElementById('bench-fallback');
    const countInput = document.getElementById('bench-count');
    const runBtn = document.getElementById('bench-run');
    const out = document.getElementById('bench-out');
    const capEl = document.getElementById('bench-cap');
    const memEl = document.getElementById('bench-mem');

    function setText(el, text) { if (el) { el.textContent = text; } }

    // E3D-008: mostrar la capacidad candidata de render (no bloquea nada).
    setText(capEl, 'Render capability: ' + detectRenderCapability());

    // QA-001: sin WebGL, fallback.
    if (!supportsWebGL()) {
        if (fallback) { fallback.style.display = 'block'; }
        if (canvas) { canvas.style.display = 'none'; }
        return;
    }

    const viewer = createViewer(canvas, { quality: 'high' });
    if (!viewer.supported) {
        if (fallback) { fallback.style.display = 'block'; }
        if (canvas) { canvas.style.display = 'none'; }
        return;
    }

    // E3D-007: presupuesto de memoria sobre el visor.
    installMemoryBudget(viewer);

    // HUD de memoria que se refresca con el bucle.
    viewer.onFrame = function () {
        if (!memEl) { return; }
        const stats = viewer.memoryStats();
        memEl.textContent = 'GPU memory — geometries: ' + stats.usage.geometries
            + ' · textures: ' + stats.usage.textures
            + ' · tracked objects: ' + stats.tracker.objects;
    };

    let running = false;
    async function run() {
        if (running) { return; }
        running = true;
        const count = Math.max(1, parseInt(countInput && countInput.value, 10) || 50000);
        setText(out, 'Running benchmark with ' + count + ' boxes…');
        if (runBtn) { runBtn.disabled = true; }
        try {
            const result = await runBenchmark(viewer, {
                count: count,
                durationMs: 5000,
                onProgress: function (p) { setText(out, 'Measuring… ' + Math.round(p * 100) + '%'); },
            });
            setText(out, 'Result — ' + result.fps + ' fps avg · ' + result.p1Fps + ' fps p1 · '
                + result.minFps + ' fps min · ' + result.frames + ' frames · ' + result.count + ' boxes'
                + ' (window.' + BENCH_RESULT_KEY + ')');
        } catch (error) {
            setText(out, 'Benchmark failed: ' + (error && error.message ? error.message : error));
        } finally {
            if (runBtn) { runBtn.disabled = false; }
            running = false;
        }
    }

    if (runBtn) { runBtn.addEventListener('click', run); }

    window.addEventListener('beforeunload', function () { viewer.dispose(); });
})();
