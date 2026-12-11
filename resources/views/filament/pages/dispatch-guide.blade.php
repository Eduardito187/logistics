{{-- Asistente guiado de DESPACHO (Modo simple, Fase 3): una decisión por pantalla, botones grandes y --}}
{{-- lenguaje llano, para quien jamás usó una computadora. Tres pasos: elegir día → ver la lista → --}}
{{-- confirmar y despachar. Los datos vienen ya filtrados y legibles desde la Page. --}}
<x-filament-panels::page>
    {{-- Encabezado del asistente: saludo cálido + en qué paso vamos (1 de 3). --}}
    <div class="mb-6">
        <p class="text-sm font-medium uppercase tracking-wide text-primary-600 dark:text-primary-400">
            {{ __('Dispatch') }}@if ($this->greetingName() !== ''), {{ $this->greetingName() }}@endif
        </p>
        <h1 class="mt-1 text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">
            {{ __('Send the trucks out, step by step') }}
        </h1>
        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
            {{ __('Step :current of 3', ['current' => $step]) }}
        </p>
    </div>

    {{-- ========================= PASO 1: ¿qué día vas a despachar? ========================= --}}
    @if ($step === 1)
        <div class="mx-auto max-w-xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                {{ __('What day are you dispatching?') }}
            </h2>
            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                {{ __('Dispatching means sending the ready orders out on the trucks. Pick the day and we will show you what is ready to go.') }}
            </p>

            <label class="mt-6 block text-base font-medium text-gray-900 dark:text-white" for="dispatch-day">
                {{ __('Day') }}
            </label>
            <input
                id="dispatch-day"
                type="date"
                wire:model.live="day"
                class="mt-2 block w-full rounded-xl border-gray-300 p-3 text-lg shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-gray-800 dark:text-white"
            />

            <button
                type="button"
                wire:click="nextStep"
                class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            >
                <x-filament::icon icon="heroicon-o-arrow-right" class="h-6 w-6" />
                {{ __('See what is ready') }}
            </button>
        </div>

    {{-- ========================= PASO 2: la lista de lo que está listo ========================= --}}
    @elseif ($step === 2)
        <div class="mb-4 flex items-center justify-between gap-4">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                {{ __('These orders are ready to go') }}
            </h2>
            <button
                type="button"
                wire:click="previousStep"
                class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2 text-base font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200"
            >
                <x-filament::icon icon="heroicon-o-arrow-left" class="h-5 w-5" />
                {{ __('Change day') }}
            </button>
        </div>

        @if (count($deliveries) > 0)
            <ol class="space-y-3">
                @foreach ($deliveries as $index => $row)
                    <li class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-gray-900">
                        <div class="flex items-start gap-4">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-lg font-bold text-gray-700 dark:bg-white/10 dark:text-gray-200">
                                {{ $index + 1 }}
                            </span>
                            <div class="min-w-0">
                                <p class="text-lg font-semibold text-gray-900 dark:text-white">
                                    {{ __('Order') }} {{ $row['order'] ?? '—' }}
                                </p>
                                <p class="mt-0.5 text-base text-gray-600 dark:text-gray-300">
                                    {{ $row['customer'] ?? '—' }}
                                </p>
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $row['address'] ?? '—' }}
                                </p>
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Truck') }}: {{ $row['vehicle'] ?? '—' }}
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="chooseShipment('{{ $row['shipment_id'] }}')"
                            class="flex items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                        >
                            <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                            {{ __('Send this one out') }}
                        </button>
                    </li>
                @endforeach
            </ol>
        @else
            {{-- Empty-state amable: no dejamos al usuario frente a una pantalla vacía. --}}
            <div class="mx-auto max-w-xl rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center shadow-sm dark:border-white/15 dark:bg-gray-900">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-100 text-gray-400 dark:bg-white/10">
                    <x-filament::icon icon="heroicon-o-check-circle" class="h-8 w-8" />
                </span>
                <p class="mt-4 text-lg font-semibold text-gray-900 dark:text-white">
                    {{ __('Nothing to dispatch today') }}
                </p>
                <p class="mt-1 text-base text-gray-500 dark:text-gray-400">
                    {{ __('There are no orders ready to go for this day. Try another day.') }}
                </p>
                <button
                    type="button"
                    wire:click="previousStep"
                    class="mt-6 inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-5 py-3 text-base font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200"
                >
                    <x-filament::icon icon="heroicon-o-arrow-left" class="h-5 w-5" />
                    {{ __('Pick another day') }}
                </button>
            </div>
        @endif

    {{-- ========================= PASO 3: confirmar y despachar ========================= --}}
    @else
        <div class="mx-auto max-w-xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            @if ($selected !== null)
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                    {{ __('Ready to send this order out?') }}
                </h2>

                <dl class="mt-5 space-y-3 text-base">
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Order') }}</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">{{ $selected['order'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Customer') }}</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">{{ $selected['customer'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Address') }}</dt>
                        <dd class="text-right font-semibold text-gray-900 dark:text-white">{{ $selected['address'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('Truck') }}</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">{{ $selected['vehicle'] ?? '—' }}</dd>
                    </div>
                </dl>

                <button
                    type="button"
                    wire:click="dispatchSelected"
                    class="mt-6 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-6 py-4 text-lg font-semibold text-white shadow-sm transition hover:bg-primary-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                    {{ __('Yes, send it out now') }}
                </button>
            @else
                {{-- El pedido elegido ya no está listo (lo tomó otro, cambió de estado): volvemos a la lista. --}}
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">
                    {{ __('This order is no longer ready') }}
                </h2>
                <p class="mt-2 text-base text-gray-500 dark:text-gray-400">
                    {{ __('Go back and pick another order from the list.') }}
                </p>
            @endif

            <button
                type="button"
                wire:click="previousStep"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-6 py-3 text-base font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200"
            >
                <x-filament::icon icon="heroicon-o-arrow-left" class="h-5 w-5" />
                {{ __('Back to the list') }}
            </button>
        </div>
    @endif
</x-filament-panels::page>
