<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-4">
        {{-- Panel de edición --}}
        <div class="lg:col-span-1">
            <x-filament::section>
                <x-slot name="heading">{{ __('Coverage zone') }}</x-slot>

                <div class="space-y-4">
                    <div>
                        <x-dismac-select
                            wire:key="coverage-select-zone"
                            property="zoneId"
                            live
                            :label="__('Edit existing zone')"
                            :placeholder="'— ' . __('New zone') . ' —'"
                            :options="array_merge(
                                [['value' => '', 'label' => '— ' . __('New zone') . ' —']],
                                array_map(fn ($z) => ['value' => $z['id'], 'label' => $z['name']], $zoneOptions),
                            )"
                        />
                        <div class="mt-2 flex gap-2">
                            <x-filament::button size="xs" color="gray" wire:click="loadZone">{{ __('Load') }}</x-filament::button>
                            <x-filament::button size="xs" color="gray" wire:click="newZone">{{ __('New zone') }}</x-filament::button>
                        </div>
                    </div>

                    <div>
                        <label for="coverage-zone-name" class="text-sm font-medium">{{ __('Zone name') }}</label>
                        <input id="coverage-zone-name" aria-label="{{ __('Zone name') }}" type="text" wire:model="name" class="fi-input mt-1 block w-full rounded-lg border-gray-300 text-sm dark:bg-white/5" placeholder="{{ __('e.g. South zone') }}">
                    </div>

                    <div>
                        <x-dismac-select
                            wire:key="coverage-select-municipality"
                            property="parentAreaId"
                            live
                            :label="__('Municipality / City')"
                            placeholder="—"
                            :options="array_merge(
                                [['value' => '', 'label' => '—']],
                                array_map(fn ($id, $cityName) => ['value' => (string) $id, 'label' => $cityName], array_keys($cities), array_values($cities)),
                            )"
                        />
                    </div>

                    <p class="text-xs text-gray-500">
                        {{ __('Use the polygon tool on the map to draw the coverage area. Click to add points, double-click to finish, drag points to adjust.') }}
                    </p>

                    <x-filament::button class="w-full" wire:click="save" icon="heroicon-m-check">
                        {{ __('Save zone') }}
                    </x-filament::button>
                </div>
            </x-filament::section>
        </div>

        {{-- Mapa --}}
        <div class="lg:col-span-3">
            <x-filament::section class="p-0">
                {{-- wire:ignore es CRÍTICO: el div del mapa lo gestiona el motor de mapas (MapLibre o Leaflet), --}}
                {{-- que inyecta canvas/panes/capas. Sin él, cada re-render de Livewire (los selects `live`, --}}
                {{-- "Load", "Save") morfa este div de vuelta al HTML vacío del servidor y BORRA el mapa (bug: --}}
                {{-- "el mapa desaparece"). Con wire:ignore, Livewire nunca toca este subárbol. --}}
                <div wire:ignore>
                    <div id="coverage-map" style="height: 70vh; width: 100%; border-radius: 0.5rem; z-index: 0;"></div>
                </div>
            </x-filament::section>
        </div>
    </div>

    {{-- Isla de datos: todo lo que el mapa necesita, serializado aquí dentro del componente. Se re-renderiza
         (y por tanto se refresca) en cada render de Livewire y en cada navegación SPA, así el init siempre lee
         datos frescos. Va DENTRO de <x-filament-panels::page> (hijo del root único), no es un segundo root.
         No usamos @@js/@@script: en una Filament Page rompen el detector de root único de Livewire. --}}
    @php
        // Arma la isla de datos con json_encode EXPLÍCITO (no la directiva @json): así la compilación no depende
        // del parser de argumentos de Blade sobre un array multilínea con llamadas anidadas (__()/config()), que
        // es lo que antes generaba un "Unclosed '[' ... does not match ')'" al compilar. JSON_HEX_TAG evita que
        // un '<' en los datos rompa el <div>; JSON_UNESCAPED_UNICODE deja '©' legible (no la entidad &copy;).
        $coverageData = [
            'zones' => $zones,
            'nodes' => $nodes,
            // Puntos de entrega recientes para el heatmap de densidad (capa temática MP-005).
            'demand' => $demand,
            // Flujos de envíos origen→destino entre nodos para los arcos deck.gl (CT-002).
            'flows' => $flows,
            'tileUrl' => config('maps.tile_url'),
            'tileAttribution' => config('maps.tile_attribution', '© OpenStreetMap'),
            'tileMaxZoom' => (int) config('maps.tile_max_zoom', 19),
            // URL del service worker de caché offline de teselas (MP-010); self-host desde la raíz.
            'swUrl' => asset('sw-map-tiles.js'),
        ];
    @endphp
    <div id="coverage-map-data" hidden aria-hidden="true">{!! json_encode($coverageData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    {{-- Carga de assets e init con las directivas de Livewire @@assets/@@script. @@assets inyecta el motor
         de mapas (MapLibre principal + Leaflet/Geoman de respaldo) y los helpers UNA sola vez y los conserva
         entre navegaciones SPA; @@script corre el init al montar el componente TANTO en la carga directa por
         URL como tras cada navegación wire:navigate, dentro del root único de la Page y con el `$wire` del
         componente disponible. El módulo de página importa el núcleo dismac-map-core y elige MapLibre (si hay
         WebGL) o Leaflet (fallback); el núcleo y el módulo son ESM self-host (CERO CDN). --}}
    @assets
        {{-- MapLibre GL (build UMD → window.maplibregl) + su CSS. Motor principal (3D, extrusión, heatmap). --}}
        <link rel="stylesheet" href="{{ asset('vendor/maplibre/maplibre-gl.css') }}" />
        <script src="{{ asset('vendor/maplibre/maplibre-gl.js') }}"></script>
        {{-- deck.gl (arcos de envíos origen→destino, CT-001/002) queda DIFERIDO a la ola 3: su build arrastra --}}
        {{-- advisories "high" transitivos (@loaders.gl/*, image-size, texture-compressor) que romperían el gate --}}
        {{-- `npm audit --audit-level=high` del CI. El puente (deck-overlay.js) y el módulo de arcos son --}}
        {{-- TOLERANTES: con `window.deck` ausente la capa queda inerte y el resto del mapa funciona igual. --}}
        {{-- Para habilitarlo: vendorizar un build UMD de deck.gl a public/vendor/deckgl/ sin esos loaders --}}
        {{-- vulnerables, agregar la línea de copia en vite y descomentar el <script> de abajo. --}}
        {{-- <script src="{{ asset('vendor/deckgl/deck.gl.min.js') }}"></script> --}}
        {{-- Leaflet + Geoman vendorizados: motor de RESPALDO (y editor Geoman completo) sin WebGL. CERO CDN. --}}
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" />
        <link rel="stylesheet" href="{{ asset('vendor/leaflet-geoman/leaflet-geoman.css') }}" />
        {{-- Orden crítico: leaflet ANTES de geoman y de los helpers. Servidos desde self (CERO CDN). --}}
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
        <script src="{{ asset('js/dismac-maps.js') }}"></script>
        {{-- Libera el mapa al navegar en SPA (evita mapas colgados / "already initialized" al revisitar). --}}
        <script src="{{ asset('js/dismac-live.js') }}"></script>
        <script src="{{ asset('vendor/leaflet-geoman/leaflet-geoman.min.js') }}"></script>
    @endassets

    @script
        <script>
            // @@script corre al montar el componente (carga directa por URL) y tras cada navegación SPA. El
            // módulo de página importa el núcleo dismac-map-core y decide MapLibre (WebGL) o Leaflet (fallback).
            (async () => {
                let data = {};
                try {
                    const dataEl = document.getElementById('coverage-map-data');
                    data = dataEl ? JSON.parse(dataEl.textContent || '{}') : {};
                } catch (e) { data = {}; }

                try {
                    const mod = await import('{{ asset('js/map-core/pages/coverage-map.js') }}');
                    mod.initCoverageMap({
                        containerId: 'coverage-map',
                        wire: $wire,
                        component: $wire.__instance,
                        data: data,
                        labels: {
                            mapAria: @js(__('Coverage and nodes map')),
                            layersTitle: @js(__('Layers')),
                            layerZones: @js(__('Coverage Zones')),
                            layerNodes: @js(__('Nodes')),
                            layerHeat: @js(__('Order density')),
                            layerServiceAreas: @js(__('Service areas (approx.)')),
                            layerFlows: @js(__('Shipment flows')),
                            serviceAreasHint: @js(__('Enable, then click a node to show its reach.')),
                            drawZone: @js(__('Draw zone')),
                        },
                    });
                } catch (error) {
                    if (window.console && window.console.error) {
                        window.console.error('CoverageMap: fallo al montar el mapa', error);
                    }
                }
            })();
        </script>
    @endscript
</x-filament-panels::page>
