{{-- «Modo simple»: la entrada por defecto del panel. Saludo grande + tarjetas de TAREA enormes, con ícono y --}}
{{-- texto llano, que llevan directo a la pantalla correcta. Pensada para que la use cualquiera, incluso quien --}}
{{-- nunca tocó una computadora: pocas opciones, objetivos de clic grandes, cero jerga. Reusa el kit DisTrack --}}
{{-- (section-hub + task-card) para que la MISMA mentalidad valga en la home y en cada hub de sección. --}}
<x-filament-panels::page>
    {{-- Accesos rápidos del usuario (recientes + fijados), client-side; degrada a nada si no hay historial. --}}
    <x-distrack.recents />

    <x-distrack.section-hub
        :eyebrow="$this->greeting() . ($this->greetingName() !== '' ? ', ' . $this->greetingName() : '')"
        :title="__('What do you want to do today?')"
        :cards="$this->cards()"
    />

    {{-- Salida de emergencia siempre visible: si no encuentra la tarjeta, el menú o el buscador. --}}
    <p class="mt-6 text-xs text-gray-400">
        {{ __('Can\'t find something? Use the menu on the left, or the search box at the top.') }}
    </p>
</x-filament-panels::page>
