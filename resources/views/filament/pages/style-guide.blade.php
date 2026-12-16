{{-- Guia de estilo viva del admin DisTrack (Ola 8). Referencia para el equipo: muestra las piezas --}}
{{-- canonicas del kit distrack/* y la paleta de tokens semanticos unicos --ds-*. Texto visible en ingles --}}
{{-- (se traduce aparte via es.json). Las URLs de las tarjetas son placeholders (#): es solo demostracion. --}}
<x-filament-panels::page>
    <div class="space-y-10">

        {{-- Introduccion --}}
        <section>
            <p class="max-w-2xl text-sm text-gray-500 dark:text-gray-400">
                {{ __('One design system for the whole admin. Build new screens from these canonical pieces and tokens so everything looks and behaves like a single DisTrack product. Do not reinvent cards or colors.') }}
            </p>
        </section>

        {{-- Task cards: tonos --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">{{ __('Task cards') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('The building block of the "what do you want to do?" mindset: a big, clear target that leads to one screen. Use the primary tone for the main action; neutral for the rest.') }}
                </p>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <x-distrack.task-card
                    :label="__('Dispatch orders')"
                    :description="__('Primary tone — the main action of the day.')"
                    icon="heroicon-o-truck"
                    url="#"
                    tone="primary"
                    :badge="'12'"
                    badge-tone="primary"
                />
                <x-distrack.task-card
                    :label="__('Receive shipments')"
                    :description="__('Neutral tone — a regular task.')"
                    icon="heroicon-o-inbox-arrow-down"
                    url="#"
                    tone="neutral"
                    :badge="'3'"
                    badge-tone="neutral"
                />
                <x-distrack.task-card
                    :label="__('Needs attention')"
                    :description="__('Neutral card with a danger badge.')"
                    icon="heroicon-o-exclamation-triangle"
                    url="#"
                    tone="neutral"
                    :badge="'2'"
                    badge-tone="danger"
                />
            </div>
        </section>

        {{-- Badges: los 4 tonos --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">{{ __('Badges') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Live signal on a card: four tones for how urgent the pending work is.') }}
                </p>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-distrack.task-card :label="__('Primary')" icon="heroicon-o-bolt" url="#" :badge="'12 ready'" badge-tone="primary" />
                <x-distrack.task-card :label="__('Warning')" icon="heroicon-o-clock" url="#" :badge="'5 at risk'" badge-tone="warning" />
                <x-distrack.task-card :label="__('Danger')" icon="heroicon-o-exclamation-triangle" url="#" :badge="'2 late'" badge-tone="danger" />
                <x-distrack.task-card :label="__('Neutral')" icon="heroicon-o-queue-list" url="#" :badge="'8'" badge-tone="neutral" />
            </div>
        </section>

        {{-- Section hub --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">{{ __('Section hub') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('The "home of an area": a plain header plus a responsive grid of task cards. Every area uses this instead of a dense list.') }}
                </p>
            </div>
            <div class="rounded-2xl border border-gray-200 p-5 dark:border-white/10">
                <x-distrack.section-hub
                    :eyebrow="__('Example area')"
                    :title="__('What do you want to do here?')"
                    :subtitle="__('A few big options instead of a dense table.')"
                    :cards="[
                        ['label' => __('Plan routes'), 'description' => __('Build the day\'s plan.'), 'icon' => 'heroicon-o-map', 'tone' => 'primary'],
                        ['label' => __('Track fleet'), 'description' => __('See vehicles live.'), 'icon' => 'heroicon-o-signal'],
                        ['label' => __('Checklists'), 'description' => __('Fitness before dispatch.'), 'icon' => 'heroicon-o-clipboard-document-check'],
                    ]"
                />
            </div>
        </section>

        {{-- Empty state --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">{{ __('Empty state') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Never a dead screen: an icon, a plain sentence and (optionally) the next step.') }}
                </p>
            </div>
            <x-distrack.empty-state
                icon="heroicon-o-inbox"
                :title="__('Nothing here yet')"
                :hint="__('When there is work to do, it will show up here.')"
            />
        </section>

        {{-- Paleta de tokens --ds-* --}}
        <section class="space-y-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">{{ __('Design tokens') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('The single source of color, shape and shadow. Both the distrack kit and the cockpit (ck-*) consume these --ds-* tokens, so there is one system. Values shown here follow the current theme (light or Night).') }}
                </p>
            </div>

            {{-- Colores semanticos --}}
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-5">
                @foreach ([
                    ['token' => '--ds-accent', 'name' => __('Accent'), 'use' => __('Brand / main action')],
                    ['token' => '--ds-success', 'name' => __('Success'), 'use' => __('On plan / OK')],
                    ['token' => '--ds-warning', 'name' => __('Warning'), 'use' => __('At risk / pending')],
                    ['token' => '--ds-danger', 'name' => __('Danger'), 'use' => __('Delay / error')],
                    ['token' => '--ds-agent', 'name' => __('Agent'), 'use' => __('Intelligence')],
                ] as $swatch)
                    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                        <div class="h-16 w-full" style="background: var({{ $swatch['token'] }});"></div>
                        <div class="p-3">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $swatch['name'] }}</p>
                            <p class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ $swatch['token'] }}</p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $swatch['use'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Superficies, tinta y linea --}}
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-5">
                @foreach ([
                    ['token' => '--ds-surface', 'name' => __('Surface'), 'use' => __('Page canvas')],
                    ['token' => '--ds-surface-2', 'name' => __('Surface 2'), 'use' => __('Card / raised')],
                    ['token' => '--ds-ink', 'name' => __('Ink'), 'use' => __('Primary text')],
                    ['token' => '--ds-ink-muted', 'name' => __('Ink muted'), 'use' => __('Secondary text')],
                    ['token' => '--ds-line', 'name' => __('Line'), 'use' => __('Borders / dividers')],
                ] as $swatch)
                    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                        <div class="h-16 w-full border-b border-gray-200 dark:border-white/10" style="background: var({{ $swatch['token'] }});"></div>
                        <div class="p-3">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $swatch['name'] }}</p>
                            <p class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ $swatch['token'] }}</p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $swatch['use'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Forma y sombra --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-gray-200 p-5 dark:border-white/10">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Radius') }}</p>
                    <p class="font-mono text-xs text-gray-500 dark:text-gray-400">--ds-radius</p>
                    <div class="mt-3 h-20 w-full bg-gray-100 dark:bg-white/5" style="border-radius: var(--ds-radius);"></div>
                </div>
                <div class="rounded-xl border border-gray-200 p-5 dark:border-white/10">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Shadow') }}</p>
                    <p class="font-mono text-xs text-gray-500 dark:text-gray-400">--ds-shadow</p>
                    <div class="mt-3 h-20 w-full rounded-xl bg-white dark:bg-gray-900" style="box-shadow: var(--ds-shadow);"></div>
                </div>
            </div>
        </section>

    </div>
</x-filament-panels::page>
