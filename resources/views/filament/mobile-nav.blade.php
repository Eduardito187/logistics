{{-- BARRA INFERIOR de navegación mobile (solo < md): las pocas tareas núcleo al alcance del pulgar, en vez --}}
{{-- del cajón hamburguesa con decenas de ítems. Cada ítem ya viene filtrado por permiso (MobileNavItems). --}}
{{-- Fija abajo; el <body> recibe padding inferior en mobile (ver theme.css) para que nada quede tapado. --}}
@php($items = \App\Filament\Support\MobileNavItems::visible())
@if (count($items) > 1)
    <nav
        class="distrack-mobilenav fixed inset-x-0 bottom-0 z-30 flex items-stretch justify-around border-t border-gray-200 bg-white/95 backdrop-blur md:hidden dark:border-white/10 dark:bg-gray-950/95"
        aria-label="{{ __('Primary') }}"
        style="padding-bottom: env(safe-area-inset-bottom);"
    >
        @foreach ($items as $item)
            <a
                href="{{ $item['url'] }}"
                wire:navigate
                @class([
                    'flex flex-1 flex-col items-center justify-center gap-0.5 py-2 text-[11px] font-medium transition',
                    'text-primary-600 dark:text-primary-400' => $item['active'],
                    'text-gray-500 dark:text-gray-400' => ! $item['active'],
                ])
                @if ($item['active']) aria-current="page" @endif
            >
                <x-filament::icon :icon="$item['icon']" class="h-6 w-6" />
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
