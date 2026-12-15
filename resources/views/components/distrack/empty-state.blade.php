{{-- Estado vacío del kit DisTrack: NUNCA una pantalla muerta. Ícono + frase llana + (opcional) una acción --}}
{{-- clara para el próximo paso. Universal (Tailwind plano), para listas y secciones de cualquier página. --}}
@props([
    'icon' => 'heroicon-o-inbox',  // Ícono heroicon grande.
    'title' => null,               // Frase principal ("Todavía no hay nada acá").
    'hint' => null,                // Línea de apoyo opcional.
])
<div {{ $attributes->class(['flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-200 px-6 py-12 text-center dark:border-white/10']) }}>
    <span class="mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-gray-100 text-gray-400 dark:bg-white/5 dark:text-gray-500">
        <x-filament::icon :icon="$icon" class="h-6 w-6" />
    </span>
    @if ($title)
        <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $title }}</p>
    @endif
    @if ($hint)
        <p class="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">{{ $hint }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
