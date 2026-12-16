{{-- Hub de SECCIÓN del kit DisTrack: la "home de un área". Encabezado llano (eyebrow + pregunta/título + --}}
{{-- subtítulo) y una grilla responsiva de task-cards. Es la home generalizada: cada área de tarea (La red, --}}
{{-- Pedidos, Flota…) usa este layout para no volcar una lista densa, sino ofrecer pocas opciones grandes. --}}
{{-- Recibe las tarjetas ya resueltas (label/description/icon/url/tone/badge) o un slot libre de task-cards. --}}
@props([
    'eyebrow' => null,       // Línea chica arriba del título (área/contexto).
    'title',                 // Pregunta o título grande ("¿Qué querés hacer en la red?").
    'subtitle' => null,      // Línea de apoyo opcional.
    'cards' => [],           // list<array{label,description?,icon?,url,tone?,badge?,badgeTone?}>; o usar el slot.
    'emptyHint' => null,     // Texto si no hay tarjetas visibles para el usuario.
])
<div class="mb-6">
    @if ($eyebrow)
        <p class="text-sm font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400">{{ $eyebrow }}</p>
    @endif
    <h1 @class(['text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl', 'mt-1' => $eyebrow])>{{ $title }}</h1>
    @if ($subtitle)
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $subtitle }}</p>
    @endif
</div>

@if (! empty($cards) || isset($slot) && trim($slot) !== '')
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as $card)
            <x-distrack.task-card
                :label="$card['label']"
                :description="$card['description'] ?? null"
                :icon="$card['icon'] ?? null"
                :url="$card['url'] ?? '#'"
                :tone="$card['tone'] ?? 'neutral'"
                :badge="$card['badge'] ?? null"
                :badge-tone="$card['badgeTone'] ?? 'neutral'"
            />
        @endforeach
        {{ $slot }}
    </div>
@else
    <x-distrack.empty-state :hint="$emptyHint ?? __('Use the menu on the left to get started.')" />
@endif
