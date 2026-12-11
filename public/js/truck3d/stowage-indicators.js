/**
 * TR-008 — Indicadores de la estiba (self-host, CERO CDN). Script CLÁSICO global: expone
 * `window.DismacTruck3DIndicators`. Resume el estado de la carga en una tira de KPIs: % de volumen usado
 * (sobre capacidad), % de peso, piezas FUERA (que no entraron), ocupación GEOMÉTRICA real del cajón y un
 * chip de balance del centro de gravedad (adelante/atrás, izquierda/derecha).
 *
 * Es solo cálculo + render DOM (no dibuja en 3D): consume el plan ya recibido (datos del servidor:
 * volume_pct, weight_pct, geometric_utilization, metrics y unplaced). Complementa los paneles existentes con
 * una vista compacta de un vistazo. Texto en inglés (lo traduce es.json).
 */
(function () {
    'use strict';

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function pct(frac) {
        return Math.round((typeof frac === 'number' ? frac : 0) * 100);
    }

    // Unidades que no entraron (overflow + sin medidas).
    function unplacedUnits(plan) {
        var list = (plan && Array.isArray(plan.unplaced)) ? plan.unplaced : [];
        return list.reduce(function (acc, u) { return acc + (parseInt(u.qty, 10) || 0); }, 0);
    }

    /**
     * Extrae los indicadores del plan. Devuelve un objeto plano, listo para render o para un gráfico.
     */
    function compute(plan) {
        plan = plan || {};
        var m = plan.metrics || {};
        return {
            volumePct: typeof plan.volume_pct === 'number' ? plan.volume_pct : 0,
            weightPct: typeof plan.weight_pct === 'number' ? plan.weight_pct : 0,
            geometricPct: typeof plan.geometric_utilization === 'number' ? plan.geometric_utilization : null,
            piecesOut: unplacedUnits(plan),
            cgLength: typeof m.cg_length_fraction === 'number' ? m.cg_length_fraction : null,
            cgWidth: typeof m.cg_width_fraction === 'number' ? m.cg_width_fraction : null,
            overVolume: (plan.volume_pct || 0) > 1,
            overWeight: (plan.weight_pct || 0) > 1,
        };
    }

    // Un chip de KPI: valor grande + etiqueta chica; color de alerta si over=true.
    function chip(value, label, over) {
        var cls = over ? 'text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-100';
        return '<div class="rounded-lg border border-gray-200 dark:border-white/10 px-3 py-2 text-center">'
            + '<div class="text-lg font-semibold ' + cls + '">' + esc(value) + '</div>'
            + '<div class="text-[11px] uppercase tracking-wide text-gray-400">' + esc(label) + '</div></div>';
    }

    // Chip de balance del CG: "centered" / "toward front|rear" etc. a partir de la fracción 0..1.
    function balanceText(fracLen, fracWid, L) {
        var parts = [];
        if (typeof fracLen === 'number') {
            if (fracLen > 0.6) { parts.push(L.towardRear || 'rear'); }
            else if (fracLen < 0.4) { parts.push(L.towardFront || 'front'); }
        }
        if (typeof fracWid === 'number') {
            if (fracWid > 0.6) { parts.push(L.towardRight || 'right'); }
            else if (fracWid < 0.4) { parts.push(L.towardLeft || 'left'); }
        }
        return parts.length ? parts.join(' · ') : (L.centered || 'centered');
    }

    function render(container, data, L) {
        if (!container) { return; }
        L = L || {};
        var geo = data.geometricPct === null ? '—' : pct(data.geometricPct) + '%';
        var offBalance = (typeof data.cgLength === 'number' && (data.cgLength < 0.4 || data.cgLength > 0.6))
            || (typeof data.cgWidth === 'number' && (data.cgWidth < 0.4 || data.cgWidth > 0.6));

        var html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.title || 'Stowage indicators') + '</h3>'
            + '<div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">'
            + chip(pct(data.volumePct) + '%', L.volume || 'Volume', data.overVolume)
            + chip(pct(data.weightPct) + '%', L.weight || 'Weight', data.overWeight)
            + chip(geo, L.geometric || 'Box fill', false)
            + chip(String(data.piecesOut), L.piecesOut || 'Pieces out', data.piecesOut > 0)
            + '</div>'
            + '<div class="mt-2 text-xs ' + (offBalance ? 'text-amber-600 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400') + '">'
            + esc(L.balance || 'Balance') + ': ' + esc(balanceText(data.cgLength, data.cgWidth, L)) + '</div>';
        container.innerHTML = html;
    }

    window.DismacTruck3DIndicators = { compute: compute, render: render };
})();
