<x-filament-panels::page>
    {{-- Mapa de nodos de la red. El div lo gestiona el motor de mapas (MapLibre o Leaflet de respaldo), por
         eso va bajo wire:ignore: un re-render de Livewire no debe pisar el canvas/teselas ya montados. --}}
    <x-filament::section class="p-0">
        <div wire:ignore>
            <div id="node-map" style="height: 75vh; width: 100%; border-radius: 0.5rem; z-index: 0;"></div>
        </div>
    </x-filament::section>

    {{-- Isla de datos: nodos + config de teselas, serializada aquí dentro del componente. json_encode EXPLÍCITO
         (no @json): la compilación no depende del parser de argumentos de Blade. --}}
    @php
        $nodeMapData = [
            'nodes' => $nodes,
            'tileUrl' => config('maps.tile_url'),
            'tileAttribution' => config('maps.tile_attribution', '© OpenStreetMap'),
            'tileMaxZoom' => (int) config('maps.tile_max_zoom', 19),
            // URL del service worker de caché offline de teselas (MP-010); self-host desde la raíz.
            'swUrl' => asset('sw-map-tiles.js'),
        ];
    @endphp
    <div id="node-map-data" hidden aria-hidden="true">{!! json_encode($nodeMapData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    @assets
        {{-- MapLibre GL (build UMD → window.maplibregl) + su CSS. Self-host (CERO CDN). Motor principal. --}}
        <link rel="stylesheet" href="{{ asset('vendor/maplibre/maplibre-gl.css') }}" />
        <script src="{{ asset('vendor/maplibre/maplibre-gl.js') }}"></script>
        {{-- Leaflet vendorizado: motor de RESPALDO si el navegador no tiene WebGL. --}}
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" />
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
        {{-- Helpers compartidos: teselas Leaflet (fallback) y ciclo de vida SPA (libera el mapa al salir). --}}
        <script src="{{ asset('js/dismac-maps.js') }}"></script>
        <script src="{{ asset('js/dismac-live.js') }}"></script>
    @endassets

    @script
        <script>
            // @@script corre al montar el componente (carga directa por URL) y tras cada navegación SPA. El
            // módulo de página importa el núcleo dismac-map-core y decide MapLibre (WebGL) o Leaflet (fallback).
            (async () => {
                let data = {};
                try {
                    const el = document.getElementById('node-map-data');
                    data = el ? JSON.parse(el.textContent || '{}') : {};
                } catch (e) { data = {}; }

                try {
                    const mod = await import('{{ asset('js/map-core/pages/node-map.js') }}');
                    mod.initNodeMap({
                        containerId: 'node-map',
                        component: $wire.__instance,
                        data: data,
                        labels: { mapAria: @js(__('Network nodes map')) },
                    });
                } catch (error) {
                    if (window.console && window.console.error) {
                        window.console.error('NodeMap: fallo al montar el mapa', error);
                    }
                }
            })();
        </script>
    @endscript
</x-filament-panels::page>
