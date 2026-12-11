{{-- Asistente guiado «Modo simple» para PLANIFICAR LA RUTA DEL DÍA. Una decisión por pantalla, botones --}}
{{-- enormes y lenguaje llano, pensado para quien nunca usó una computadora. El paso vive en $this->step; --}}
{{-- cada botón avanza o despacha un comando desde la Page. Los datos vienen ya legibles (sin UUIDs). --}}
<x-filament-panels::page>
    @php($summary = $this->summary())

    <div class="mx-auto w-full max-w-2xl">
        {{-- Progreso llano: «Step N of 3» (la pantalla final de «listo» no cuenta como decisión). --}}
        @if ($step <= 3)
            <p class="mb-2 text-sm font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400">
                {{ __('Step :current of 3', ['current' => $step]) }}
            </p>
        @endif

        {{-- ----------------------------------------------------------------------------------------- --}}
        {{-- Paso 1 — ¿para qué día planificás? --}}
        {{-- ----------------------------------------------------------------------------------------- --}}
        @if ($step === 1)
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">
                {{ __('Which day are you planning?') }}
            </h1>
            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                {{ __('Planning means building the delivery route for one day. Pick the day, then we do the rest.') }}
            </p>

            @if ($this->cityLabel() !== null)
                <p class="mt-4 inline-flex items-center gap-2 rounded-full bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 dark:bg-white/10 dark:text-gray-200">
                    <x-filament::icon icon="heroicon-o-map-pin" class="h-5 w-5" />
                    {{ __('You are planning for :city.', ['city' => $this->cityLabel()]) }}
                </p>
            @endif

            <div class="mt-6">
                <label for="plan-guide-day" class="block text-lg font-semibold text-gray-900 dark:text-white">
                    {{ __('Day to plan') }}
                </label>
                <input
                    id="plan-guide-day"
                    type="date"
                    wire:model="day"
                    class="mt-2 w-full rounded-xl border-gray-300 p-4 text-lg shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white"
                />
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('By default it is today.') }}</p>
            </div>

            <button
                type="button"
                wire:click="nextStep"
                class="mt-8 flex w-full items-center justify-center gap-3 rounded-2xl bg-primary-600 px-6 py-5 text-xl font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            >
                {{ __('Continue') }}
                <x-filament::icon icon="heroicon-o-arrow-right" class="h-6 w-6" />
            </button>

        {{-- ----------------------------------------------------------------------------------------- --}}
        {{-- Paso 2 — armar la ruta con un botón. --}}
        {{-- ----------------------------------------------------------------------------------------- --}}
        @elseif ($step === 2)
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">
                {{ __('Build the route for :day', ['day' => $this->dayLabel()]) }}
            </h1>
            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                {{ __('We will pick the trucks and put the stops in the best order for you. Press the button to start.') }}
            </p>

            <button
                type="button"
                wire:click="generatePlan"
                wire:loading.attr="disabled"
                class="mt-8 flex w-full items-center justify-center gap-3 rounded-2xl bg-primary-600 px-6 py-6 text-xl font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-60"
            >
                <x-filament::icon icon="heroicon-o-sparkles" class="h-7 w-7" />
                <span wire:loading.remove wire:target="generatePlan">{{ __('Build the route') }}</span>
                <span wire:loading wire:target="generatePlan">{{ __('Working…') }}</span>
            </button>

            <button
                type="button"
                wire:click="previousStep"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl border border-gray-200 px-6 py-4 text-lg font-medium text-gray-600 transition hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5"
            >
                <x-filament::icon icon="heroicon-o-arrow-left" class="h-5 w-5" />
                {{ __('Go back') }}
            </button>

        {{-- ----------------------------------------------------------------------------------------- --}}
        {{-- Paso 3 — revisar y publicar. --}}
        {{-- ----------------------------------------------------------------------------------------- --}}
        @elseif ($step === 3)
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">
                {{ __('Review and publish') }}
            </h1>

            @if ($summary['trucks'] > 0)
                <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                    {{ __('This is the route for :day. If it looks right, publish it so the drivers can see it.', ['day' => $this->dayLabel()]) }}
                </p>

                {{-- Resumen legible: camiones y paradas en números grandes. Nunca UUIDs. --}}
                <div class="mt-6 grid grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-gray-200 bg-white p-6 text-center dark:border-white/10 dark:bg-gray-900">
                        <p class="text-4xl font-bold text-gray-900 dark:text-white">{{ $summary['trucks'] }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Trucks') }}</p>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-white p-6 text-center dark:border-white/10 dark:bg-gray-900">
                        <p class="text-4xl font-bold text-gray-900 dark:text-white">{{ $summary['stops'] }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Delivery stops') }}</p>
                    </div>
                </div>

                <button
                    type="button"
                    wire:click="publishPlan"
                    wire:loading.attr="disabled"
                    class="mt-8 flex w-full items-center justify-center gap-3 rounded-2xl bg-primary-600 px-6 py-6 text-xl font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-60"
                >
                    <x-filament::icon icon="heroicon-o-paper-airplane" class="h-7 w-7" />
                    <span wire:loading.remove wire:target="publishPlan">{{ __('Publish the route') }}</span>
                    <span wire:loading wire:target="publishPlan">{{ __('Working…') }}</span>
                </button>
            @else
                {{-- Empty-state amable: no hay ruta todavía (corrida encolada o nada que planificar). --}}
                <div class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-gray-50 p-8 text-center dark:border-white/15 dark:bg-white/5">
                    <x-filament::icon icon="heroicon-o-clock" class="mx-auto h-12 w-12 text-gray-400" />
                    <p class="mt-3 text-lg font-semibold text-gray-900 dark:text-white">{{ __('The route is not ready yet') }}</p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('We are still preparing it, or there was nothing to plan for this day. Wait a moment and check again.') }}
                    </p>
                </div>
            @endif

            <button
                type="button"
                wire:click="previousStep"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl border border-gray-200 px-6 py-4 text-lg font-medium text-gray-600 transition hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5"
            >
                <x-filament::icon icon="heroicon-o-arrow-left" class="h-5 w-5" />
                {{ __('Go back') }}
            </button>

        {{-- ----------------------------------------------------------------------------------------- --}}
        {{-- Paso 4 — listo. --}}
        {{-- ----------------------------------------------------------------------------------------- --}}
        @else
            <div class="rounded-2xl border border-primary-200 bg-primary-50 p-8 text-center dark:border-primary-500/40 dark:bg-primary-500/10">
                <x-filament::icon icon="heroicon-o-check-circle" class="mx-auto h-16 w-16 text-primary-600 dark:text-primary-400" />
                <h1 class="mt-4 text-2xl font-bold text-gray-900 dark:text-white">{{ __('All set!') }}</h1>
                <p class="mt-2 text-base text-gray-600 dark:text-gray-300">
                    {{ __('The route for :day is published. The drivers can see their deliveries now.', ['day' => $this->dayLabel()]) }}
                </p>
            </div>

            <button
                type="button"
                wire:click="restart"
                class="mt-8 flex w-full items-center justify-center gap-3 rounded-2xl bg-primary-600 px-6 py-5 text-xl font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            >
                <x-filament::icon icon="heroicon-o-arrow-path" class="h-6 w-6" />
                {{ __('Plan another day') }}
            </button>
        @endif
    </div>
</x-filament-panels::page>
