{{-- Página Put-away (scan): ubicar stock recibido escaneando el código de fábrica (F10.1). El formulario de
     escaneo vive en la acción de cabecera "Scan & put away". Texto visible en inglés (regla 5). --}}
<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('Put-away (scan)') }}</x-slot>
        <x-slot name="description">
            {{ __('Scan the factory barcode of received stock and put it away into a destination location.') }}
        </x-slot>

        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('Use "Scan & put away" above: scan the product barcode, choose the node and destination location, and enter the quantity received. New stock is located if the product is not there yet, otherwise its quantity is increased.') }}
        </p>
    </x-filament::section>
</x-filament-panels::page>
