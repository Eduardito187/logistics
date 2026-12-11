/**
 * TR-009 — Comparar planes de carga (self-host, CERO CDN). Script CLÁSICO global: expone
 * `window.DismacTruck3DCompare`. Muestra DOS estrategias de carga lado a lado (p. ej. "más volumen" vs.
 * "mejor LIFO") con sus indicadores, y marca cuál gana en cada métrica, para que la oficina elija.
 *
 * Es solo cálculo + render DOM. Cada estrategia es un plan ya recibido (misma forma que el visor). Las
 * métricas comparadas: % de volumen usado, ocupación geométrica, % de peso, piezas fuera, destinos
 * completos y un PUNTAJE LIFO (0..1) que mide si lo que se entrega primero quedó más cerca de la puerta.
 *
 * Puntaje LIFO: se agrupan las cajas por parada, se promedia su posición longitudinal (x = cabina→puerta) y
 * se cuenta qué fracción de pares de paradas consecutivas quedan BIEN ordenados (la parada que se entrega
 * antes, con mayor x promedio = más cerca de la puerta). 1 = LIFO perfecto. Unidades: x en metros (del plan).
 */
(function () {
    'use strict';

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function pctTxt(frac) {
        return Math.round((typeof frac === 'number' ? frac : 0) * 100) + '%';
    }

    function unplacedUnits(plan) {
        var list = (plan && Array.isArray(plan.unplaced)) ? plan.unplaced : [];
        return list.reduce(function (acc, u) { return acc + (parseInt(u.qty, 10) || 0); }, 0);
    }

    // Puntaje LIFO 0..1 a partir de las cajas con parada. Sin paradas → null (no aplica).
    function lifoScore(plan) {
        var boxes = (plan && Array.isArray(plan.boxes)) ? plan.boxes : [];
        var sums = {}; // stop → { x: sumX, n: count }
        boxes.forEach(function (b) {
            if (typeof b.stop !== 'number' || typeof b.x !== 'number' || typeof b.l !== 'number') { return; }
            var s = sums[b.stop] = sums[b.stop] || { x: 0, n: 0 };
            s.x += b.x + b.l / 2;
            s.n += 1;
        });
        var stops = Object.keys(sums).map(Number).sort(function (a, b) { return a - b; });
        if (stops.length < 2) { return null; }
        var good = 0, pairs = 0;
        for (var i = 0; i < stops.length - 1; i++) {
            var early = sums[stops[i]].x / sums[stops[i]].n; // parada que se entrega antes
            var late = sums[stops[i + 1]].x / sums[stops[i + 1]].n;
            pairs++;
            if (early >= late) { good++; } // la parada anterior quedó más cerca de la puerta (mayor x)
        }
        return pairs > 0 ? good / pairs : null;
    }

    function destinations(plan) {
        var list = (plan && Array.isArray(plan.destinations)) ? plan.destinations : [];
        var complete = list.filter(function (d) { return !!d.complete; }).length;
        return { complete: complete, total: list.length };
    }

    /**
     * Métricas comparables de un plan.
     */
    function compute(plan) {
        plan = plan || {};
        var dest = destinations(plan);
        return {
            volumePct: typeof plan.volume_pct === 'number' ? plan.volume_pct : 0,
            geometricPct: typeof plan.geometric_utilization === 'number' ? plan.geometric_utilization : null,
            weightPct: typeof plan.weight_pct === 'number' ? plan.weight_pct : 0,
            piecesOut: unplacedUnits(plan),
            destComplete: dest.complete,
            destTotal: dest.total,
            lifo: lifoScore(plan),
        };
    }

    // Marca el ganador: dir=+1 mayor es mejor, dir=-1 menor es mejor.
    function winnerClass(a, b, dir, which) {
        if (a == null || b == null || a === b) { return ''; }
        var aWins = dir > 0 ? a > b : a < b;
        var isWinner = which === 'a' ? aWins : !aWins;
        return isWinner ? 'font-semibold text-green-600 dark:text-green-400' : '';
    }

    function cell(value, cls) {
        return '<td class="px-2 py-1 text-right ' + cls + '">' + esc(value) + '</td>';
    }

    /**
     * Pinta la comparación. labels = { a: 'Max volume', b: 'Best LIFO' }.
     */
    function render(container, planA, planB, labels, L) {
        if (!container) { return; }
        labels = labels || {};
        L = L || {};
        var a = compute(planA), b = compute(planB);
        var geoA = a.geometricPct == null ? '—' : pctTxt(a.geometricPct);
        var geoB = b.geometricPct == null ? '—' : pctTxt(b.geometricPct);
        var lifoA = a.lifo == null ? '—' : pctTxt(a.lifo);
        var lifoB = b.lifo == null ? '—' : pctTxt(b.lifo);

        var rows = ''
            + '<tr><td class="px-2 py-1 text-gray-500 dark:text-gray-400">' + esc(L.volume || 'Volume used') + '</td>'
            + cell(pctTxt(a.volumePct), winnerClass(a.volumePct, b.volumePct, 1, 'a'))
            + cell(pctTxt(b.volumePct), winnerClass(a.volumePct, b.volumePct, 1, 'b')) + '</tr>'
            + '<tr><td class="px-2 py-1 text-gray-500 dark:text-gray-400">' + esc(L.geometric || 'Box fill') + '</td>'
            + cell(geoA, winnerClass(a.geometricPct, b.geometricPct, 1, 'a'))
            + cell(geoB, winnerClass(a.geometricPct, b.geometricPct, 1, 'b')) + '</tr>'
            + '<tr><td class="px-2 py-1 text-gray-500 dark:text-gray-400">' + esc(L.lifo || 'LIFO score') + '</td>'
            + cell(lifoA, winnerClass(a.lifo, b.lifo, 1, 'a'))
            + cell(lifoB, winnerClass(a.lifo, b.lifo, 1, 'b')) + '</tr>'
            + '<tr><td class="px-2 py-1 text-gray-500 dark:text-gray-400">' + esc(L.piecesOut || 'Pieces out') + '</td>'
            + cell(a.piecesOut, winnerClass(a.piecesOut, b.piecesOut, -1, 'a'))
            + cell(b.piecesOut, winnerClass(a.piecesOut, b.piecesOut, -1, 'b')) + '</tr>'
            + '<tr><td class="px-2 py-1 text-gray-500 dark:text-gray-400">' + esc(L.destinations || 'Destinations complete') + '</td>'
            + cell(a.destComplete + '/' + a.destTotal, winnerClass(a.destComplete, b.destComplete, 1, 'a'))
            + cell(b.destComplete + '/' + b.destTotal, winnerClass(a.destComplete, b.destComplete, 1, 'b')) + '</tr>';

        container.innerHTML = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.title || 'Compare load plans') + '</h3>'
            + '<table class="mt-2 w-full text-sm">'
            + '<thead><tr class="text-xs uppercase tracking-wide text-gray-400">'
            + '<th class="px-2 py-1 text-left"></th>'
            + '<th class="px-2 py-1 text-right">' + esc(labels.a || (L.strategyVolume || 'Max volume')) + '</th>'
            + '<th class="px-2 py-1 text-right">' + esc(labels.b || (L.strategyLifo || 'Best LIFO')) + '</th>'
            + '</tr></thead><tbody>' + rows + '</tbody></table>';
    }

    window.DismacTruck3DCompare = { compute: compute, render: render };
})();
