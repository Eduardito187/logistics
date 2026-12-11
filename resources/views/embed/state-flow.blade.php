{{-- EMBED público del FLUJO DE ESTADOS del pedido (EX-003): diagrama agregado con conteos vivos, para --}}
{{-- insertar como <iframe>. Autónomo y liviano. SIN PII: solo estados, transiciones y conteos agregados. --}}
{{-- Dibujo self-host en canvas (CERO CDN). Copy en español (cliente). --}}
@php
    /** @var array{states: array<int, array<string, mixed>>, transitions: array<int, array<string, mixed>>, labels: array<string, string>} $payload */
    /** @var string $title */
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Dismac</title>
    <style>
        :root { --dismac-red: #E2231A; --bg: #0b1220; --ink: #e5e7eb; --muted: #94a3b8; --line: #1e293b; }
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; background: var(--bg); color: var(--ink);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .wrap { display: flex; flex-direction: column; height: 100%; }
        header { display: flex; align-items: center; justify-content: space-between; padding: 8px 12px;
            border-bottom: 1px solid var(--line); }
        .brand { font-weight: 800; color: var(--dismac-red); letter-spacing: .5px; font-size: 14px; }
        .hint { font-size: 11px; color: var(--muted); }
        #flow { flex: 1; min-height: 0; width: 100%; }
        footer { text-align: center; color: var(--muted); font-size: 10px; padding: 4px 0; }
    </style>
</head>
<body>
    <div class="wrap">
        <header>
            <span class="brand">DISMAC</span>
            <span class="hint">Flujo de pedidos · conteo en vivo</span>
        </header>
        <div id="flow" role="img" aria-label="Diagrama de flujo de estados del pedido"></div>
        <footer>Dismac · Estado agregado de los pedidos</footer>
    </div>

    <div id="embed-data" hidden>{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    <script type="module">
        import { createStateFlow } from "{{ asset('js/graph/dismac-state-flow.js') }}";

        let data = { states: [], transitions: [], labels: {} };
        try { data = JSON.parse(document.getElementById('embed-data').textContent || '{}'); } catch (e) {}

        const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        createStateFlow(document.getElementById('flow'), {
            states: data.states || [],
            transitions: data.transitions || [],
            labelFor: function (code) { return (data.labels && data.labels[code]) || code; },
            reducedMotion: reduced,
            labels: { aria: 'Diagrama de flujo de estados del pedido' },
        });
    </script>
</body>
</html>
