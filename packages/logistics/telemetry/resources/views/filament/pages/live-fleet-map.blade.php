{{-- Cockpit de telemetría "operaciones-primero": a la izquierda el mapa en vivo de la flota y a la derecha --}}
{{-- el panel de EXCEPCIONES accionables (alertas sin reconocer y vehículos inactivos/ralentí). Con WebGL el --}}
{{-- mapa usa MapLibre (dismac-map-core): camiones con movimiento suave (interpolación entre pings), rumbo y --}}
{{-- estela (MP-003), ruta del plan pegada a calles con recorrido/por recorrer, paradas numeradas y off-route --}}
{{-- (MP-004). Sin WebGL cae a Leaflet (la experiencia previa, intacta). El refresco es por polling. Nada de --}}
{{-- UUID visible: la placa se resuelve server-side. --}}
<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Mapa (ocupa 2/3 en escritorio). El div lo gestiona el motor de mapas → wire:ignore. --}}
        <div class="lg:col-span-2">
            <div wire:ignore>
                <div id="live-fleet-map" style="height: 70vh; width: 100%; border-radius: 0.5rem; z-index: 0;"></div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:9999px;background:#16a34a;"></span>
                    {{ __('Moving') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:9999px;background:#6b7280;"></span>
                    {{ __('Idle') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:18px;border-top:3px solid #111827;"></span>
                    {{ __('Traveled') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:18px;border-top:3px solid #E2231A;"></span>
                    {{ __('Remaining') }}
                </span>
            </div>
        </div>

        {{-- Panel de excepciones accionables (ocupa 1/3). Lo llena/actualiza el JS con el polling. --}}
        <div class="lg:col-span-1">
            <div
                wire:ignore
                id="fleet-exceptions"
                class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900"
                style="max-height: 70vh; overflow-y: auto;"
            >
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Loading exceptions…') }}</p>
            </div>
        </div>
    </div>

    {{-- Isla de datos: todo lo que el mapa necesita, serializado dentro del componente. Se re-renderiza en
         cada render de Livewire y navegación SPA, así el init siempre lee datos frescos. json_encode
         EXPLÍCITO (no @json) para no depender del parser de argumentos de Blade. --}}
    @php
        $fleetData = [
            'positions' => $positions,
            'exceptions' => $exceptions,
            'plates' => $plates,
            'tileUrl' => config('maps.tile_url'),
            'tileAttribution' => config('maps.tile_attribution', '© OpenStreetMap'),
            'tileMaxZoom' => (int) config('maps.tile_max_zoom', 19),
            // Host de OSRM para pegar la traza GPS a calles reales (map matching). Servicio de ruteo, no CDN de teselas.
            'osrmHost' => rtrim(config('logistics-telemetry.osrm_host', config('logistics-planning.osrm_host', 'https://router.project-osrm.org')), '/'),
            // URL del service worker de caché offline de teselas (MP-010); self-host desde la raíz.
            'swUrl' => asset('sw-map-tiles.js'),
        ];
    @endphp
    <div id="live-fleet-data" hidden aria-hidden="true">{!! json_encode($fleetData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    @assets
        {{-- MapLibre GL (build UMD → window.maplibregl) + su CSS. Motor principal (3D, marcadores animados). --}}
        <link rel="stylesheet" href="{{ asset('vendor/maplibre/maplibre-gl.css') }}" />
        <script src="{{ asset('vendor/maplibre/maplibre-gl.js') }}"></script>
        {{-- Leaflet vendorizado: motor de RESPALDO sin WebGL. CERO CDN. --}}
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" />
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
        {{-- Helpers compartidos: teselas Leaflet (fallback) y ciclo de vida del polling/mapa en SPA. --}}
        <script src="{{ asset('js/dismac-maps.js') }}"></script>
        <script src="{{ asset('js/dismac-live.js') }}"></script>
    @endassets

    @script
        <script>
            // @@script corre al montar el componente y tras cada navegación SPA. El módulo de página importa el
            // núcleo dismac-map-core y decide MapLibre (WebGL) o Leaflet (fallback).
            (async () => {
                let data = {};
                try {
                    const el = document.getElementById('live-fleet-data');
                    data = el ? JSON.parse(el.textContent || '{}') : {};
                } catch (e) { data = {}; }

                try {
                    const mod = await import('{{ asset('js/map-core/pages/live-fleet-map.js') }}');
                    mod.initLiveFleetMap({
                        containerId: 'live-fleet-map',
                        panelId: 'fleet-exceptions',
                        wire: $wire,
                        component: $wire.__instance,
                        data: data,
                        labels: {
                            mapAria: @js(__('Live fleet map')),
                            moving: @js(__('Moving')),
                            idle: @js(__('Idle')),
                            speed: @js(__('Speed')),
                            recordedAt: @js(__('Recorded at')),
                            exceptions: @js(__('Exceptions')),
                            unackAlerts: @js(__('Unacknowledged alerts')),
                            idleVehicles: @js(__('Idle vehicles')),
                            acknowledge: @js(__('Acknowledge')),
                            allClear: @js(__('All clear — no exceptions')),
                            idling: @js(__('Idling')),
                            stopped: @js(__('Stopped')),
                            delivered: @js(__('Delivered')),
                            pending: @js(__('Pending')),
                            justNow: @js(__('just now')),
                            m: @js(__('m')),
                            h: @js(__('h')),
                            // Time-lapse del día (MP-009): scrubber temporal de salidas/entregas/incidentes.
                            timeLapse: {
                                title: @js(__('Day time-lapse')),
                                replayDay: @js(__('Replay day')),
                                play: @js(__('Play')),
                                pause: @js(__('Pause')),
                                noData: @js(__('No activity to replay for this day')),
                            },
                        },
                    });
                } catch (error) {
                    if (window.console && window.console.error) {
                        window.console.error('LiveFleetMap: fallo al montar el mapa', error);
                    }
                }
            })();
        </script>
    @endscript
</x-filament-panels::page>
