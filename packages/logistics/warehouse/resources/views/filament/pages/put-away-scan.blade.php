{{-- Página Put-away (scan): cuerpo SCAN-FIRST persistente (F10.1). El foco vive en el input de escaneo; al
     Enter del lector se resuelve el código, se preselecciona el bin sugerido y, con un segundo Enter en la
     cantidad, se ubica el stock y la línea entra al feed vivo. El nodo se elige una vez y se recuerda. El
     formulario completo (bin a mano) sigue disponible en la acción de cabecera. Texto visible en inglés. --}}
<x-filament-panels::page>
    {{-- Escucha los eventos de re-foco del componente para mantener el flujo manos-libres (Alpine, sin recargar). --}}
    <div
        x-data
        x-on:putaway-focus-scan.window="$nextTick(() => $refs.scan && $refs.scan.focus())"
        x-on:putaway-focus-quantity.window="$nextTick(() => $refs.qty && $refs.qty.select())"
        x-on:putaway-focus-node.window="$nextTick(() => $refs.node && $refs.node.focus())"
        class="fi-section-content-ctn space-y-6"
    >
        {{-- ─────────────── Nodo de trabajo (una vez, recordado) ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Work node') }}</x-slot>
            <x-slot name="description">{{ __('Choose the node once; it is remembered for every scan in this session.') }}</x-slot>

            <label for="putaway-node" class="sr-only">{{ __('Node') }}</label>
            <select
                id="putaway-node"
                x-ref="node"
                wire:model.live="nodeId"
                class="fi-input block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                style="max-width:28rem"
            >
                <option value="">{{ __('Choose a node…') }}</option>
                @foreach (\Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames::map() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </x-filament::section>

        {{-- ─────────────── Escaneo persistente ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Scan to put away') }}</x-slot>
            <x-slot name="description">{{ __('Scan the factory barcode; the best bin is suggested automatically.') }}</x-slot>

            <form wire:submit.prevent="resolveScan" class="flex flex-wrap items-end gap-3">
                <div class="grow" style="min-width:16rem">
                    <label for="putaway-scan" class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Factory barcode') }}</label>
                    <input
                        id="putaway-scan"
                        x-ref="scan"
                        type="text"
                        autofocus
                        autocomplete="off"
                        wire:model="scanBarcode"
                        wire:keydown.enter.prevent="resolveScan"
                        placeholder="{{ __('Scan or type the barcode…') }}"
                        class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                    />
                </div>
                <x-filament::button type="submit" icon="heroicon-m-magnifying-glass">
                    {{ __('Resolve') }}
                </x-filament::button>
            </form>

            @if ($barcodeUnmapped)
                {{-- Código sin mapear: se ofrece el atajo a RegisterProductBarcode sin perder la sesión. --}}
                <div class="mt-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-700 dark:bg-warning-400/10 dark:text-warning-400">
                    <p class="font-medium">{{ __('Barcode not mapped') }}</p>
                    <p class="mt-1">{{ __('This barcode is not linked to any product yet.') }}</p>
                    <div class="mt-2">
                        <x-filament::button size="sm" color="warning" wire:click="mountAction('registerBarcode')">
                            {{ __('Map barcode to product') }}
                        </x-filament::button>
                    </div>
                </div>
            @endif

            @if ($resolvedSku !== null)
                {{-- Escaneo resuelto: producto legible, bin sugerido + razón, cantidad y confirmación. --}}
                <div class="mt-4 rounded-lg border border-gray-200 p-4 dark:border-white/10">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Product') }}</p>
                    <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $resolvedProduct }}</p>

                    @if ($suggestedBinCode !== null)
                        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ __('Suggested bin') }}</p>
                        <p class="text-sm font-medium text-primary-600 dark:text-primary-400">
                            {{ $suggestedBinCode }}@if ($suggestedReason) <span class="text-gray-500 dark:text-gray-400">— {{ $suggestedReason }}</span>@endif
                        </p>
                    @else
                        <p class="mt-3 text-sm text-warning-600 dark:text-warning-400">
                            {{ __('No bin suggestion — use "Scan & put away" above to choose one manually.') }}
                        </p>
                    @endif

                    <form wire:submit.prevent="putAwayScanned" class="mt-4 flex flex-wrap items-end gap-3">
                        <div style="width:10rem">
                            <label for="putaway-qty" class="fi-fo-field-wrp-label text-sm font-medium">{{ __('Quantity') }}</label>
                            <input
                                id="putaway-qty"
                                x-ref="qty"
                                type="number"
                                min="1"
                                wire:model="scanQuantity"
                                wire:keydown.enter.prevent="putAwayScanned"
                                class="fi-input mt-1 block w-full rounded-lg border-gray-300 dark:border-white/10 dark:bg-white/5"
                            />
                        </div>
                        <x-filament::button type="submit" color="success" icon="heroicon-m-arrow-down-on-square" :disabled="$suggestedLocationId === null">
                            {{ __('Put away') }}
                        </x-filament::button>
                    </form>
                </div>
            @endif
        </x-filament::section>

        {{-- ─────────────── Feed vivo de la sesión ─────────────── --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Put away this session') }}</x-slot>
            <x-slot name="description">{{ __('Everything put away since you opened this page, newest first.') }}</x-slot>

            @if (count($feed) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing put away yet. Scan a barcode to start.') }}</p>
            @else
                <ul class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($feed as $line)
                        <li class="flex items-center justify-between gap-4 py-2 text-sm">
                            <span class="text-gray-950 dark:text-white">{{ $line['product'] }}</span>
                            <span class="flex items-center gap-4 text-gray-500 dark:text-gray-400">
                                <span>&times; {{ $line['quantity'] }}</span>
                                <span>{{ $line['bin'] }}</span>
                                <span>{{ $line['at'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
