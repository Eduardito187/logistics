{{-- Página EMBEBIBLE de rastreo por referencia de pedido: pensada para insertarse como iframe en la web o la app --}}
{{-- del cliente. Autónoma y liviana (sin SPA). Copy en español (cliente boliviano), sin PII. Mapa con --}}
{{-- Leaflet auto-hospedado (CERO CDN). Se refresca sola por polling cada ~27 s al endpoint de estado. --}}
@php
    /** @var array{status:string,status_label:string,remaining_stops:int,route_position:?int,eta:?string,eta_window:?array{from:string,to:string},eta_source:?string,last_position:?array{lat:float,lng:float,reported_at:string},position_is_live:?bool,stops_message:string,at_store_at:?string,ready_for_pickup:bool} $tracking */
    /** @var string $reference */

    // Etapas del camino feliz para la barra de progreso.
    $stages = ['PENDING', 'PROCESSING', 'IN_PROGRESS', 'LOADED', 'ON_THE_WAY', 'DELIVERED'];
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Seguimiento de tu pedido</title>
    {{-- Leaflet AUTO-HOSPEDADO (regla CERO-CDN, mismo origen 'self'): nada de unpkg. --}}
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
    <style>
        :root {
            --dismac-red: #E2231A;
            --ink: #1f2933;
            --muted: #6b7280;
            --line: #e5e7eb;
            --bg: #f3f4f6;
            --card: #ffffff;
            --ok: #047857;
            --warn: #b45309;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--ink);
            line-height: 1.45;
            padding: 12px;
        }
        .card {
            background: var(--card); border: 1px solid var(--line);
            border-radius: 14px; padding: 16px; margin-bottom: 12px;
        }
        .top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
        .brand { font-weight: 800; color: var(--dismac-red); letter-spacing: .5px; font-size: 15px; }
        .status-badge {
            display: inline-block; padding: 3px 10px; border-radius: 999px;
            font-size: 12px; font-weight: 700; background: #eef2ff; color: #3730a3; white-space: nowrap;
        }
        .status-badge.delivered { background: #ecfdf5; color: var(--ok); }
        .status-badge.failed { background: #fef2f2; color: var(--dismac-red); }
        .headline { font-size: 18px; font-weight: 700; margin: 6px 0 2px; }
        .eta { color: var(--muted); font-size: 13px; }
        .stages { display: flex; gap: 5px; margin-top: 14px; }
        .stage { flex: 1; height: 5px; border-radius: 999px; background: var(--line); }
        .stage.done { background: var(--dismac-red); }
        #map { height: 240px; width: 100%; border-radius: 12px; z-index: 0; }
        .map-card.hidden { display: none; }
        .map-meta { margin-top: 8px; font-size: 12px; color: var(--muted); }
        .live-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%;
            background: var(--ok); margin-right: 6px; vertical-align: middle; }
        .live-dot.stale { background: var(--warn); }
        footer { text-align: center; color: var(--muted); font-size: 11px; padding: 4px 0 2px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="top">
            <span class="brand">DISMAC</span>
            <span class="status-badge" id="status-badge"></span>
        </div>
        <div class="headline" id="headline">{{ $tracking['stops_message'] }}</div>
        <div class="eta" id="eta-line" style="display:none;">Llegada estimada: <strong id="eta"></strong></div>
        <div class="stages" aria-hidden="true" id="stages">
            @foreach ($stages as $stage)
                <div class="stage" data-stage="{{ $stage }}"></div>
            @endforeach
        </div>
    </div>

    <div class="card map-card hidden" id="map-card">
        <div id="map"></div>
        <div class="map-meta">
            <span class="live-dot" id="live-dot"></span>
            <span id="position-meta"></span>
        </div>
    </div>

    <footer>Dismac &middot; Seguimiento en vivo de tu pedido</footer>

<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script src="{{ asset('js/dismac-maps.js') }}"></script>
<script>
    (function () {
        // Estado inicial renderizado por el servidor; luego se refresca por polling. La referencia es la
        // credencial del enlace y viaja en la URL de cada consulta de estado. Sin PII.
        var reference = @json($reference);
        var stateUrl = @json(url('/track/embed')) + '/' + encodeURIComponent(reference) + '/state';
        var tilesConfig = {
            url: @js(config('maps.tile_url')),
            fallbackUrl: @js(config('maps.tile_fallback_url')),
            attribution: @js(config('maps.tile_attribution', '&copy; OpenStreetMap')),
            maxZoom: @js((int) config('maps.tile_max_zoom', 19)),
        };
        var stages = @json($stages);
        var statusLabels = {
            PENDING: 'Pendiente', PROCESSING: 'Procesando', IN_PROGRESS: 'En preparación',
            LOADED: 'Cargado', HANDED_TO_CARRIER: 'En transporte',
            AT_DESTINATION_COORDINATING: 'En tu ciudad', ON_THE_WAY: 'En camino',
            DELIVERED: 'Entregado', PARTIALLY_DELIVERED: 'Entrega parcial', FAILED: 'No entregado',
            RESCHEDULED: 'Reprogramado', CANCELLED: 'Anulado', RETURNED: 'Devuelto',
        };
        // Proyección de cada estado a la etapa visual más cercana (los estados fuera del camino feliz
        // caen a la etapa más representativa).
        var stageOf = {
            FAILED: 'ON_THE_WAY', RESCHEDULED: 'PROCESSING', RETURNED: 'DELIVERED',
            CANCELLED: 'PENDING', HANDED_TO_CARRIER: 'ON_THE_WAY', AT_DESTINATION_COORDINATING: 'ON_THE_WAY',
            PARTIALLY_DELIVERED: 'DELIVERED',
        };

        var map = null, marker = null, circle = null;

        function byId(id) { return document.getElementById(id); }

        // Formatea un instante ISO a hora local (HH:MM); ante error devuelve el texto crudo.
        function fmtTime(iso) {
            try {
                return new Date(iso).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' });
            } catch (e) { return iso; }
        }

        // Formatea un instante ISO a fecha y hora local corta; ante error devuelve el texto crudo.
        function fmtDateTime(iso) {
            try {
                return new Date(iso).toLocaleString('es-BO', {
                    hour: '2-digit', minute: '2-digit', day: '2-digit', month: 'short',
                });
            } catch (e) { return iso; }
        }

        function render(t) {
            if (!t) { return; }
            var status = t.status;
            var ready = t.ready_for_pickup === true;

            // Badge de estado.
            var badge = byId('status-badge');
            badge.textContent = ready ? 'Listo para recoger' : (statusLabels[status] || status);
            badge.className = 'status-badge' + (status === 'DELIVERED' ? ' delivered' : '') + (status === 'FAILED' ? ' failed' : '');

            // Titular ("a N paradas") y ETA.
            byId('headline').textContent = t.stops_message || '';
            var etaLine = byId('eta-line');
            // Ventana de llegada (L1, ETA predictiva de C3) cuando viene: "HH:MM–HH:MM". Si no hay ventana
            // se cae a la hora puntual `eta`; sin ninguna de las dos, se oculta la línea (fail-open).
            var etaText = '';
            if (t.eta_window && t.eta_window.from && t.eta_window.to) {
                etaText = fmtTime(t.eta_window.from) + '–' + fmtTime(t.eta_window.to);
            } else if (t.eta) {
                etaText = fmtDateTime(t.eta);
            }
            if (etaText) {
                byId('eta').textContent = etaText;
                etaLine.style.display = '';
            } else {
                etaLine.style.display = 'none';
            }

            // Barra de etapas.
            var stageKey = stageOf[status] || status;
            var currentIndex = stages.indexOf(stageKey);
            if (currentIndex < 0) { currentIndex = 0; }
            var bars = byId('stages').querySelectorAll('.stage');
            for (var i = 0; i < bars.length; i++) {
                var done = i <= currentIndex && status !== 'FAILED';
                bars[i].classList.toggle('done', done);
            }

            renderPosition(t.last_position, t.position_is_live);
        }

        function renderPosition(pos, isLive) {
            var card = byId('map-card');
            if (!pos || typeof L === 'undefined') {
                card.classList.add('hidden');
                return;
            }
            card.classList.remove('hidden');

            if (!map) {
                map = L.map('map', { scrollWheelZoom: false, attributionControl: true }).setView([pos.lat, pos.lng], 14);
                window.DismacMaps.tileLayer(L, tilesConfig).addTo(map);
                marker = L.marker([pos.lat, pos.lng]).addTo(map);
                circle = L.circle([pos.lat, pos.lng], { radius: 180, color: '#E2231A', weight: 1, fillOpacity: 0.12 }).addTo(map);
                // El iframe puede cambiar de tamaño tras el primer render: reajusta el mapa.
                window.DismacMaps.keepSized(map, function () { map.setView([marker.getLatLng().lat, marker.getLatLng().lng]); });
            } else {
                marker.setLatLng([pos.lat, pos.lng]);
                circle.setLatLng([pos.lat, pos.lng]);
                map.setView([pos.lat, pos.lng]);
            }

            // Indicador "en vivo / última conocida" + "hace N min".
            byId('live-dot').className = 'live-dot' + (isLive ? '' : ' stale');
            var meta = isLive ? 'En vivo' : 'Última posición conocida';
            if (pos.reported_at) {
                try {
                    var mins = Math.max(0, Math.round((Date.now() - new Date(pos.reported_at).getTime()) / 60000));
                    meta += mins === 0 ? ' · ahora' : ' · hace ' + mins + ' min';
                } catch (e) { /* se deja el texto base */ }
            }
            byId('position-meta').textContent = meta;
        }

        // Primer pintado con el estado incrustado por el servidor.
        render(@json($tracking));

        // Polling barato: cada ~27 s (nunca menos). El endpoint sale del caché de lectura y responde 304
        // cuando nada cambió, así que el polling no recalcula ni pesa. Si la pestaña está oculta, se salta
        // el ciclo para no gastar red.
        var POLL_MS = 27000;
        function poll() {
            if (document.hidden) { return; }
            fetch(stateUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-cache' })
                .then(function (res) {
                    if (res.status === 404 || res.status === 410) {
                        clearInterval(timer);
                        return null;
                    }
                    return res.ok ? res.json() : null;
                })
                .then(function (body) {
                    if (body && body.data) { render(body.data); }
                })
                .catch(function () { /* un fallo de red puntual se ignora; el próximo ciclo reintenta. */ });
        }
        var timer = setInterval(poll, POLL_MS);
    })();
</script>
</body>
</html>
