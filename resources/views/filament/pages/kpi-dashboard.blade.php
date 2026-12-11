{{--
    KPI dashboard (OLA V / F9) — real vs versioned target per catalog KPI, with on-target/warning/off badge
    and day-over-day delta from the snapshots. Capa `.distrack-cockpit`, admin text in English. Targets are
    edited in the SettingVersionResource (key `kpi.<code>.target`). NEVER shows UUIDs. CERO CDN.
--}}
@php
    $cards = $this->cards;
    $badgeTone = [
        'positive' => 'ck-badge--positive',
        'warning'  => 'ck-badge--warning',
        'danger'   => 'ck-badge--danger',
        'neutral'  => 'ck-badge--muted',
    ];
@endphp

<x-filament-panels::page>
    <style>
        .distrack-cockpit .ck-badge { display:inline-flex; align-items:center; padding:.15rem .55rem; border-radius:999px; font-size:.74rem; font-weight:600; white-space:nowrap; }
        .distrack-cockpit .ck-badge--positive { color:var(--ck-green,#16a34a); background:color-mix(in srgb, var(--ck-green,#16a34a) 15%, transparent); }
        .distrack-cockpit .ck-badge--warning  { color:var(--ck-amber,#d97706); background:color-mix(in srgb, var(--ck-amber,#d97706) 18%, transparent); }
        .distrack-cockpit .ck-badge--danger   { color:var(--ck-red,#e30613);   background:color-mix(in srgb, var(--ck-red,#e30613) 15%, transparent); }
        .distrack-cockpit .ck-badge--muted    { color:var(--ck-ink-3,#999);     background:color-mix(in srgb, var(--ck-ink-3,#999) 15%, transparent); }
        .distrack-cockpit .ck-delta--positive { color:var(--ck-green,#16a34a); }
        .distrack-cockpit .ck-delta--negative { color:var(--ck-red,#e30613); }
        .distrack-cockpit .ck-delta--neutral  { color:var(--ck-ink-3,#999); }
    </style>

    <div class="distrack-cockpit">
        <div class="ck-hub__head">
            <div class="ck-hub__id">
                <div style="min-width:0">
                    <div class="ck-hub__title">KPI dashboard</div>
                    <div class="ck-hub__sub">Real value vs versioned target · targets are set in Settings (key <span class="ck-mono">kpi.&lt;code&gt;.target</span>)</div>
                </div>
            </div>
        </div>

        <div class="ck-grid ck-grid--3 ck-section">
            @foreach($cards as $c)
                @php
                    $statMod = match($c['status_tone']) {
                        'positive' => 'ck-stat--positive',
                        'warning'  => 'ck-stat--warning',
                        'danger'   => 'ck-stat--danger',
                        default    => '',
                    };
                @endphp
                <div class="ck-stat {{ $statMod }}" wire:key="kpi-{{ $c['code'] }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem">
                        <div class="ck-stat__label">{{ $c['label'] }}</div>
                        <span class="ck-badge {{ $badgeTone[$c['status_tone']] ?? 'ck-badge--muted' }}">
                            {{ $this->statusLabel($c['status']) }}
                        </span>
                    </div>

                    <div class="ck-stat__value">{{ $this->formatValue($c['value'], $c['unit']) }}</div>

                    <div class="ck-stat__hint">
                        @if($c['has_target'])
                            Target: {{ $this->formatValue($c['target'], $c['unit']) }}
                            ({{ $c['direction'] === 'lower' ? 'lower is better' : 'higher is better' }})
                        @else
                            No target set
                        @endif
                    </div>

                    <div style="margin-top:.5rem;font-size:.8rem" class="ck-delta--{{ $c['delta_tone'] }}">
                        @if($c['delta'] !== null)
                            {{ $c['delta'] > 0 ? '▲ +' : ($c['delta'] < 0 ? '▼ ' : '') }}{{ rtrim(rtrim(number_format($c['delta'], 2, '.', ''), '0'), '.') }} vs yesterday
                        @else
                            <span class="ck-delta--neutral">No prior snapshot</span>
                        @endif
                    </div>

                    <div class="ck-stat__hint" style="margin-top:.35rem;opacity:.7">{{ $c['source'] }}</div>
                </div>
            @endforeach
        </div>

        @php $specs = $this->chartSpecs(); @endphp
        @isset($specs['kpi-vs-target'])
            {{-- Value vs target (VZ-002): grouped bars for percentage KPIs, one axis, PNG/CSV export. --}}
            <x-cockpit.card class="ck-section" eyebrow="Value vs target" title="Percentage KPIs">
                <x-slot name="head"><span wire:ignore data-chart-toolbar="kpi-vs-target"></span></x-slot>
                <div wire:ignore><div id="kpi-vs-target" style="height:320px;margin-top:.4rem"></div></div>
            </x-cockpit.card>

            @assets
                <script type="importmap">
                    { "imports": { "echarts": "{{ asset('vendor/echarts/echarts.esm.min.js') }}" } }
                </script>
                <script src="{{ asset('js/dismac-live.js') }}"></script>
            @endassets

            @script
            <script>
                const live = window.DismacLive.session({ el: $el, component: $wire.__instance });
                import('{{ asset('js/charts/pages/cockpit-charts.js') }}').then((mod) => {
                    if (!live.alive) { return; }
                    mod.mount({
                        live,
                        specs: @js($specs),
                        labels: { png: 'Download PNG', csv: 'Copy data (CSV)' },
                    });
                });
            </script>
            @endscript
        @endisset

        <div class="ck-card ck-section">
            <div class="ck-card__eyebrow">How targets work</div>
            <div class="ck-hub__sub" style="margin-top:.4rem">
                Each KPI reads its goal from the versioned <span class="ck-mono">settings</span> store, key
                <span class="ck-mono">kpi.&lt;code&gt;.target</span>, value
                <span class="ck-mono">{"target": &lt;number&gt;, "direction": "higher|lower"}</span>. Create or
                change it in the Setting versions admin (full history is kept). KPI values are snapshotted daily
                by <span class="ck-mono">kpi:snapshot</span> for the trend and the day-over-day delta.
            </div>
        </div>
    </div>
</x-filament-panels::page>
