{{-- Asistente guiado para RECIBIR mercadería. UNA decisión por pantalla, botones grandes y texto llano, --}}
{{-- pensado para quien jamás usó una computadora. El estado del paso vive en la Page ($this->step); los --}}
{{-- datos ya vienen filtrados y legibles (sin UUIDs) desde getViewData(). --}}
<x-filament-panels::page>
    <div class="mx-auto w-full max-w-3xl">

        {{-- Título grande y constante del asistente. --}}
        <div class="mb-8 text-center">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white">{{ __('Receive goods') }}</h1>
            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                {{ __('Receiving means writing down the merchandise that arrives at the warehouse.') }}
            </p>
        </div>

        {{-- ============ PASO 1 — explicar y mostrar cuánto hay ============ --}}
        @if ($step === 1)
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-lg text-gray-700 dark:text-gray-200">
                    {{ __('Here is what is waiting right now:') }}
                </p>

                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-xl bg-gray-50 p-5 text-center dark:bg-white/5">
                        <span class="block text-4xl font-bold text-gray-900 dark:text-white">{{ $counts['toSchedule'] }}</span>
                        <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ __('Need a day and time') }}</span>
                    </div>
                    <div class="rounded-xl bg-gray-50 p-5 text-center dark:bg-white/5">
                        <span class="block text-4xl font-bold text-gray-900 dark:text-white">{{ $counts['toArrive'] }}</span>
                        <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ __('Waiting for the truck') }}</span>
                    </div>
                    <div class="rounded-xl bg-gray-50 p-5 text-center dark:bg-white/5">
                        <span class="block text-4xl font-bold text-gray-900 dark:text-white">{{ $counts['receiving'] }}</span>
                        <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ __('Ready to label') }}</span>
                    </div>
                </div>

                <button
                    type="button"
                    wire:click="nextStep"
                    @disabled(count($pending) === 0)
                    class="mt-7 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ __('Start') }}
                    <x-filament::icon icon="heroicon-o-arrow-right" class="h-5 w-5" />
                </button>

                @if (count($pending) === 0)
                    <p class="mt-4 text-center text-sm text-gray-500 dark:text-gray-400">
                        {{ __('There is nothing to receive right now. You can come back later.') }}
                    </p>
                @endif
            </div>
        @endif

        {{-- ============ PASO 2 — elegir UN envío ============ --}}
        @if ($step === 2)
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Which delivery are you working on?') }}</p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Tap the one you want.') }}</p>

                <div class="mt-5 space-y-3">
                    @foreach ($pending as $row)
                        <button
                            type="button"
                            wire:click="selectAsn(@js($row['id']), @js($row['status']), @js($row['seller']), @js($row['warehouse']))"
                            class="group flex w-full items-center justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-primary-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:hover:border-primary-500/40"
                        >
                            <span class="min-w-0">
                                <span class="block text-lg font-semibold text-gray-900 dark:text-white">{{ $row['seller'] }}</span>
                                <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $row['warehouse'] }}</span>
                                @if ($row['appointment'] !== null)
                                    <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $row['appointment'] }}</span>
                                @endif
                            </span>
                            <span class="flex shrink-0 items-center gap-3">
                                <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-200">{{ $row['stage'] }}</span>
                                <x-filament::icon icon="heroicon-o-chevron-right" class="h-5 w-5 text-gray-400" />
                            </span>
                        </button>
                    @endforeach
                </div>

                <button
                    type="button"
                    wire:click="previousStep"
                    class="mt-6 inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                >
                    <x-filament::icon icon="heroicon-o-arrow-left" class="h-4 w-4" />
                    {{ __('Go back') }}
                </button>
            </div>
        @endif

        {{-- ============ PASO 3 — la acción que corresponde al estado ============ --}}
        @if ($step === 3 && $selectedAction !== null)
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Recordatorio de qué envío se está trabajando (nombre, nunca el UUID). --}}
                <div class="mb-5 rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <span class="block text-base font-semibold text-gray-900 dark:text-white">{{ $selectedSeller }}</span>
                    <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $selectedWarehouse }}</span>
                </div>

                <p class="text-lg font-semibold text-gray-900 dark:text-white">{{ $selectedAction['title'] }}</p>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $selectedAction['lead'] }}</p>

                {{-- Agendar cita: fecha y horas simples. --}}
                @if ($selectedAction['key'] === 'schedule')
                    <div class="mt-5 space-y-4">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('Day') }}</span>
                            <input type="date" wire:model="scheduleDate" class="block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white" />
                        </label>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <label class="block">
                                <span class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('From') }}</span>
                                <input type="time" wire:model="scheduleStart" class="block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white" />
                            </label>
                            <label class="block">
                                <span class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('Until') }}</span>
                                <input type="time" wire:model="scheduleEnd" class="block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-900 dark:text-white" />
                            </label>
                        </div>
                    </div>
                    <button type="button" wire:click="scheduleAsn" class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                        {{ $selectedAction['button'] }}
                    </button>
                @endif

                {{-- Registrar llegada del camión. --}}
                @if ($selectedAction['key'] === 'arrival')
                    <button type="button" wire:click="recordArrival" class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        <x-filament::icon icon="heroicon-o-truck" class="h-5 w-5" />
                        {{ $selectedAction['button'] }}
                    </button>
                @endif

                {{-- Etiquetar unidades recibidas. --}}
                @if ($selectedAction['key'] === 'label')
                    <button type="button" wire:click="labelUnits" class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        <x-filament::icon icon="heroicon-o-qr-code" class="h-5 w-5" />
                        {{ $selectedAction['button'] }}
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="previousStep"
                    class="mt-6 inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                >
                    <x-filament::icon icon="heroicon-o-arrow-left" class="h-4 w-4" />
                    {{ __('Choose another delivery') }}
                </button>
            </div>
        @endif

        {{-- Paso 3 sin acción válida (estado inesperado): no dejamos a la persona atascada. --}}
        @if ($step === 3 && $selectedAction === null)
            <div class="rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-lg text-gray-700 dark:text-gray-200">{{ __('This delivery has nothing to do right now.') }}</p>
                <button type="button" wire:click="restart" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-primary-600 px-6 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-primary-500">
                    {{ __('Start over') }}
                </button>
            </div>
        @endif

        {{-- ============ PASO 4 — listo ============ --}}
        @if ($step === 4)
            <div class="rounded-2xl border border-green-200 bg-green-50 p-8 text-center shadow-sm dark:border-green-500/30 dark:bg-green-500/10">
                <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-green-600 text-white">
                    <x-filament::icon icon="heroicon-o-check" class="h-9 w-9" />
                </span>
                <p class="mt-5 text-xl font-bold text-gray-900 dark:text-white">{{ __('All done!') }}</p>
                <p class="mt-1 text-base text-gray-600 dark:text-gray-300">{{ __('Your change was saved.') }}</p>
                <button type="button" wire:click="restart" class="mt-7 inline-flex items-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                    <x-filament::icon icon="heroicon-o-arrow-path" class="h-5 w-5" />
                    {{ __('Receive another one') }}
                </button>
            </div>
        @endif

    </div>
</x-filament-panels::page>
