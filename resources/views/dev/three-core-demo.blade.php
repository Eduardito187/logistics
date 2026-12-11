{{--
    Vista de desarrollo del núcleo 3D (dismac-three-core). Página autónoma (fuera de Filament) para VALIDAR
    visualmente el núcleo: 10.000 cajas instanciadas (E3D-002) en un draw-call, GPU picking (E3D-005) y el
    perfil adaptativo de calidad (E3D-012); si no hay WebGL (QA-001) muestra el fallback 2D.

    NO está registrada en rutas: el coordinador agrega la ruta de dev (ver el reporte del agente). CERO CDN:
    Three.js y OrbitControls se resuelven por el importmap SELF-HOST de abajo, apuntando solo a asset(). El
    núcleo y el demo se cargan como módulos ESM self-host.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>3D core demo</title>
    <style>
        :root { color-scheme: dark; }
        html, body { margin: 0; height: 100%; background: #0b1220; color: #e5e7eb;
            font: 14px/1.4 ui-sans-serif, system-ui, -apple-system, sans-serif; }
        .wrap { display: flex; flex-direction: column; height: 100vh; }
        .toolbar { display: flex; align-items: center; gap: .75rem; padding: .6rem .9rem;
            border-bottom: 1px solid rgba(148,163,184,.25); }
        .toolbar h1 { font-size: .95rem; margin: 0 .75rem 0 0; font-weight: 600; }
        .toolbar button { background: rgba(255,255,255,.08); color: #e5e7eb; border: 1px solid rgba(148,163,184,.3);
            border-radius: .4rem; padding: .35rem .7rem; font-size: .8rem; cursor: pointer; }
        .toolbar button:hover { background: rgba(255,255,255,.16); }
        .stage { position: relative; flex: 1; min-height: 0; }
        #demo-canvas { display: block; width: 100%; height: 100%; }
        #demo-canvas:focus-visible { outline: 2px solid #38bdf8; outline-offset: -2px; }
        #demo-hud { position: absolute; left: .75rem; bottom: .75rem; max-width: 70%;
            background: rgba(15,23,42,.82); border: 1px solid rgba(148,163,184,.35); border-radius: .4rem;
            padding: .4rem .6rem; font-size: .8rem; pointer-events: none; }
        #demo-fallback { display: none; padding: 2rem; }
    </style>

    {{-- CERO CDN: importmap SELF-HOST. "three" lo importan el núcleo y OrbitControls; el addon se resuelve al
         OrbitControls self-host. Debe ir ANTES de cualquier import de módulos. --}}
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
            <h1>3D core demo</h1>
            <span style="font-size:.78rem;color:#94a3b8">Quality:</span>
            <button type="button" id="demo-q-auto">Auto</button>
            <button type="button" id="demo-q-high">High</button>
            <button type="button" id="demo-q-low">Low</button>
            <span style="margin-left:auto;font-size:.78rem;color:#94a3b8">Arrows rotate · +/- zoom · click/Enter to pick</span>
        </div>
        <div class="stage">
            <canvas id="demo-canvas" aria-label="3D core demo scene"></canvas>
            <div id="demo-hud"></div>
            <div id="demo-fallback">
                <h2>WebGL is not available</h2>
                <p>This browser or device cannot render the 3D scene. A real viewer would show a 2D floor plan and a table here (QA-001 fallback).</p>
            </div>
        </div>
    </div>

    <script type="module" src="{{ asset('js/three-core/demo.js') }}"></script>
</body>
</html>
