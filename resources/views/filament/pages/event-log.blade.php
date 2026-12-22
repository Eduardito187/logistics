{{--
    Event Log: buscador por tipo de entidad + id, y debajo el timeline (tabla nativa de Filament). Solo
    lectura. El selector de tipo ofrece los tipos realmente presentes en el outbox; el id es un UUID técnico.
--}}
<x-filament-panels::page>
    <div class="distrack-cockpit">
        <div class="ck-card">
            <div class="ck-card__eyebrow">{{ __('Find an entity') }}</div>
            <div class="event-log-filters">
                <div class="event-log-field">
                    <label for="event-log-type" class="sr-only">{{ __('Entity type') }}</label>
                    <select id="event-log-type" wire:model.live="aggregateType" class="ck-select">
                        <option value="">{{ __('Choose an entity type…') }}</option>
                        @foreach($this->aggregateTypeOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="event-log-field">
                    <label for="event-log-id" class="sr-only">{{ __('Entity id') }}</label>
                    <input
                        id="event-log-id"
                        type="text"
                        wire:model.live.debounce.400ms="aggregateId"
                        class="ck-input"
                        placeholder="{{ __('Entity id') }}"
                        autocomplete="off"
                    />
                </div>
            </div>
        </div>
    </div>

    {{-- Timeline: tabla nativa de Filament, paginada por SQL vía GetEntityTimeline. --}}
    {{ $this->table }}

    <style>
        .event-log-filters {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
            margin-top: .5rem;
        }
        .event-log-field { flex: 1 1 18rem; }
        .distrack-cockpit .ck-select,
        .distrack-cockpit .ck-input {
            width: 100%;
            padding: .5rem .75rem;
            border: 1px solid var(--ck-line-strong);
            border-radius: 10px;
            background: transparent;
            color: inherit;
            font-size: .9rem;
        }
    </style>
</x-filament-panels::page>
