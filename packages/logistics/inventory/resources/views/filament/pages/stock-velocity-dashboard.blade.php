{{-- Cockpit Stock velocity (ABC): tiles de resumen + visual ABC (barras) + tabla nativa de Filament con
     la salida por SKU y su clasificación ABC. Todo derivado del ledger (lectura on-demand por el QueryBus).
     Solo lectura. Texto visible en inglés (regla 5). CERO CDN: el visual son divs/CSS, sin librería. --}}
<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Contexto del filtro vigente. --}}
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('Warehouse') }}: <span class="font-medium">{{ $warehouseLabel }}</span>
            &middot; {{ __('From') }} {{ $from ?? '—' }} {{ __('To') }} {{ $to ?? '—' }}
        </p>

        {{-- Tiles de cabecera: salida total, SKUs y reparto A/B/C. --}}
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold">{{ number_format($totalOutflow) }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Total outflow') }}</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold">{{ number_format($skuTotal) }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('SKUs with outflow') }}</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold">{{ number_format($classCounts['A']) }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Class A SKUs') }}</div>
            </x-filament::section>
            <x-filament::section class="text-center">
                <div class="text-2xl font-bold">{{ number_format($classCounts['B']) }} / {{ number_format($classCounts['C']) }}</div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Class B / C SKUs') }}</div>
            </x-filament::section>
        </div>

        {{-- Visual ABC: barras del reparto de SKUs por clase (ancho = % de SKUs en esa clase). Sin librería. --}}
        @if ($skuTotal > 0)
            <x-filament::section>
                <x-slot name="heading">{{ __('ABC distribution') }}</x-slot>
                <x-slot name="description">{{ __('Share of SKUs by class (A = top movers, Pareto).') }}</x-slot>
                <div class="space-y-3">
                    @foreach (['A' => 'bg-success-500', 'B' => 'bg-warning-500', 'C' => 'bg-gray-400'] as $class => $barColor)
                        <div class="flex items-center gap-3">
                            <span class="w-6 text-sm font-medium">{{ $class }}</span>
                            <div class="relative h-3 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                <div class="{{ $barColor }} h-3 rounded-full" style="width: {{ $classBars[$class] }}%"></div>
                            </div>
                            <span class="w-20 text-right text-sm text-gray-500 dark:text-gray-400">
                                {{ number_format($classCounts[$class]) }} ({{ $classBars[$class] }}%)
                            </span>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Detalle por SKU: tabla nativa de Filament (orden, búsqueda y paginación reales). --}}
        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
