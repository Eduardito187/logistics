/**
 * TR-007 — Paletizado (self-host, CERO CDN). Script CLÁSICO global: expone `window.DismacTruck3DPallets`.
 * Agrupa las cajas ya ubicadas del plan en TARIMAS (pallets) y distingue lo que queda SUELTO, para ver la
 * carga mezclando bultos sueltos y tarimas armadas.
 *
 * Algoritmo (determinista) ESPEJO del dominio `Logistics\Planning\Domain\Packing\Palletizer`: divide el
 * piso del cajón en una grilla de celdas del tamaño de la huella de la tarima; cada caja se asigna a la
 * celda que contiene el centro de su huella; una celda con cajas es una tarima. Una caja cuya huella no
 * entra en la tarima (ni girada) queda suelta.
 *
 * GOTCHA de unidades: el visor trabaja en METROS, así que ESTE módulo usa metros (huella 1.20×1.00 m, altura
 * máx. 1.80 m), mientras que el dominio PHP usa centímetros (120×100 cm, 180 cm). Son el mismo criterio en
 * distinta unidad. Producto SIEMPRE por nombre + SKU, nunca "bulto".
 */
(function () {
    'use strict';

    // Huella y altura de tarima por defecto, en METROS (el visor trabaja en metros).
    var FOOTPRINT_L = 1.20;
    var FOOTPRINT_W = 1.00;
    var MAX_STACK_H = 1.80;
    var EPS = 0.0001;

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function drawable(b) {
        return b && typeof b.x === 'number' && typeof b.y === 'number' && typeof b.z === 'number'
            && typeof b.l === 'number' && typeof b.w === 'number' && typeof b.h === 'number'
            && b.l > 0 && b.w > 0 && b.h > 0;
    }

    // ¿La huella de la caja entra en la tarima, recta o girada 90°?
    function fitsFootprint(b, fl, fw) {
        var straight = b.l <= fl + EPS && b.w <= fw + EPS;
        var rotated = b.w <= fl + EPS && b.l <= fw + EPS;
        return straight || rotated;
    }

    /**
     * Agrupa las cajas del plan en tarimas. Devuelve { pallets, loose }.
     *   pallet = { index, x, y, l, w, stack_h, weight_kg, over_height, boxes:[...] } (metros / kg)
     *   loose  = [box, ...]
     */
    function compute(plan, footprintL, footprintW, maxStackH) {
        var fl = footprintL > 0 ? footprintL : FOOTPRINT_L;
        var fw = footprintW > 0 ? footprintW : FOOTPRINT_W;
        var mh = maxStackH > 0 ? maxStackH : MAX_STACK_H;
        var boxes = (plan && Array.isArray(plan.boxes)) ? plan.boxes.filter(drawable) : [];

        var cells = {};
        var loose = [];
        boxes.forEach(function (b) {
            if (!fitsFootprint(b, fl, fw)) { loose.push(b); return; }
            var cx = b.x + b.l / 2, cy = b.y + b.w / 2;
            var col = Math.floor(cx / fl), row = Math.floor(cy / fw);
            var key = col + ':' + row;
            (cells[key] = cells[key] || { col: col, row: row, boxes: [] }).boxes.push(b);
        });

        // Orden estable: por fila (y) y luego columna (x).
        var keys = Object.keys(cells).sort(function (a, b) {
            var ca = cells[a], cb = cells[b];
            return ca.row - cb.row || ca.col - cb.col;
        });

        var pallets = keys.map(function (key, i) {
            var cell = cells[key];
            var minX = null, minY = null, topZ = 0, weight = 0;
            cell.boxes.forEach(function (b) {
                minX = minX === null ? b.x : Math.min(minX, b.x);
                minY = minY === null ? b.y : Math.min(minY, b.y);
                topZ = Math.max(topZ, b.z + b.h);
                weight += (typeof b.weight_kg === 'number' ? b.weight_kg : 0);
            });
            var ordered = cell.boxes.slice().sort(function (a, b) { return (a.order || 0) - (b.order || 0); });
            return {
                index: i + 1,
                x: minX || 0, y: minY || 0, l: fl, w: fw,
                stack_h: topZ,
                weight_kg: Math.round(weight * 1000) / 1000,
                over_height: topZ > mh + EPS,
                boxes: ordered,
            };
        });

        return { pallets: pallets, loose: loose };
    }

    // Pinta el panel resumen de paletizado.
    function renderSummary(container, result, L) {
        if (!container) { return; }
        L = L || {};
        var pallets = result.pallets, loose = result.loose;
        var html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.title || 'Palletizing') + '</h3>';
        if (!pallets.length && !loose.length) {
            container.innerHTML = html + '<p class="mt-2 text-sm text-gray-500 dark:text-gray-400">' + esc(L.empty || 'No packages to palletize.') + '</p>';
            return;
        }
        html += '<p class="mt-1 text-xs text-gray-400">'
            + esc((L.summary || ':pallets pallet(s), :loose loose package(s).')
                .replace(':pallets', pallets.length).replace(':loose', loose.length)) + '</p>'
            + '<ul class="mt-2 max-h-56 space-y-1 overflow-y-auto text-sm">';
        pallets.forEach(function (p) {
            var warn = p.over_height
                ? ' <span class="text-amber-600 dark:text-amber-400">' + esc(L.overHeight || 'over height') + '</span>'
                : '';
            html += '<li class="flex items-center justify-between gap-2 text-gray-700 dark:text-gray-200">'
                + '<span><span class="font-mono text-gray-400">P' + esc(p.index) + '.</span> '
                + esc((L.palletLine || ':boxes box(es) · :h m · :kg kg')
                    .replace(':boxes', p.boxes.length)
                    .replace(':h', p.stack_h.toFixed(2))
                    .replace(':kg', p.weight_kg.toFixed(1))) + '</span>' + warn + '</li>';
        });
        html += '</ul>';
        container.innerHTML = html;
    }

    window.DismacTruck3DPallets = {
        compute: compute,
        renderSummary: renderSummary,
        FOOTPRINT_L: FOOTPRINT_L,
        FOOTPRINT_W: FOOTPRINT_W,
        MAX_STACK_H: MAX_STACK_H,
    };
})();
