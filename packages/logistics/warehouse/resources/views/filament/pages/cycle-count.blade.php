{{-- Página Cycle count: cuerpo SCAN-FIRST persistente (F10.2). Se escanea ubicación + producto, se teclea la
     cantidad contada y al Enter se registra el conteo; la línea entra al feed vivo con su delta y el foco
     vuelve a la ubicación. Los conteos recientes son una TABLA NATIVA de Filament. El formulario completo
     sigue en la acción de cabecera. Producto SIEMPRE «Nombre (SKU)». Texto visible en inglés. --}}
<x-filament-panels::page>
    <div
        x-data
        x-on:cyclecount-focus-location.window="$nextTick(() => $refs.loc && $refs.loc.focus())"
        x-on:cyclecount-focus-sku.window="$nextTick(() => $refs.sku && $refs.sku.focus())"
        class="fi-section-content-ctn space-y-6"
    >
        {{-- ─────────────── Nodo de trabajo (una vez, recordado) ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Work node') }}</x-slot>
            <x-slot name="description">{{ __('Optional: scope counts to one node. Remembered for this session.') }}</x-slot>

            <label for="cc-node" class="sr-only">{{ __('Node') }}</label>
            <select
                id="cc-node"
                wire:model.live="nodeId"
                class="fi-input block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                style="max-width:28rem"
            >
                <option value="">{{ __('All nodes') }}</option>
                @foreach (\Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames::map() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </x-filament::section>

        {{-- ─────────────── Conteo persistente ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Scan to count') }}</x-slot>
            <x-slot name="description">{{ __('Scan the location, scan the product, enter the counted quantity.') }}</x-slot>

            <form wire:submit.prevent="recordScan" class="flex flex-wrap items-end gap-3">
                <div class="grow" style="min-width:12rem">
                    <label for="cc-loc" class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Location') }}</label>
                    <input
                        id="cc-loc"
                        x-ref="loc"
                        type="text"
                        autofocus
                        autocomplete="off"
                        wire:model="scanLocation"
                        wire:keydown.enter.prevent="$refs.sku.focus()"
                        placeholder="{{ __('Scan a location code…') }}"
                        class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                    />
                </div>
                <div class="grow" style="min-width:12rem">
                    <label for="cc-sku" class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Product') }}</label>
                    <input
                        id="cc-sku"
                        x-ref="sku"
                        type="text"
                        autocomplete="off"
                        wire:model="scanSku"
                        wire:keydown.enter.prevent="$refs.qty.focus()"
                        placeholder="{{ __('Scan a barcode or type a SKU…') }}"
                        class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                    />
                </div>
                <div style="width:10rem">
                    <label for="cc-qty" class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Counted quantity') }}</label>
                    <input
                        id="cc-qty"
                        x-ref="qty"
                        type="number"
                        min="0"
                        wire:model="scanCounted"
                        wire:keydown.enter.prevent="recordScan"
                        class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                    />
                </div>
                <x-filament::button type="submit" color="success" icon="heroicon-m-clipboard-document-check">
                    {{ __('Record count') }}
                </x-filament::button>
            </form>
        </x-filament::section>

        {{-- ─────────────── Feed vivo de la sesión ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Counted this session') }}</x-slot>
            <x-slot name="description">{{ __('Every count recorded since you opened this page, newest first.') }}</x-slot>

            @if (count($feed) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing counted yet. Scan a location to start.') }}</p>
            @else
                <ul class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($feed as $line)
                        <li class="flex items-center justify-between gap-4 py-2 text-sm">
                            <span class="text-gray-950 dark:text-white">{{ $line['product'] }}</span>
                            <span class="flex items-center gap-4 text-gray-500 dark:text-gray-400">
                                <span>{{ $line['location'] }}</span>
                                @if ($line['delta'] > 0)
                                    <span class="text-success-600 dark:text-success-400">+{{ $line['delta'] }}</span>
                                @elseif ($line['delta'] < 0)
                                    <span class="text-danger-600 dark:text-danger-400">{{ $line['delta'] }}</span>
                                @else
                                    <span>0</span>
                                @endif
                                <span>{{ $line['at'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>

        {{-- ─────────────── Conteos recientes: tabla nativa de Filament ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Recent cycle counts') }}</x-slot>
            <x-slot name="description">{{ __('Physical counts recorded against system quantity. A non-zero delta reconciles the inventory.') }}</x-slot>

            {{ $this->table }}
        </x-filament::section>
    </div>
</x-filament-panels::page>
