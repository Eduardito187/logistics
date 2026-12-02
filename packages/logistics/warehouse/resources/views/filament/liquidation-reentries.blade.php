{{--
    Detalle de los reingresos valorizados consumidos por una liquidación de bodega (OLA 5.2). La consulta se
    resuelve en el resource (WarehouseLiquidationResource::reentriesFor) para no meter lógica de datos en la
    vista. El producto se muestra SIEMPRE como «Nombre (SKU)» (regla de etiquetado).
--}}
@php
    use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource;

    /** @var \Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord|null $record */
    $record = $getRecord();
    $reentries = $record ? WarehouseLiquidationResource::reentriesFor($record) : [];
@endphp

<div>
    @if (empty($reentries))
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('No valued reentries.') }}
        </p>
    @else
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-gray-500 dark:text-gray-400">
                    <th class="py-1 pr-4">{{ __('Product') }}</th>
                    <th class="py-1 pr-4">{{ __('Quantity') }}</th>
                    <th class="py-1 pr-4">{{ __('Condition') }}</th>
                    <th class="py-1 pr-4">{{ __('Factor') }}</th>
                    <th class="py-1">{{ __('Adjusted value') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($reentries as $reentry)
                    <tr class="text-gray-950 dark:text-white">
                        <td class="py-1 pr-4">{{ $reentry['product'] }}</td>
                        <td class="py-1 pr-4">{{ $reentry['quantity'] }}</td>
                        <td class="py-1 pr-4">{{ $reentry['condition'] }}</td>
                        <td class="py-1 pr-4">{{ $reentry['factor'] }}</td>
                        <td class="py-1">{{ $reentry['adjusted'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
