{{-- Cockpit de importaciones: KPIs + landed cost estimado, y el detalle de entradas en depósito como TABLA
     nativa de Filament (urgencia como badge, orden/búsqueda reales). Antes eran 4 tablas HTML por bucket.
     Solo lectura; texto visible en inglés (regla 5); CERO UUID a la vista. --}}
<x-filament-panels::page>
    {{-- Señal viva: refresca KPIs y la tabla de entradas cada 60 s sin recargar la página. --}}
    <div wire:poll.60s class="hidden" aria-hidden="true"></div>
    <div class="space-y-6">
        {{-- KPIs de cabecera --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-filament::section>
                <x-slot name="heading">{{ __('In bond') }}</x-slot>
                <p class="text-3xl font-bold">{{ $kpis['in_bond'] }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Entries pending nationalization') }}</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">
                    <span class="flex items-center gap-2">
                        {{ __('Overdue') }}
                        <x-filament::badge color="danger">{{ $kpis['overdue'] }}</x-filament::badge>
                    </span>
                </x-slot>
                <p class="text-3xl font-bold text-danger-600 dark:text-danger-400">{{ $kpis['overdue'] }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Regime deadline already passed') }}</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">
                    <span class="flex items-center gap-2">
                        {{ __('Due within 7 days') }}
                        <x-filament::badge color="warning">{{ $kpis['due_soon'] }}</x-filament::badge>
                    </span>
                </x-slot>
                <p class="text-3xl font-bold text-warning-600 dark:text-warning-400">{{ $kpis['due_soon'] }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Nationalize before the deadline') }}</p>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">{{ __('Nationalized') }}</x-slot>
                <p class="text-3xl font-bold text-success-600 dark:text-success-400">{{ $kpis['nationalized'] }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Released as owned stock') }}</p>
            </x-filament::section>
        </div>

        {{-- Landed cost estimado en depósito, por moneda --}}
        <x-filament::section>
            <x-slot name="heading">{{ __('Estimated landed cost in bond') }}</x-slot>
            <x-slot name="description">{{ __('FOB plus freight, insurance, clearance and storage. Estimate, not the official nationalization costing.') }}</x-slot>
            @if (count($kpis['estimated_by_currency']) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing in bond right now.') }}</p>
            @else
                <div class="flex flex-wrap gap-6">
                    @foreach ($kpis['estimated_by_currency'] as $currency => $amount)
                        <div>
                            <p class="text-xs uppercase text-gray-500 dark:text-gray-400">{{ $currency }}</p>
                            <p class="text-2xl font-semibold">{{ $amount }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        {{-- Detalle de entradas en depósito: tabla nativa de Filament (urgencia como columna) --}}
        {{ $this->table }}

        <p class="text-xs text-gray-400">{{ __('Updated at') }} {{ $generatedAt }}</p>
    </div>
</x-filament-panels::page>
