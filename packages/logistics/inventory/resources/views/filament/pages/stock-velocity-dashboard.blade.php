{{-- Cockpit Stock velocity (ABC): salida por SKU y clasificación ABC derivadas del ledger de movimientos
     (lectura on-demand por el QueryBus). Solo lectura. Texto visible en inglés (regla 5). --}}
<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">{{ __('Stock velocity (ABC)') }}</x-slot>
            <x-slot name="description">
                {{ __('Outflow by SKU (picked units) and derived ABC class for the selected range.') }}
            </x-slot>

            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('Warehouse') }}: <span class="font-medium">{{ $warehouseLabel }}</span>
                &middot; {{ __('From') }} {{ $from ?? '—' }} {{ __('To') }} {{ $to ?? '—' }}
            </p>

            @if (count($rows) === 0)
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('No stock movements in this range.') }}</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ __('SKU') }}</th>
                                <th class="py-2 pr-4">{{ __('ABC class') }}</th>
                                <th class="py-2 pr-4">{{ __('Outflow') }}</th>
                                <th class="py-2 pr-4">{{ __('Movements') }}</th>
                                <th class="py-2 pr-4">{{ __('Share') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr class="border-t border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-4 font-medium">{{ $row['sku'] }}</td>
                                    <td class="py-2 pr-4">
                                        <x-filament::badge :color="$row['abc_color']">{{ $row['abc_class'] }}</x-filament::badge>
                                    </td>
                                    <td class="py-2 pr-4">{{ number_format($row['outflow_qty']) }}</td>
                                    <td class="py-2 pr-4">{{ number_format($row['movements']) }}</td>
                                    <td class="py-2 pr-4">{{ number_format($row['share_pct'], 2) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
