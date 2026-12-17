{{-- Página Picking worklist (3.2): el plan de picking FEFO del SKU elegido como tabla nativa de Filament, con
     acciones por fila Reserve / Confirm / Release. El producto y el nodo se eligen con la acción de cabecera
     "Choose product". Producto SIEMPRE «Nombre (SKU)». Texto visible en inglés. --}}
<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">
            @if ($this->selectedProductLabel())
                {{ $this->selectedProductLabel() }}
            @else
                {{ __('Picking worklist') }}
            @endif
        </x-slot>
        <x-slot name="description">
            @if ($this->selectedProductLabel())
                {{ __('Pickable locations in FEFO order (earliest expiry first) for :node.', ['node' => $this->selectedNodeLabel()]) }}
            @else
                {{ __('Use "Choose product" above to build a picking plan: locations to pick from, in FEFO order.') }}
            @endif
        </x-slot>
    </x-filament::section>

    {{-- Plan de picking: tabla nativa de Filament con acciones por fila. --}}
    {{ $this->table }}
</x-filament-panels::page>
