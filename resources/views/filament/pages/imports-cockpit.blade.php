{{-- Cockpit de importaciones: KPIs + buckets de semáforo de las entradas en depósito transitorio por
     urgencia del plazo. Solo lectura, operaciones-primero (mismo patrón que InboundBoard). Texto visible en
     inglés (regla 5); CERO UUID a la vista. --}}
<x-filament-panels::page>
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

        {{-- Buckets de semáforo por urgencia del plazo --}}
        @foreach ($buckets as $bucket)
            <x-filament::section>
                <x-slot name="heading">
                    <span class="flex items-center gap-2">
                        {{ $bucket['label'] }}
                        <x-filament::badge :color="$bucket['color']">{{ $bucket['count'] }}</x-filament::badge>
                    </span>
                </x-slot>

                @if (count($bucket['rows']) === 0)
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing here right now.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 dark:text-gray-400">
                                    <th class="py-2 pr-4">{{ __('Reference') }}</th>
                                    <th class="py-2 pr-4">{{ __('Bonded warehouse') }}</th>
                                    <th class="py-2 pr-4">{{ __('Supplier') }}</th>
                                    <th class="py-2 pr-4">{{ __('Deadline') }}</th>
                                    <th class="py-2 pr-4">{{ __('Days to deadline') }}</th>
                                    <th class="py-2 pr-4">{{ __('Lines') }}</th>
                                    <th class="py-2 pr-4">{{ __('Estimated landed cost') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bucket['rows'] as $row)
                                    <tr class="border-t border-gray-100 dark:border-gray-800">
                                        <td class="py-2 pr-4 font-medium">{{ $row['reference'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['bonded_node'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['supplier'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['deadline'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['days_to_deadline'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['lines'] }}</td>
                                        <td class="py-2 pr-4">{{ $row['estimated'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @endforeach

        <p class="text-xs text-gray-400">{{ __('Updated at') }} {{ $generatedAt }}</p>
    </div>
</x-filament-panels::page>
