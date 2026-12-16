<script setup>
// AppShell del kit DisTrack (cara cliente/chofer): layout mobile-first con tema oscuro y la barra de marca
// (el camión rojo de DisTrack) ya armada, para no repetir el header en cada página. Es el equivalente Vue
// del "chrome" del admin, pero en español y cara al cliente.
//
// Mantiene el estilo EXACTO de las páginas actuales: bg-neutral-950, text-neutral-100, borde white/10,
// ancho máximo max-w-xl y rojo de marca #E30613.
defineProps({
    // Texto de apoyo opcional a la derecha del logo (p. ej. «Seguimiento de tu pedido»). Si se usa el slot
    // `header-end`, ese tiene prioridad.
    tagline: { type: String, default: '' },
    // Header pegado al hacer scroll (como en «Mi ruta de hoy»). En landings suele ir en false.
    sticky: { type: Boolean, default: false },
    // Envolver el slot principal en un <main> con padding estándar. Si false, el contenido se coloca crudo
    // (útil para pantallas centradas como el login o el 404).
    padded: { type: Boolean, default: true },
});
</script>

<template>
    <div class="min-h-screen bg-neutral-950 text-neutral-100">
        <!-- Barra de marca DisTrack -->
        <header
            class="border-b border-white/10"
            :class="sticky ? 'sticky top-0 z-10 bg-neutral-950/90 backdrop-blur' : ''"
        >
            <div class="mx-auto flex max-w-xl items-center gap-3 px-4 py-4">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg" style="background:#e30613">
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#fff" stroke-width="2.4">
                        <path d="M3 7h11v8H3z" /><path d="M14 10h4l3 3v2h-7z" /><circle cx="7" cy="17" r="1.6" /><circle cx="17" cy="17" r="1.6" />
                    </svg>
                </span>
                <span class="text-lg font-extrabold tracking-tight">DisTrack</span>

                <!-- Lado derecho del header: slot libre (p. ej. datos del chofer + salir) o una línea de apoyo. -->
                <div class="ml-auto flex min-w-0 items-center gap-3">
                    <slot name="header-end">
                        <span v-if="tagline" class="text-xs text-neutral-400">{{ tagline }}</span>
                    </slot>
                </div>
            </div>
        </header>

        <!-- Contenido -->
        <main v-if="padded" class="mx-auto max-w-xl px-4 py-6">
            <slot />
        </main>
        <slot v-else />
    </div>
</template>
