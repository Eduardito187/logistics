<script setup>
// Estado vacío del kit DisTrack (cara cliente/chofer): NUNCA una pantalla muerta. Ícono + frase llana +
// (opcional) una pista del próximo paso o una acción vía slot. Equivalente Vue de x-distrack.empty-state del
// admin, en español y con tema oscuro. Trae un ícono por defecto (bandeja) si no se pasa uno.
defineProps({
    // Frase principal («No tenés una ruta asignada para hoy»).
    title: { type: String, required: true },
    // Línea de apoyo opcional.
    hint: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-white/10 bg-neutral-900/40 px-6 py-12 text-center">
        <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-white/5 text-neutral-500">
            <!-- Ícono: slot libre, con una bandeja por defecto para no dejarlo vacío. -->
            <slot name="icon">
                <svg aria-hidden="true" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M3 13h4l1.5 3h7L17 13h4" /><path d="M4 13 6 5h12l2 8v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1z" />
                </svg>
            </slot>
        </span>
        <p class="text-sm font-semibold text-neutral-200">{{ title }}</p>
        <p v-if="hint" class="mt-1 max-w-sm text-sm text-neutral-400">{{ hint }}</p>
        <div v-if="$slots.default" class="mt-4">
            <slot />
        </div>
    </div>
</template>
