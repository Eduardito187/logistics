{{-- Acceso a la MISMA búsqueda (⌘K) desde el teléfono: el disparador del header es cómodo en desktop, pero en
     mobile no hay teclado con ⌘K a mano. Este botón flotante (solo < md) abre el palette con el evento Alpine
     `dtk-cmd-open` — reusa el palette que ya existe, no es otro motor de búsqueda. Se monta por render hook con
     el MISMO gating de oficina que el palette (hasOfficeScope), así nunca aparece para un rol que no lo tiene.
     Queda por encima de la barra inferior mobile (offset + safe-area) para no taparla. --}}
<div x-data x-cloak class="md:hidden">
    <button
        type="button"
        @click="$dispatch('dtk-cmd-open')"
        aria-label="{{ __('Search') }}"
        class="fixed right-4 z-40 flex h-12 w-12 items-center justify-center rounded-full bg-primary-600 text-white shadow-lg ring-1 ring-black/10 transition active:scale-95 dark:ring-white/10"
        style="bottom: calc(4.75rem + env(safe-area-inset-bottom));"
    >
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="11" cy="11" r="7"/>
            <path d="m21 21-4.3-4.3"/>
        </svg>
    </button>
</div>
