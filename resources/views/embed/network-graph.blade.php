{{-- EMBED público del GRAFO de la red (EX-003): vista agregada para insertar como <iframe> en la web de un --}}
{{-- cliente/seller. Autónomo y liviano (sin SPA). SIN PII: solo códigos de nodo, tipos y métricas agregadas. --}}
{{-- Dibujo self-host en canvas (CERO CDN). Copy en español (cliente boliviano). --}}
@php
    /** @var array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>} $payload */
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
        .legend { font-size: 11px; color: var(--muted); display: flex; gap: 10px; flex-wrap: wrap; }
        .dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 4px; vertical-align: middle; }
        #graph { flex: 1; min-height: 0; width: 100%; position: relative; }
        footer { text-align: center; color: var(--muted); font-size: 10px; padding: 4px 0; }
    </style>
</head>
<body>
    <div class="wrap">
        <header>
            <span class="brand">DISMAC</span>
            <span class="legend">
                <span><span class="dot" style="background:#16a34a"></span>SLA alto</span>
                <span><span class="dot" style="background:#d97706"></span>SLA medio</span>
                <span><span class="dot" style="background:#dc2626"></span>SLA bajo</span>
                <span><span class="dot" style="background:#64748b"></span>sin datos</span>
            </span>
        </header>
        <div id="graph" role="img" aria-label="Grafo agregado de la red logística"></div>
        <footer>Dismac · Red logística (vista agregada)</footer>
    </div>

    <div id="embed-data" hidden>{!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</div>

    <script type="module">
        import { createForceGraph } from "{{ asset('js/graph/dismac-graph-core.js') }}";
        import viewstate from "{{ asset('js/viewstate/dismac-viewstate.js') }}";

        let data = { nodes: [], edges: [] };
        try { data = JSON.parse(document.getElementById('embed-data').textContent || '{}'); } catch (e) {}

        const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const g = createForceGraph(document.getElementById('graph'), {
            nodes: data.nodes || [],
            edges: data.edges || [],
            reducedMotion: reduced,
            labels: { aria: 'Grafo agregado de la red logística' },
        });

        // Deep-link (EX-004): reproducir nodo + cámara desde la querystring del iframe.
        const incoming = viewstate.parse();
        const cam = viewstate.decodeCamera(incoming.cam);
        if (cam.length >= 3) { g.setCamera({ zoom: cam[0], cx: cam[1], cy: cam[2] }); }
        if (incoming.n) { g.focus(incoming.n); }
    </script>
</body>
</html>
