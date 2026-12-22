{{-- Plan de auto-slotting (AI-001): cierra el lazo. Lista el "antes → después" de cada sugerencia con su
     ganancia en metros al frente de picking, deja marcar movimientos y aplicarlos en lote. Producto «Nombre
     (SKU)» y bins por su código (nunca UUID a la vista). Texto visible en inglés (regla 5). Degrada: sin nodo
     o sin sugerencias, muestra un estado vacío. --}}
<x-filament-panels::page>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $selectedNodeLabel }}</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Suggested moves to bring fast-moving stock closer to dispatch.') }}</p>
        </div>
    </div>

    {{-- Ahorro MEDIDO del lazo cerrado (B2): metros al frente de picking de los reslots ya aplicados en el nodo.
         Solo aparece cuando hay nodo y al menos un movimiento aplicado (evidencia: ganancia > 0). --}}
    @if ($hasNode && $savings['moves_applied'] > 0)
        <x-filament::section>
            <div class="flex flex-wrap items-center gap-6">
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Meters saved') }}</p>
                    <p class="text-2xl font-semibold text-success-600 dark:text-success-400">{{ $savings['meters_saved'] }}<span class="ml-1 text-base font-normal text-gray-500 dark:text-gray-400">m</span></p>
                </div>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Moves applied') }}</p>
                    <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $savings['moves_applied'] }}</p>
                </div>
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Units moved') }}</p>
                    <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $savings['units_moved'] }}</p>
                </div>
            </div>
        </x-filament::section>
    @endif

    @if (! $hasNode)
        <x-filament::section>
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <x-filament::icon icon="heroicon-o-sparkles" class="h-10 w-10 text-gray-400" />
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Choose a node to see its slotting plan') }}</h3>
                <p class="max-w-md text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Use "Choose node" above to build the auto-slotting plan for a warehouse node.') }}
                </p>
            </div>
        </x-filament::section>
    @elseif (count($moves) === 0)
        <x-filament::section>
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-10 w-10 text-success-500" />
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Nothing to re-slot') }}</h3>
                <p class="max-w-md text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Fast-moving stock is already well placed for this node, or the node has no 3D layout yet.') }}
                </p>
            </div>
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">{{ __('Suggested moves') }}</x-slot>
            <x-slot name="description">{{ __('Select moves and apply them. Each move relocates the on-hand stock of the SKU from its current bin to a closer one.') }}</x-slot>

            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($moves as $move)
                    <li class="flex items-start gap-3 py-3">
                        @if ($canApply && $move['quantity'] >= 1)
                            <input
                                type="checkbox"
                                wire:model="selected"
                                value="{{ $move['key'] }}"
                                class="mt-1 h-4 w-4 rounded border-gray-300 text-primary-600 shadow-sm dark:border-white/20 dark:bg-white/5"
                                aria-label="{{ __('Select move') }}"
                            />
                        @else
                            <span class="mt-1 inline-block h-4 w-4"></span>
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-gray-950 dark:text-white">{{ $move['product'] }}</span>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">
                                    {{ __('Class :class', ['class' => $move['rotation_class']]) }}
                                </span>
                            </div>

                            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                                <span class="font-mono text-gray-950 dark:text-white">{{ $move['from_code'] }}</span>
                                @if ($move['from_distance_m'] !== null)
                                    <span class="text-xs text-gray-400">({{ $move['from_distance_m'] }}m)</span>
                                @endif
                                <x-filament::icon icon="heroicon-m-arrow-long-right" class="h-4 w-4 text-gray-400" />
                                <span class="font-mono text-gray-950 dark:text-white">{{ $move['to_code'] }}</span>
                                @if ($move['to_distance_m'] !== null)
                                    <span class="text-xs text-gray-400">({{ $move['to_distance_m'] }}m)</span>
                                @endif
                                <span class="rounded-full bg-success-50 px-2 py-0.5 text-xs font-semibold text-success-700 dark:bg-success-400/10 dark:text-success-400">
                                    {{ __('saves :gain m', ['gain' => $move['gain_m']]) }}
                                </span>
                                <span class="rounded-full bg-primary-50 px-2 py-0.5 text-xs font-semibold text-primary-700 dark:bg-primary-400/10 dark:text-primary-400">
                                    {{ __(':percent% confidence', ['percent' => (int) round($move['confidence'] * 100)]) }}
                                </span>
                            </div>

                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $move['reason'] }}</p>

                            <p class="mt-1 text-xs font-medium text-gray-700 dark:text-gray-300">
                                @if ($move['quantity'] >= 1)
                                    {{ __('Moves :quantity unit(s)', ['quantity' => $move['quantity']]) }}
                                @else
                                    {{ __('No untracked on-hand stock to move in the origin bin.') }}
                                @endif
                            </p>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($canApply)
                <x-slot name="footer">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ __(':count move(s) selected', ['count' => count($this->selected)]) }}
                        </span>
                        <x-filament::button
                            wire:click="applySelected"
                            wire:loading.attr="disabled"
                            icon="heroicon-o-check"
                        >
                            {{ __('Apply selected') }}
                        </x-filament::button>
                    </div>
                </x-slot>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
