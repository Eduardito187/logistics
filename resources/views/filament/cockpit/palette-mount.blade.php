{{-- Monta el command palette una vez (render hook BODY_END). Solo para roles de oficina.
     100% Alpine + fetch (ver command-palette.blade.php); ya no usa Livewire.
     Las ACCIONES de salto rápido se resuelven server-side (con gating por permiso) y se pasan al palette. --}}
@include('filament.cockpit.command-palette', [
    'paletteActions' => \App\Filament\Support\PaletteActions::visible(),
])
