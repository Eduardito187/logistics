{{-- Cockpit de almacén: salud del nodo derivada de los read models reales. Selector de nodo por NOMBRE
     (nunca UUID), tarjetas de métricas y una lista de "qué necesita atención". Texto visible en inglés
     (regla 5). Degrada con elegancia: si no hay bins, muestra un estado vacío. --}}
<x-filament-panels::page>
    {{-- Selector de nodo (por nombre). Select nativo estilizado: en una Page de cockpit no usamos un
         Select de formulario Filament; el valor es el id del nodo pero solo se ve su nombre. --}}
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $selectedNodeLabel }}</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Live warehouse health from the WMS read models.') }}</p>
        </div>
        <div class="w-full sm:w-72">
            <label for="warehouse-cockpit-node" class="sr-only">{{ __('Node') }}</label>
            <select
                id="warehouse-cockpit-node"
                wire:model.live="nodeId"
                class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-950 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white"
            >
                <option value="">{{ __('All nodes') }}</option>
                @foreach ($nodes as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @php
        // Tarjetas de la cuadrícula: etiqueta, valor y tono. El tono resalta en rojo/ámbar las señales que
        // piden acción y deja el resto neutro.
        $occupancy = $metrics['occupancy_pct'];
        $tiles = [
            ['label' => __('Occupancy'), 'value' => $occupancy . '%', 'tone' => $occupancy >= 90 ? 'danger' : ($occupancy >= 75 ? 'warning' : 'neutral')],
            ['label' => __('Active bins'), 'value' => number_format($metrics['active_bins']), 'tone' => 'neutral'],
            ['label' => __('Occupied bins'), 'value' => number_format($metrics['occupied_bins']), 'tone' => 'neutral'],
            ['label' => __('SKUs on hand'), 'value' => number_format($metrics['skus_on_hand']), 'tone' => 'neutral'],
            ['label' => __('Reserved units'), 'value' => number_format($metrics['reserved_units']), 'tone' => 'neutral'],
            ['label' => __('Avg stock age (days)'), 'value' => $metrics['avg_stock_age_days'], 'tone' => 'neutral'],
            ['label' => __('Bins over capacity'), 'value' => number_format($metrics['over_capacity_bins']), 'tone' => $metrics['over_capacity_bins'] > 0 ? 'danger' : 'neutral'],
            ['label' => __('Dangling reservations'), 'value' => number_format($metrics['dangling_reservations']), 'tone' => $metrics['dangling_reservations'] > 0 ? 'danger' : 'neutral'],
            ['label' => __('Bins without geometry'), 'value' => number_format($metrics['bins_without_geometry']), 'tone' => $metrics['bins_without_geometry'] > 0 ? 'warning' : 'neutral'],
            ['label' => __('SKUs without barcode'), 'value' => number_format($metrics['skus_without_barcode']), 'tone' => $metrics['skus_without_barcode'] > 0 ? 'warning' : 'neutral'],
            ['label' => __('Count discrepancies (30d)'), 'value' => number_format($metrics['count_discrepancies']), 'tone' => $metrics['count_discrepancies'] > 0 ? 'warning' : 'neutral'],
        ];
        $toneClasses = [
            'danger' => 'text-danger-600 dark:text-danger-400',
            'warning' => 'text-warning-600 dark:text-warning-400',
            'neutral' => 'text-gray-950 dark:text-white',
        ];
    @endphp

    {{-- Refresco en vivo: el poll re-ejecuta getViewData() cada 30s manteniendo el nodo y la señal abierta.
         Tolerante por diseño: cada lectura degrada a 0/estado vacío, así el poll nunca rompe la pantalla. --}}
    <div wire:poll.30s class="space-y-6">
    @if ($metrics['total_bins'] === 0)
        <x-filament::section>
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <x-filament::icon icon="heroicon-o-building-storefront" class="h-10 w-10 text-gray-400" />
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('No warehouse locations yet') }}</h3>
                <p class="max-w-md text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Add warehouse locations for this node to see occupancy, reservations, and stock health here.') }}
                </p>
            </div>
        </x-filament::section>
    @else
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($tiles as $tile)
                <x-filament::section>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</p>
                    <p class="mt-1 text-2xl font-semibold {{ $toneClasses[$tile['tone']] }}">{{ $tile['value'] }}</p>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section>
            <x-slot name="heading">{{ __('Needs attention') }}</x-slot>
            <x-slot name="description">{{ __('Signals a warehouse keeper should act on, derived from live stock data.') }}</x-slot>

            @if (count($attention) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('All clear. No warehouse health signals right now.') }}</p>
            @else
                {{-- Cada señal es un botón: expande inline la lista de bins/SKU ofensores SIN navegar fuera
                     (drilldown servido por WarehouseBinMetrics::attentionDrilldown). Una señal abierta a la vez. --}}
                <ul class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($attention as $item)
                        @php($isOpen = $openSignal === $item['key'])
                        <li class="py-1">
                            <button
                                type="button"
                                wire:click="toggleSignal('{{ $item['key'] }}')"
                                aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
                                class="flex w-full items-center justify-between gap-3 rounded-lg px-1 py-2 text-left text-sm transition hover:bg-gray-50 dark:hover:bg-white/5"
                            >
                                <span class="flex items-center gap-2 text-gray-950 dark:text-white">
                                    <x-filament::icon
                                        :icon="$isOpen ? 'heroicon-m-chevron-down' : 'heroicon-m-chevron-right'"
                                        class="h-4 w-4 flex-shrink-0 text-gray-400"
                                    />
                                    <span>{{ $item['label'] }}</span>
                                </span>
                                <span @class([
                                    'rounded-full px-2 py-0.5 text-xs font-semibold',
                                    'bg-danger-50 text-danger-700 dark:bg-danger-400/10 dark:text-danger-400' => $item['tone'] === 'danger',
                                    'bg-warning-50 text-warning-700 dark:bg-warning-400/10 dark:text-warning-400' => $item['tone'] === 'warning',
                                ])>{{ number_format($item['count']) }}</span>
                            </button>

                            @if ($isOpen)
                                <div class="mb-2 ml-6 mt-1 rounded-lg border border-gray-100 bg-gray-50 p-3 dark:border-white/5 dark:bg-white/5">
                                    @if (count($drilldownItems) === 0)
                                        <p class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ __('No offending bins to show right now. They may have just been resolved.') }}
                                        </p>
                                    @else
                                        <ul class="divide-y divide-gray-100 dark:divide-white/10">
                                            @foreach ($drilldownItems as $drill)
                                                <li class="flex items-center justify-between gap-3 py-1 text-xs">
                                                    <span class="font-medium text-gray-950 dark:text-white">{{ $drill['location'] }}</span>
                                                    @if ($drill['detail'] !== '')
                                                        <span class="truncate text-right text-gray-500 dark:text-gray-400">{{ $drill['detail'] }}</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @endif
    </div>
</x-filament-panels::page>
