{{--
    Reconciliación físico↔lógico de stock. El selector de nodo y la tira de resumen quedan como cockpit; el
    detalle por SKU —antes una tabla HTML armada a mano— ahora es una TABLA nativa de Filament ({{ $this->table }}),
    con orden y búsqueda reales. Capa `.distrack-cockpit` solo para el selector y el resumen.
--}}
@php
    $b = $this->board;
    $summary = $b['summary'];
    $hasNode = $b['has_node'];
@endphp

<x-filament-panels::page>
    {{-- Señal viva: refresca el resumen y la tabla cada 60 s (el board va por caché, así que el poll es barato). --}}
    <div wire:poll.60s class="hidden" aria-hidden="true"></div>
    <div class="distrack-cockpit">
        {{-- ─────────────── Selector de nodo ─────────────── --}}
        <div class="ck-card">
            <div class="ck-card__eyebrow">{{ __('Node') }}</div>
            <label for="recon-node" class="sr-only">{{ __('Node') }}</label>
            <select id="recon-node" wire:model.live="nodeId" class="ck-select" style="margin-top:.4rem;max-width:28rem">
                <option value="">{{ __('Choose a node…') }}</option>
                @foreach($this->nodeOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>

        @if($hasNode)
            {{-- ─────────────── Resumen ─────────────── --}}
            <div class="ck-grid ck-grid--4 ck-section" style="margin-top:.9rem">
                <div class="ck-stat {{ ($summary['discrepancies'] ?? 0) > 0 ? 'ck-stat--danger' : 'ck-stat--positive' }}">
                    <div class="ck-stat__label">{{ __('Discrepancies') }}</div>
                    <div class="ck-stat__value">{{ number_format($summary['discrepancies'] ?? 0) }}</div>
                </div>
                <div class="ck-stat ck-stat--positive">
                    <div class="ck-stat__label">{{ __('Matches') }}</div>
                    <div class="ck-stat__value">{{ number_format($summary['match'] ?? 0) }}</div>
                </div>
                <div class="ck-stat ck-stat--warning">
                    <div class="ck-stat__label">{{ __('Over') }}</div>
                    <div class="ck-stat__value">{{ number_format($summary['over'] ?? 0) }}</div>
                </div>
                <div class="ck-stat ck-stat--danger">
                    <div class="ck-stat__label">{{ __('Short') }}</div>
                    <div class="ck-stat__value">{{ number_format($summary['short'] ?? 0) }}</div>
                </div>
            </div>
        @endif
    </div>

    {{-- ─────────────── Detalle por SKU: tabla nativa de Filament ─────────────── --}}
    {{ $this->table }}

    <style>
        .distrack-cockpit .ck-select {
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
