{{--
    Pronósticos de demanda (C2-evo) — tabla nativa de Filament (búsqueda por SKU, orden y paginación reales).
    La lógica vive en la página (DemandForecasts::table()); el filtro de método/nodo es una acción de cabecera.
    Producto «Nombre · SKU» y nodo por nombre, NUNCA UUID.
--}}
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
