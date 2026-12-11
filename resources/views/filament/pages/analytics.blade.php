{{--
    Analítica de operaciones (Fase 4 — "datos que se ven"). Capa `.distrack-cockpit`. Los cortes
    agregados se pintan ahora con la librería `dismac-charts` (VZ-002/003): combinado recibidos/entregados,
    barras de carga por estado, gauge de efectividad, barras de concentración por nodo y heatmap hora×día.
    Datos REALES y tolerantes vía los servicios del cockpit ($this->pulse / $this->chartSpecs). Español
    directo (excepción cockpit); NUNCA se muestra un UUID. CERO CDN (ECharts self-host vía importmap).
--}}
<x-filament-panels::page>
    @php
        $tiles = collect($this->pulse());
        $specs = $this->chartSpecs();
    @endphp

    <div class="distrack-cockpit">

        {{-- ====================== PULSO DE KPIs ====================== --}}
        <div class="ck-pulse">
            @foreach ($tiles as $tile)
                <x-cockpit.stat
                    :label="__($tile['label'] ?? '')"
                    :value="number_format((int) ($tile['value'] ?? 0))"
                    :tone="$tile['tone'] ?? 'neutral'"
                    :delta="$tile['delta'] ?? null"
                    :trend="$tile['trend'] ?? 'flat'"
                    :delta-tone="$tile['delta_tone'] ?? 'neutral'"
                    :hint="$tile['hint'] ?? null"
                />
            @endforeach
        </div>

        {{-- ====================== EFECTIVIDAD (gauge) + CARGA POR ESTADO (barras) ====================== --}}
        <div class="ck-grid ck-grid--2 ck-section">
            <x-cockpit.card eyebrow="Entregas cerradas" title="Efectividad de entrega">
                @isset($specs['an-effectiveness'])
                    <x-slot name="head"><span wire:ignore data-chart-toolbar="an-effectiveness"></span></x-slot>
                    <div wire:ignore><div id="an-effectiveness" style="height:220px"></div></div>
                @else
                    <div class="ck-empty" style="margin-top:.6rem"><div class="ck-empty__title">Sin entregas cerradas</div><div class="ck-empty__hint">Todavía no hay entregas confirmadas ni fallidas para medir.</div></div>
                @endisset
            </x-cockpit.card>

            <x-cockpit.card eyebrow="Carga por estado" title="Envíos en la red">
                <x-slot name="head"><span wire:ignore data-chart-toolbar="an-status"></span></x-slot>
                <div wire:ignore><div id="an-status" style="height:260px"></div></div>
            </x-cockpit.card>
        </div>

        {{-- ====================== TENDENCIAS DIARIAS (combinado) ====================== --}}
        <x-cockpit.card class="ck-section" eyebrow="Últimos 14 días · recibidos y entregados">
            <x-slot name="head"><span wire:ignore data-chart-toolbar="an-trends"></span></x-slot>
            <div wire:ignore><div id="an-trends" style="height:300px;margin-top:.4rem"></div></div>
        </x-cockpit.card>

        {{-- ====================== CONCENTRACIÓN DE DEMANDA (barras) ====================== --}}
        <x-cockpit.card class="ck-section" eyebrow="Concentración de demanda · nodos destino con más envíos">
            @isset($specs['an-destinations'])
                <x-slot name="head"><span wire:ignore data-chart-toolbar="an-destinations"></span></x-slot>
                <div wire:ignore><div id="an-destinations" style="height:300px;margin-top:.4rem"></div></div>
            @else
                <div class="ck-empty" style="margin-top:.6rem"><div class="ck-empty__title">Sin envíos con nodo destino</div><div class="ck-empty__hint">Los envíos a domicilio no cuentan para este corte.</div></div>
            @endisset
        </x-cockpit.card>

        {{-- ====================== HEATMAP HORA×DÍA DE ENTREGAS (VZ-003) ====================== --}}
        @isset($specs['an-heatmap'])
            <x-cockpit.card class="ck-section" eyebrow="Entregas por hora y día · últimas 8 semanas">
                <x-slot name="head"><span wire:ignore data-chart-toolbar="an-heatmap"></span></x-slot>
                <div wire:ignore><div id="an-heatmap" style="height:340px;margin-top:.4rem"></div></div>
            </x-cockpit.card>
        @endisset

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
        // Sesión en vivo atada al componente: libera las instancias ECharts al navegar (SPA), sin fugas.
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
