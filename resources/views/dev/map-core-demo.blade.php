{{--
    Demo de desarrollo del núcleo dismac-map-core (MP-001, Ola 0).

    Página autónoma (NO Filament, NO SPA) para verificar el núcleo de mapas MapLibre self-host:
    pitch/bearing (3D), una geocerca extruida y 1000 marcadores. El coordinador registra la ruta de
    dev (ver el snippet del reporte); este archivo NO registra ninguna ruta.

    CERO CDN: MapLibre (dist + css) y el núcleo se sirven desde el propio origen con asset(). Las
    teselas salen de config/maps.php (MAP_TILE_URL), la misma fuente raster OSM self-host que Leaflet.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Map Core Demo — DisTrack</title>

    {{-- MapLibre GL JS vendorizado (build UMD → publica window.maplibregl) + su CSS. Self-host. --}}
    <link rel="stylesheet" href="{{ asset('vendor/maplibre/maplibre-gl.css') }}">
    <script src="{{ asset('vendor/maplibre/maplibre-gl.js') }}"></script>

    <style>
        html, body { margin: 0; height: 100%; background: #141414; color: #f3f3f1;
            font-family: system-ui, sans-serif; }
        #map-core-demo { position: absolute; inset: 0; }
        #demo-status { position: absolute; top: 12px; left: 12px; z-index: 10;
            background: rgba(20, 20, 20, 0.85); color: #f3f3f1; padding: 8px 12px;
            border-radius: 6px; font-size: 13px; max-width: 70vw; }
    </style>
</head>
<body>
    {{-- Región del mapa (accesible: el núcleo le pone role/aria-label/tabindex). --}}
    <div id="map-core-demo"></div>
    {{-- Estado legible para humanos y lectores de pantalla. --}}
    <div id="demo-status" role="status" aria-live="polite">Initializing…</div>

    <script>
        // Configuración inyectada desde el backend: teselas de config/maps.php (sin hardcodear CDN).
        window.DismacMapCoreDemo = {
            tileUrl: @js(config('maps.tile_url')),
            attribution: @js(config('maps.tile_attribution', '&copy; OpenStreetMap')),
            maxZoom: @js((int) config('maps.tile_max_zoom', 19)),
            theme: 'dark',
        };
    </script>
    {{-- El núcleo y la demo son ESM self-host; el import relativo de demo.js resuelve a dismac-map-core.js. --}}
    <script type="module" src="{{ asset('js/map-core/demo.js') }}"></script>
</body>
</html>
