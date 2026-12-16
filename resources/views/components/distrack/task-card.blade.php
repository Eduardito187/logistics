{{-- Tarjeta de TAREA del kit DisTrack: el bloque grande, con ícono y texto llano, que lleva directo a una --}}
{{-- pantalla. Es el ladrillo de la mentalidad "¿qué querés hacer?": objetivo de clic amplio, lenguaje claro, --}}
{{-- un acento primario para la acción principal. Se usa en la home, en los hubs de sección y en mobile. --}}
{{-- Universal (Tailwind plano, no depende del wrapper .distrack-cockpit), así funciona en cualquier página. --}}
@props([
    'label',                 // Título llano de la tarea ("Despachar pedidos").
    'description' => null,   // Una línea de qué hace.
    'icon' => null,          // Ícono heroicon (string) para el cuadrado de la izquierda.
    'url' => '#',            // Destino (URL ya resuelta y permitida).
    'tone' => 'neutral',     // 'primary' = acción principal del día (acento rojo de marca); 'neutral' el resto.
    'badge' => null,         // Señal viva opcional ("12 listos"); null = sin badge.
    'badgeTone' => 'neutral', // Tono del badge: 'primary' | 'warning' | 'danger' | 'neutral'.
])
@php($isPrimary = $tone === 'primary')
<a
    href="{{ $url }}"
    wire:navigate
    {{ $attributes->class([
        'group relative flex items-center gap-4 rounded-2xl border p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
        'min-h-[88px]',
        'border-primary-300 bg-primary-50 dark:border-primary-500/40 dark:bg-primary-500/10' => $isPrimary,
        'border-gray-200 bg-white hover:border-gray-300 dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/20' => ! $isPrimary,
    ]) }}
>
    @if ($icon)
        <span @class([
            'flex h-14 w-14 shrink-0 items-center justify-center rounded-xl',
            'bg-primary-600 text-white' => $isPrimary,
            'bg-gray-100 text-gray-600 group-hover:bg-gray-200 dark:bg-white/10 dark:text-gray-200 dark:group-hover:bg-white/15' => ! $isPrimary,
        ])>
            <x-filament::icon :icon="$icon" class="h-7 w-7" />
        </span>
    @endif
    <span class="min-w-0 flex-1">
        <span class="block text-lg font-semibold text-gray-900 dark:text-white">{{ $label }}</span>
        @if ($description)
            <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $description }}</span>
        @endif
    </span>
    @if ($badge !== null && $badge !== '')
        <span @class([
            'ml-2 shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums',
            'bg-primary-600 text-white' => $badgeTone === 'primary',
            'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' => $badgeTone === 'warning',
            'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300' => $badgeTone === 'danger',
            'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300' => $badgeTone === 'neutral',
        ])>{{ $badge }}</span>
    @endif
</a>
