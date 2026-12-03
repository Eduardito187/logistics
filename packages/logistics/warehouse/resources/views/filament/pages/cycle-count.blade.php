{{-- Página Cycle count: registrar un conteo cíclico (lectura física) y ver los conteos recientes (F10.2). El
     formulario vive en la acción de cabecera "Record count". Producto SIEMPRE «Nombre (SKU)» (regla de
     etiquetado). Texto visible en inglés (regla 5). --}}
<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('Recent cycle counts') }}</x-slot>
        <x-slot name="description">
            {{ __('Physical counts recorded against system quantity. A non-zero delta reconciles the inventory.') }}
        </x-slot>

        @if (count($rows) === 0)
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No cycle counts recorded yet.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-4">{{ __('Product') }}</th>
                            <th class="py-2 pr-4">{{ __('Location') }}</th>
                            <th class="py-2 pr-4">{{ __('System') }}</th>
                            <th class="py-2 pr-4">{{ __('Counted') }}</th>
                            <th class="py-2 pr-4">{{ __('Delta') }}</th>
                            <th class="py-2">{{ __('Counted at') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($rows as $row)
                            <tr class="text-gray-950 dark:text-white">
                                <td class="py-2 pr-4">{{ $row['product'] }}</td>
                                <td class="py-2 pr-4">{{ $row['location'] }}</td>
                                <td class="py-2 pr-4">{{ $row['system'] }}</td>
                                <td class="py-2 pr-4">{{ $row['counted'] }}</td>
                                <td class="py-2 pr-4">
                                    @if ($row['delta'] > 0)
                                        <span class="text-success-600 dark:text-success-400">+{{ $row['delta'] }}</span>
                                    @elseif ($row['delta'] < 0)
                                        <span class="text-danger-600 dark:text-danger-400">{{ $row['delta'] }}</span>
                                    @else
                                        <span class="text-gray-500 dark:text-gray-400">0</span>
                                    @endif
                                </td>
                                <td class="py-2">{{ $row['counted_at'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
