{{--
    Reportes de operaciones (Fase 5 + OLA V/F9) — descarga PARAMETRIZABLE (filtros de fecha, nodo, estado y
    nivel de servicio) a CSV o a una vista imprimible (print-to-PDF del navegador), y vista previa del digest
    diario. Capa `.distrack-cockpit`, español directo, clases ck-* existentes. Datos reales vía ReportBuilder.
    NUNCA UUID visible (el nodo se elige por nombre). CERO CDN.
--}}
@php
    $s = $this->summary;
    $specs = $this->chartSpecs();
@endphp

<x-filament-panels::page>
    <style>
        .distrack-cockpit .ck-field { display:flex; flex-direction:column; gap:.3rem; }
        .distrack-cockpit .ck-field > span { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--ck-ink-3,#999); }
        .distrack-cockpit .ck-input, .distrack-cockpit .ck-select {
            width:100%; padding:.5rem .7rem; border:1px solid var(--ck-line-strong,#333); border-radius:10px;
            background:transparent; color:inherit; font-size:.9rem;
        }
    </style>

    <div class="distrack-cockpit">
        <div class="ck-hub__head">
            <div class="ck-hub__id">
                <div style="min-width:0">
                    <div class="ck-hub__title">Reportes de operaciones</div>
                    <div class="ck-hub__sub">Filtrá y exportá a CSV o a PDF (imprimible) · digest diario por correo</div>
                </div>
            </div>
            <div class="ck-hub__aside">
                <span class="ck-pill ck-pill--agent"><span class="ck-pill__dot"></span>Digest 07:30</span>
            </div>
        </div>

        {{-- ===== FILTROS ===== --}}
        <div class="ck-card ck-section">
            <div class="ck-card__eyebrow">Filtros del reporte</div>
            <div class="ck-grid ck-grid--4" style="margin-top:.7rem">
                <label class="ck-field">
                    <span>Desde</span>
                    <input type="date" class="ck-input" wire:model="from">
                </label>
                <label class="ck-field">
                    <span>Hasta</span>
                    <input type="date" class="ck-input" wire:model="to">
                </label>
                <label class="ck-field">
                    <span>Nodo destino</span>
                    <select class="ck-select" wire:model="nodeId">
                        <option value="">Todos</option>
                        @foreach($this->nodeOptions as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ck-field">
                    <span>Estado</span>
                    <select class="ck-select" wire:model="status">
                        <option value="">Todos</option>
                        @foreach($this->statusOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ck-field">
                    <span>Nivel de servicio</span>
                    <select class="ck-select" wire:model="serviceLevel">
                        <option value="">Todos</option>
                        @foreach($this->serviceLevelOptions as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="ck-hub__sub" style="margin-top:.6rem">
                Los filtros aplican a cada descarga de abajo. Sin rango, se usan los últimos 14 días.
            </div>
        </div>

        {{-- ===== RESUMEN (lo que va en el digest, ventana fija 14 días) ===== --}}
        <div class="ck-grid ck-grid--4 ck-section">
            <div class="ck-stat ck-stat--agent">
                <div class="ck-stat__label">Recibidos</div>
                <div class="ck-stat__value">{{ number_format($s['received']) }}</div>
                <div class="ck-stat__hint">últimos {{ $s['window_days'] }} días</div>
            </div>
            <div class="ck-stat ck-stat--positive">
                <div class="ck-stat__label">Entregados</div>
                <div class="ck-stat__value">{{ number_format($s['delivered']) }}</div>
            </div>
            <div class="ck-stat {{ $s['effectiveness_pct'] !== null ? ($s['effectiveness_pct'] >= 90 ? 'ck-stat--positive' : ($s['effectiveness_pct'] >= 75 ? 'ck-stat--warning' : 'ck-stat--danger')) : '' }}">
                <div class="ck-stat__label">Efectividad</div>
                <div class="ck-stat__value">{{ $s['effectiveness_pct'] !== null ? $s['effectiveness_pct'].'%' : '—' }}</div>
                <div class="ck-stat__hint">{{ number_format($s['failed']) }} fallidas</div>
            </div>
            <div class="ck-stat">
                <div class="ck-stat__label">Nodo con más demanda</div>
                <div class="ck-stat__value" style="font-size:1.2rem">{{ $s['top_destination']['label'] ?? '—' }}</div>
                <div class="ck-stat__hint">{{ $s['top_destination'] ? number_format($s['top_destination']['count']).' envíos' : 'sin datos' }}</div>
            </div>
        </div>

        <div class="ck-grid ck-grid--2 ck-section">
            {{-- Distribución por estado (dismac-charts: barras) --}}
            <x-cockpit.card eyebrow="Distribución por estado">
                @isset($specs['rep-status'])
                    <x-slot name="head"><span wire:ignore data-chart-toolbar="rep-status"></span></x-slot>
                    <div wire:ignore><div id="rep-status" style="height:300px;margin-top:.4rem"></div></div>
                @else
                    <div class="ck-empty" style="margin-top:.6rem"><div class="ck-empty__title">Sin datos de estado</div><div class="ck-empty__hint">No hay envíos en la ventana del resumen.</div></div>
                @endisset
            </x-cockpit.card>

            {{-- Descargas: CSV + imprimible --}}
            <div class="ck-card">
                <div class="ck-card__eyebrow">Exportar</div>
                <div class="ck-hub__sub" style="margin-top:.3rem">Cada corte, con los filtros de arriba, a tu planilla (CSV) o a PDF (imprimible).</div>
                <div style="margin-top:.9rem;display:flex;flex-direction:column;gap:.55rem">
                    @foreach($this->datasets as $key => $label)
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.8rem;
                                    background:var(--ck-surface-2,#1b1b1b);border:1px solid var(--ck-line,#333);
                                    border-radius:10px;padding:.65rem .9rem">
                            <span>{{ $label }}</span>
                            <span style="display:flex;gap:.4rem">
                                <button type="button" wire:click="exportCsv('{{ $key }}')" wire:loading.attr="disabled"
                                        class="ck-pill ck-pill--agent" style="border:0;cursor:pointer;font:inherit">CSV ↓</button>
                                <button type="button" wire:click="exportPrintable('{{ $key }}')" wire:loading.attr="disabled"
                                        class="ck-pill" style="border:1px solid var(--ck-line,#333);cursor:pointer;font:inherit">PDF ⎙</button>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @isset($specs['rep-effectiveness'])
            {{-- Gauge de efectividad del resumen (dismac-charts, VZ-003). --}}
            <x-cockpit.card class="ck-section" eyebrow="Efectividad de entrega" title="Entregas cerradas que llegaron bien">
                <x-slot name="head"><span wire:ignore data-chart-toolbar="rep-effectiveness"></span></x-slot>
                <div wire:ignore><div id="rep-effectiveness" style="height:240px;margin-top:.4rem"></div></div>
            </x-cockpit.card>
        @endisset

        <div class="ck-card ck-section">
            <div class="ck-card__eyebrow">Digest diario por correo</div>
            <div class="ck-hub__sub" style="margin-top:.4rem">
                Cada día a las 07:30 se envía a administradores y supervisores un resumen (entregas, efectividad y
                excepciones), con <span class="ck-mono">ops:digest</span>. Un reporte programable y configurable por
                <span class="ck-mono">settings</span> (clave <span class="ck-mono">reports.schedule.*</span>) se envía
                con <span class="ck-mono">reports:send-scheduled</span>.
            </div>
        </div>
    </div>

    {{-- CERO CDN: ECharts self-host (importmap) + ciclo de vida SPA (DismacLive). --}}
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
                labels: { png: 'Descargar PNG', csv: 'Copiar datos (CSV)' },
            });
        });
    </script>
    @endscript
</x-filament-panels::page>
