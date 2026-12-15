{{-- Vista genérica de un HUB DE SECCIÓN (la "home de un área"): reusa el kit DisTrack para mostrar un --}}
{{-- encabezado llano + tarjetas de tarea grandes. La página (subclase de SectionHubPage) aporta título y --}}
{{-- tarjetas; acá solo se pintan. Misma mentalidad que la home, para cualquier frente. --}}
<x-filament-panels::page>
    <x-distrack.section-hub
        :eyebrow="$this->hubEyebrow()"
        :title="$this->hubTitle()"
        :subtitle="$this->hubSubtitle()"
        :cards="$this->cards()"
    />
</x-filament-panels::page>
