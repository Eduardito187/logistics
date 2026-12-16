<script setup>
// Hub de SECCIÓN del kit DisTrack (cara cliente/chofer): encabezado llano (eyebrow + título + subtítulo) y
// una grilla responsiva de tarjetas (slot). Es la "home de un área": pocas opciones grandes en vez de una
// lista densa. Equivalente Vue de x-distrack.section-hub del admin, en español y con tema oscuro.
defineProps({
    // Línea chica arriba del título (área/contexto). Opcional.
    eyebrow: { type: String, default: '' },
    // Pregunta o título grande («¿Qué querés hacer?»).
    title: { type: String, required: true },
    // Línea de apoyo opcional.
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <section>
        <div class="mb-5">
            <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-wide text-neutral-400">{{ eyebrow }}</p>
            <h1 class="text-2xl font-extrabold leading-tight sm:text-3xl" :class="eyebrow ? 'mt-1' : ''">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-sm text-neutral-400">{{ subtitle }}</p>
        </div>

        <!-- Grilla de tarjetas (TaskCard). Mobile-first: una columna, dos en pantallas anchas. -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <slot />
        </div>
    </section>
</template>
