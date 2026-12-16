<script setup>
// Tarjeta de TAREA del kit DisTrack (cara cliente/chofer): el bloque grande, con ícono y texto llano, que
// lleva directo a una acción. Es el ladrillo de la mentalidad "¿qué querés hacer?": objetivo de clic amplio,
// lenguaje claro y un acento rojo de marca para la acción principal.
//
// Equivalente Vue de x-distrack.task-card del admin, pero en español y con el tema oscuro de la app.
// Se renderiza como <Link> de Inertia cuando el destino es interno, o como <a> para enlaces externos.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    // Título llano de la tarea («Seguí tu pedido»).
    label: { type: String, required: true },
    // Una línea de qué hace (opcional).
    description: { type: String, default: '' },
    // Destino. Si es externo (http…, mailto…, tel…) usa <a>; si es interno usa <Link> de Inertia.
    // Si no se pasa, la tarjeta no navega (sirve con @click o como botón envuelto).
    href: { type: String, default: '' },
    // 'primary' = acción principal (acento rojo de marca); 'neutral' el resto.
    tone: { type: String, default: 'neutral' },
    // Señal viva opcional («3 en camino»); vacío = sin badge.
    badge: { type: [String, Number], default: '' },
    // Abrir en pestaña nueva (solo aplica a enlaces externos).
    external: { type: Boolean, default: false },
});

const isPrimary = computed(() => props.tone === 'primary');

// Un destino es externo si no empieza con "/" (http, mailto, tel, etc.).
const isExternal = computed(() => props.href !== '' && !props.href.startsWith('/'));

// Componente de la raíz: <Link> interno, <a> externo, o <div> si no hay destino.
const rootTag = computed(() => {
    if (props.href === '') return 'div';
    return isExternal.value ? 'a' : Link;
});

const hasBadge = computed(() => props.badge !== '' && props.badge !== null && props.badge !== undefined);
</script>

<template>
    <component
        :is="rootTag"
        :href="href || undefined"
        :target="isExternal && external ? '_blank' : undefined"
        :rel="isExternal && external ? 'noopener' : undefined"
        class="group relative flex min-h-[88px] items-center gap-4 rounded-2xl border p-5 shadow-sm transition hover:-translate-y-0.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-neutral-950"
        :class="isPrimary
            ? 'hover:brightness-110'
            : 'border-white/10 bg-neutral-900/60 hover:border-white/20'"
        :style="isPrimary
            ? 'border-color:rgba(227,6,19,.5);background:rgba(227,6,19,.1);--tw-ring-color:#e30613'
            : '--tw-ring-color:#e30613'"
    >
        <!-- Ícono (slot libre): el cuadrado de la izquierda. En primary va sobre rojo de marca. -->
        <span
            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl"
            :class="isPrimary ? 'text-white' : 'bg-white/10 text-neutral-200 group-hover:bg-white/15'"
            :style="isPrimary ? 'background:#e30613' : ''"
        >
            <slot name="icon" />
        </span>

        <span class="min-w-0 flex-1">
            <span class="block text-lg font-semibold text-white">{{ label }}</span>
            <span v-if="description" class="mt-0.5 block text-sm text-neutral-400">{{ description }}</span>
        </span>

        <span
            v-if="hasBadge"
            class="ml-2 shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums"
            :class="isPrimary ? 'text-white' : 'bg-white/10 text-neutral-200'"
            :style="isPrimary ? 'background:#e30613' : ''"
        >{{ badge }}</span>
    </component>
</template>
