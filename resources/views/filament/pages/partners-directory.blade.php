{{--
    Directorio de socios comerciales — ahora una TABLA nativa de Filament (búsqueda, orden y paginación
    reales), no un listado armado a mano. La lógica vive en la página (PartnersDirectory::table()); aquí solo
    se renderiza la tabla con la cromática estándar del panel.
--}}
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
