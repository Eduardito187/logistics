<x-filament-panels::page>
    {{-- NET-001 + NET-003: grafo force-directed de la red + diagrama de flujo de estados. Dibujo 100%
         self-host en canvas (CERO CDN). Los datos salen del QueryBus (CQRS) y se serializan en una isla. --}}

    {{-- ─── Grafo de la red ──────────────────────────────────────────────────────────────────────── --}}
    <x-filament::section>
        <x-slot name="heading">{{ __('Network graph') }}</x-slot>
        <x-slot name="description">{{ __('Nodes sized by volume, colored by SLA. Edges are corridors between nodes.') }}</x-slot>
        <x-slot name="headerEnd">
            <div class="flex gap-2">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-link" data-dismac-deeplink>
                    {{ __('Copy link to this view') }}
                </x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" data-dismac-export="graph">
                    {{ __('Export PNG') }}
                </x-filament::button>
            </div>
        </x-slot>

        <div wire:ignore>
            {{-- El canvas lo gestiona el núcleo del grafo; wire:ignore evita que un re-render de Livewire lo pise. --}}
            <div id="network-graph-canvas" style="height: 70vh; width: 100%; border-radius: 0.5rem; overflow: hidden; background:#0b1220;"></div>
        </div>

        {{-- Alternativa accesible (QA-002 / VZ-011): tabla equivalente del grafo para lectores de pantalla. --}}
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer text-gray-500">{{ __('Accessible table') }}</summary>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <caption class="sr-only">{{ __('Network nodes with volume and SLA') }}</caption>
                    <thead>
                        <tr class="text-gray-500">
                            <th class="pr-3 py-1">{{ __('Node') }}</th>
                            <th class="pr-3 py-1">{{ __('Type') }}</th>
                            <th class="pr-3 py-1">{{ __('Status') }}</th>
                            <th class="pr-3 py-1">{{ __('Volume') }}</th>
                            <th class="pr-3 py-1">{{ __('SLA') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($graph['nodes'] as $node)
                            <tr>
                                <td class="pr-3 py-1 font-medium">{{ $node['label'] }}</td>
                                <td class="pr-3 py-1">{{ $node['type'] }}</td>
                                <td class="pr-3 py-1">{{ $node['status'] }}</td>
                                <td class="pr-3 py-1">{{ $node['volume'] }}</td>
                                <td class="pr-3 py-1">{{ __(ucfirst($node['sla'])) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </x-filament::section>

    {{-- ─── Diagrama de flujo de estados ─────────────────────────────────────────────────────────── --}}
    <x-filament::section>
        <x-slot name="heading">{{ __('Tracking state flow') }}</x-slot>
        <x-slot name="description">{{ __('Live order lifecycle: live counts per state highlight where the flow gets stuck.') }}</x-slot>
        <x-slot name="headerEnd">
            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" data-dismac-export="states">
                {{ __('Export PNG') }}
            </x-filament::button>
        </x-slot>

        <div wire:ignore>
            <div id="state-flow-canvas" style="height: 60vh; width: 100%; border-radius: 0.5rem; overflow: hidden; background:#0b1220;"></div>
        </div>

        {{-- Alternativa accesible: conteo vivo por estado. --}}
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer text-gray-500">{{ __('Accessible table') }}</summary>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <caption class="sr-only">{{ __('Tracking states with live counts') }}</caption>
                    <thead>
                        <tr class="text-gray-500">
                            <th class="pr-3 py-1">{{ __('State') }}</th>
                            <th class="pr-3 py-1">{{ __('Count') }}</th>
                            <th class="pr-3 py-1">{{ __('Role') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($flow['states'] as $state)
                            <tr>
                                <td class="pr-3 py-1 font-medium">{{ $stateLabels[$state['code']] ?? $state['code'] }}</td>
                                <td class="pr-3 py-1">{{ $state['count'] }}</td>
                                <td class="pr-3 py-1">
                                    @if ($state['initial']) {{ __('Start') }}
                                    @elseif ($state['terminal']) {{ __('Final') }}
                                    @else {{ __('In flight') }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </x-filament::section>

    {{-- Isla de datos: grafo + flujo + etiquetas. json_encode EXPLÍCITO (no @json) y con flags de escape. --}}
    @php
        $networkGraphData = [
            'graph' => $graph,
            'flow' => $flow,
            'stateLabels' => $stateLabels,
        ];
        $networkGraphLabels = [
            'graphAria' => __('Network graph: nodes are facilities, edges are corridors'),
            'flowAria' => __('Tracking state flow diagram with live counts'),
            'sla' => __('SLA'),
            'volume' => __('Volume'),
            'copied' => __('Copied!'),
        ];
    @endphp
    <div id="network-graph-data" hidden aria-hidden="true">{!! json_encode($networkGraphData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    @assets
        {{-- Ciclo de vida SPA: libera los visores al navegar (mismo helper que los mapas). CERO CDN. --}}
        <script src="{{ asset('js/dismac-live.js') }}"></script>
    @endassets

    @script
        <script>
            // Corre al montar el componente (carga directa por URL) y tras cada navegación SPA.
            (async () => {
                let data = {};
                try {
                    const el = document.getElementById('network-graph-data');
                    data = el ? JSON.parse(el.textContent || '{}') : {};
                } catch (e) { data = {}; }

                try {
                    const mod = await import('{{ asset('js/graph/pages/network-graph.js') }}');
                    mod.initNetworkGraph({
                        graphContainerId: 'network-graph-canvas',
                        flowContainerId: 'state-flow-canvas',
                        component: $wire.__instance,
                        data: {
                            graph: data.graph || {},
                            flow: data.flow || {},
                            stateLabels: data.stateLabels || {},
                        },
                        labels: @js($networkGraphLabels),
                    });
                } catch (error) {
                    if (window.console && window.console.error) {
                        window.console.error('NetworkGraph: failed to mount', error);
                    }
                }
            })();
        </script>
    @endscript
</x-filament-panels::page>
