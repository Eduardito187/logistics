{{--
    Demo de la biblioteca `dismac-charts` (VZ-001). Vista de DESARROLLO: NO se registra ruta aquí (el
    coordinador decide dónde montarla). Muestra un ejemplo de cada tipo de gráfico + tiles/sparklines
    de KPI, en modo OSCURO y CLARO lado a lado, para revisar paleta y accesibilidad.

    CERO CDN: ECharts se carga SELF-HOST vía <script type="importmap"> que resuelve el specifier
    "echarts" a asset('vendor/echarts/echarts.esm.min.js'); la lib propia se importa como módulo ESM.

    Snippet de ruta sugerido para el coordinador (SOLO en entornos no productivos):
        if (app()->environment('local', 'staging')) {
            Route::get('/dev/charts', fn () => view('dev.charts-demo'))->name('dev.charts');
        }
--}}
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DisTrack charts — demo</title>
    <style>
        body { margin: 0; font-family: Barlow, system-ui, -apple-system, "Segoe UI", sans-serif; }
        .demo-pane { padding: 1.5rem; }
        /* El modo lo fija cada panel con su color-scheme; la demo muestra ambos a la vez. */
        #demo-dark { background: #0b0b0b; color: #efefef; }
        #demo-light { background: #f9f9f9; color: #191919; }
        .demo-pane h2 { font-size: 1rem; font-weight: 700; margin: 0 0 1rem; }
        .demo-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
        .demo-charts { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 1.25rem; }
        .demo-spark { margin-bottom: 1.25rem; }
    </style>

    {{-- CERO CDN: importmap SELF-HOST. Resuelve "echarts" a la build ESM vendorizada. Debe ir antes de --}}
    {{-- cualquier import de módulos. (Vendorizar según el README de public/js/charts/.) --}}
    <script type="importmap">
        {
            "imports": {
                "echarts": "{{ asset('vendor/echarts/echarts.esm.min.js') }}"
            }
        }
    </script>
</head>
<body>
    <section id="demo-dark" class="demo-pane">
        <h2>Dark mode (DisTrack Noche #141414)</h2>
        <div class="demo-kpis" data-kpis></div>
        <div class="demo-spark" data-sparkline></div>
        <div class="demo-charts" data-charts></div>
    </section>

    <section id="demo-light" class="demo-pane">
        <h2>Light mode (surface #ffffff)</h2>
        <div class="demo-kpis" data-kpis></div>
        <div class="demo-spark" data-sparkline></div>
        <div class="demo-charts" data-charts></div>
    </section>

    {{-- Importa el módulo de la demo y arranca; el disposer se corre al salir (sin fugas SPA). --}}
    <script type="module">
        import { start } from '{{ asset('js/charts/demo.js') }}';
        const dispose = start();
        window.addEventListener('pagehide', dispose, { once: true });
    </script>
</body>
</html>
