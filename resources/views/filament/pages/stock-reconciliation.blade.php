{{--
    Reconciliación físico↔lógico de stock (OLA II, F10.2): por nodo, stock FÍSICO por ubicación del WMS vs
    on-hand LÓGICO del inventario, con las diferencias por SKU resaltadas. Capa `.distrack-cockpit`, texto en
    inglés. Producto por SKU; NUNCA UUID visible.
--}}
@php
    $b = $this->board;
    $summary = $b['summary'];
    $rows = $b['rows'];
    $hasNode = $b['has_node'];
    $nodeLabel = $this->selectedNodeLabel();

    $statusLabels = [
        'match' => __('Matches'),
        'over' => __('Over (physical > logical)'),
        'short' => __('Short (physical < logical)'),
        'missing_physical' => __('Not located'),
        'missing_logical' => __('No logical lot'),
    ];
@endphp

<x-filament-panels::page>
    {{-- Estilos propios de esta cockpit (self-host, sin CDN): reusan las variables del tema distrack-cockpit. --}}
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
        .distrack-cockpit .ck-table th {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--ck-ink-3);
            padding: .5rem .6rem;
            border-bottom: 1px solid var(--ck-line);
            white-space: nowrap;
        }
        .distrack-cockpit .ck-table td {
            padding: .5rem .6rem;
            border-bottom: 1px solid var(--ck-line);
            font-size: .88rem;
        }
        .distrack-cockpit .ck-badge {
            display: inline-flex;
            align-items: center;
            padding: .15rem .55rem;
            border-radius: 999px;
            font-size: .76rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .distrack-cockpit .ck-badge--positive { color: var(--ck-green); background: color-mix(in srgb, var(--ck-green) 15%, transparent); }
        .distrack-cockpit .ck-badge--warning  { color: var(--ck-amber); background: color-mix(in srgb, var(--ck-amber) 18%, transparent); }
        .distrack-cockpit .ck-badge--danger   { color: var(--ck-red);   background: color-mix(in srgb, var(--ck-red) 15%, transparent); }
        .distrack-cockpit .ck-badge--agent    { color: var(--ck-agent); background: color-mix(in srgb, var(--ck-agent) 15%, transparent); }
        .distrack-cockpit .ck-badge--muted    { color: var(--ck-ink-3); background: color-mix(in srgb, var(--ck-ink-3) 15%, transparent); }
    </style>

    <div class="distrack-cockpit">
        <div class="ck-hub__head">
            <div class="ck-hub__id">
                <div style="min-width:0">
                    <div class="ck-hub__title">{{ __('Stock reconciliation') }}</div>
                    <div class="ck-hub__sub">{{ __('Physical stock located in the WMS versus logical on-hand in inventory, by node.') }}</div>
                </div>
            </div>
        </div>

        {{-- ─────────────── Selector de nodo ─────────────── --}}
        <div class="ck-card ck-section">
            <div class="ck-card__eyebrow">{{ __('Node') }}</div>
            <label for="recon-node" class="sr-only">{{ __('Node') }}</label>
            <select id="recon-node" wire:model.live="nodeId" class="ck-select" style="margin-top:.4rem;max-width:28rem">
                <option value="">{{ __('Choose a node…') }}</option>
                @foreach($this->nodeOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>

        @if(! $hasNode)
            <div class="ck-card ck-section">
                <div class="ck-empty">{{ __('Choose a node to reconcile its physical and logical stock.') }}</div>
            </div>
        @else
            {{-- ─────────────── Resumen ─────────────── --}}
            <div class="ck-grid ck-grid--4" style="margin-top:.6rem">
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

            {{-- ─────────────── Tabla por SKU ─────────────── --}}
            <div class="ck-card ck-section" style="margin-top:.9rem">
                <div class="ck-card__eyebrow">
                    {{ __('By SKU') }}@if($nodeLabel) · {{ $nodeLabel }}@endif
                    · {{ number_format($summary['total'] ?? 0) }} {{ __('SKUs') }}
                </div>

                @if(count($rows) === 0)
                    <div class="ck-empty" style="margin-top:.6rem">{{ __('No stock on either side for this node.') }}</div>
                @else
                    <div style="overflow-x:auto;margin-top:.6rem">
                        <table class="ck-table" style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr>
                                    <th style="text-align:left">{{ __('SKU') }}</th>
                                    <th style="text-align:right">{{ __('Logical') }}</th>
                                    <th style="text-align:right">{{ __('Physical') }}</th>
                                    <th style="text-align:right">{{ __('Delta') }}</th>
                                    <th style="text-align:left">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $r)
                                    <tr wire:key="recon-{{ md5($r['sku']) }}">
                                        <td style="font-variant-numeric:tabular-nums">{{ $r['sku'] }}</td>
                                        <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($r['logical']) }}</td>
                                        <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($r['physical']) }}</td>
                                        <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $r['delta'] > 0 ? '+' : '' }}{{ number_format($r['delta']) }}</td>
                                        <td>
                                            <span class="ck-badge ck-badge--{{ $r['tone'] !== '' ? $r['tone'] : 'muted' }}">
                                                {{ $statusLabels[$r['status']] ?? $r['status'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
