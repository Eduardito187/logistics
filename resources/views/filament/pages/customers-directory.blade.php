{{--
    Directorio de clientes — ahora una TABLA nativa de Filament (búsqueda, orden y paginación reales), no un
    listado armado a mano. Toda la lógica vive en la página (CustomersDirectory::table()); aquí solo se
    renderiza la tabla con la cromática estándar del panel.
--}}
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
