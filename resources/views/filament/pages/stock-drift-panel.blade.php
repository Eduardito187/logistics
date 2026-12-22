{{--
    Panel de drift de stock accionable (B4) — tabla nativa de Filament (orden y paginación reales). La lógica
    vive en la página (StockDriftPanel::table()); el toggle «only actionable» es una acción de cabecera.
    Señal viva: refresca el panel cada 60 s sin recargar (re-evalúa las observaciones #[Computed]).
    Nodo por nombre, NUNCA UUID.
--}}
<x-filament-panels::page>
    <div wire:poll.60s class="hidden" aria-hidden="true"></div>
    {{ $this->table }}
</x-filament-panels::page>
