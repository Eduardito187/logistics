<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppShell from '../Components/distrack/AppShell.vue';

// Landing del cliente: ingresa el código de su enlace de seguimiento y lo lleva a «Seguí tu pedido».
const code = ref('');

// Acepta tanto un código suelto como un enlace completo (…/app/track/XXXX): extrae el token.
const token = computed(() => {
    const v = code.value.trim();
    const m = v.match(/track\/([^/?#\s]+)/i);
    return (m ? m[1] : v).trim();
});

const go = () => {
    if (!token.value) return;
    router.visit(`/app/track/${encodeURIComponent(token.value)}`);
};
</script>

<template>
    <Head><title>Seguí tu pedido</title></Head>

    <AppShell>
        <template #default>
            <h1 class="text-3xl font-extrabold leading-tight">Seguí tu pedido en tiempo real</h1>
            <p class="mt-2 text-neutral-400">
                Ingresá el código de tu enlace de seguimiento (o pegá el enlace completo) y mirá dónde va tu entrega.
            </p>

            <form class="mt-6 flex flex-col gap-3 sm:flex-row" @submit.prevent="go">
                <input
                    v-model="code" type="text" autocomplete="off"
                    class="flex-1 rounded-xl border border-white/10 bg-neutral-900 px-4 py-3 outline-none focus:border-white/30"
                    placeholder="Pegá tu código o enlace de seguimiento"
                    aria-label="Código de seguimiento"
                />
                <button
                    type="submit" :disabled="!token"
                    class="rounded-xl px-5 py-3 font-semibold text-white transition disabled:opacity-50"
                    style="background:#e30613"
                >
                    Seguir pedido
                </button>
            </form>

            <ul class="mt-10 space-y-3 text-sm text-neutral-300">
                <li class="flex items-start gap-3">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full" style="background:#16a34a"></span>
                    Mirá el estado de tu entrega y a cuántas paradas está tu pedido.
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full" style="background:#38bdf8"></span>
                    Seguimiento en vivo cuando el camión está en camino.
                </li>
                <li class="flex items-start gap-3">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full" style="background:#e30613"></span>
                    El detalle de los productos de tu pedido.
                </li>
            </ul>
        </template>
    </AppShell>
</template>
