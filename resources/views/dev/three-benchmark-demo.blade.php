{{--
    Vista de desarrollo del BENCHMARK 3D (E3D-013). Página autónoma (fuera de Filament) para medir fps con una
    escena de estrés de N cajas instanciadas (E3D-002), mostrar la capacidad de render detectada (E3D-008) y el
    presupuesto de memoria GPU (E3D-007). El resultado se publica en window.__DISMAC_BENCH__ para que un runner
    headless (CI) lo lea y compare contra un umbral de fps.

    NO está registrada en rutas: el coordinador agrega la ruta de dev (ver el reporte del agente). CERO CDN:
    Three.js y OrbitControls se resuelven por el importmap SELF-HOST de abajo, apuntando solo a asset().
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>3D benchmark</title>
    <style>
        :root { color-scheme: dark; }
        html, body { margin: 0; height: 100%; background: #0b1220; color: #e5e7eb;
            font: 14px/1.4 ui-sans-serif, system-ui, -apple-system, sans-serif; }
        .wrap { display: flex; flex-direction: column; height: 100vh; }
        .toolbar { display: flex; align-items: center; gap: .75rem; padding: .6rem .9rem; flex-wrap: wrap;
            border-bottom: 1px solid rgba(148,163,184,.25); }
        .toolbar h1 { font-size: .95rem; margin: 0 .75rem 0 0; font-weight: 600; }
        .toolbar label { font-size: .78rem; color: #94a3b8; }
        .toolbar input { width: 7rem; background: rgba(255,255,255,.06); color: #e5e7eb;
            border: 1px solid rgba(148,163,184,.3); border-radius: .4rem; padding: .3rem .5rem; font-size: .8rem; }
        .toolbar button { background: rgba(255,255,255,.08); color: #e5e7eb; border: 1px solid rgba(148,163,184,.3);
            border-radius: .4rem; padding: .35rem .7rem; font-size: .8rem; cursor: pointer; }
        .toolbar button:hover { background: rgba(255,255,255,.16); }
        .toolbar button:disabled { opacity: .5; cursor: default; }
        .stage { position: relative; flex: 1; min-height: 0; }
        #bench-canvas { display: block; width: 100%; height: 100%; }
        #bench-canvas:focus-visible { outline: 2px solid #38bdf8; outline-offset: -2px; }
        .hud { position: absolute; left: .75rem; background: rgba(15,23,42,.82);
            border: 1px solid rgba(148,163,184,.35); border-radius: .4rem; padding: .4rem .6rem; font-size: .8rem; }
        #bench-out { bottom: .75rem; max-width: 80%; }
        #bench-mem { top: .75rem; color: #94a3b8; }
        #bench-cap { color: #94a3b8; }
        #bench-fallback { display: none; padding: 2rem; }
    </style>

    {{-- CERO CDN: importmap SELF-HOST. Esta página solo necesita three + OrbitControls (ya vendorizados). --}}
    <script type="importmap">
    {
        "imports": {
            "three": "{{ asset('vendor/three/three.module.min.js') }}",
            "three/addons/controls/OrbitControls.js": "{{ asset('vendor/three/OrbitControls.js') }}"
        }
    }
    </script>
</head>
<body>
    <div class="wrap">
        <div class="toolbar">
            <h1>3D benchmark</h1>
            <label for="bench-count">Boxes:</label>
            <input type="number" id="bench-count" value="50000" min="1" step="1000">
            <button type="button" id="bench-run">Run benchmark</button>
            <span id="bench-cap" style="margin-left:auto"></span>
        </div>
        <div class="stage">
            <canvas id="bench-canvas" aria-label="3D benchmark stress scene"></canvas>
            <div id="bench-mem" class="hud"></div>
            <div id="bench-out" class="hud">Set the box count and press Run benchmark.</div>
            <div id="bench-fallback">
                <h2>WebGL is not available</h2>
                <p>This browser or device cannot render the 3D scene, so the benchmark cannot run here.</p>
            </div>
        </div>
    </div>

    <script type="module" src="{{ asset('js/three-core/benchmark-demo.js') }}"></script>
</body>
</html>
