{{-- «Modo simple»: la entrada por defecto del panel. Saludo grande + tarjetas de TAREA enormes, con ícono y --}}
{{-- texto llano, que llevan directo a la pantalla correcta. Pensada para que la use cualquiera, incluso quien --}}
{{-- nunca tocó una computadora: pocas opciones, objetivos de clic grandes, cero jerga. Las tarjetas vienen ya --}}
{{-- filtradas por permiso desde la Page ($this->cards()). --}}
<x-filament-panels::page>
    {{-- Saludo cálido + la pregunta guía. --}}
    <div class="mb-6">
        <p class="text-sm font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400">
            {{ $this->greeting() }}@if ($this->greetingName() !== ''), {{ $this->greetingName() }}@endif
        </p>
        <h1 class="mt-1 text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">
            {{ __('What do you want to do today?') }}
        </h1>
    </div>

    {{-- Tarjetas de tarea: grilla responsiva de botones grandes. Cada tarjeta es un enlace entero (área de --}}
    {{-- clic amplia). La primera (tono primario) es la acción principal del día, acentuada en rojo de marca. --}}
    @php($cards = $this->cards())
    @if (count($cards) > 0)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($cards as $card)
                @php($isPrimary = ($card['tone'] ?? 'neutral') === 'primary')
                <a
                    href="{{ $card['url'] }}"
                    wire:navigate
                    class="group flex items-center gap-4 rounded-2xl border p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500
                        {{ $isPrimary
                            ? 'border-primary-300 bg-primary-50 dark:border-primary-500/40 dark:bg-primary-500/10'
                            : 'border-gray-200 bg-white hover:border-gray-300 dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/20' }}"
                >
                    <span
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl
                            {{ $isPrimary
                                ? 'bg-primary-600 text-white'
                                : 'bg-gray-100 text-gray-600 group-hover:bg-gray-200 dark:bg-white/10 dark:text-gray-200 dark:group-hover:bg-white/15' }}"
                    >
                        <x-filament::icon :icon="$card['icon']" class="h-7 w-7" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-lg font-semibold text-gray-900 dark:text-white">{{ $card['label'] }}</span>
                        <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $card['description'] }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    @else
        {{-- Sin tarjetas disponibles para este usuario: no lo dejamos en una pantalla vacía. --}}
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Use the menu on the left to get started.') }}</p>
    @endif

    {{-- Salida de emergencia siempre visible: si no encuentra la tarjeta, el menú o el buscador. --}}
    <p class="mt-6 text-xs text-gray-400">
        {{ __('Can\'t find something? Use the menu on the left, or the search box at the top.') }}
    </p>
</x-filament-panels::page>
