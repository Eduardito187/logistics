/**
 * TR-010 — Export de hoja de estiba (self-host, CERO CDN). Script CLÁSICO global: expone
 * `window.DismacTruck3DSheet`. Genera una HOJA IMPRIMIBLE con el orden de carga por pieza (y, si se le pasa
 * el canvas del visor, una instantánea del 3D), lista para imprimir o guardar como PDF desde el navegador.
 *
 * Todo client-side: abre una ventana nueva con un documento HTML autocontenido (estilos en línea, sin CDN) y
 * lanza la impresión. También puede bajar una PNG de la escena 3D (canvas.toDataURL). Producto SIEMPRE por
 * nombre + SKU, nunca "bulto".
 *
 * GOTCHA de unidades: el plan trae las cajas en METROS y el cajón en CENTÍMETROS; la hoja muestra las
 * medidas de cada caja en metros (como el visor) y el detalle del cajón en cm (como la ficha del vehículo).
 */
(function () {
    'use strict';

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function fmt(v, d) {
        return typeof v === 'number' && isFinite(v) ? v.toFixed(d == null ? 2 : d) : '—';
    }

    function loadBoxes(plan) {
        var boxes = (plan && Array.isArray(plan.boxes)) ? plan.boxes.slice() : [];
        return boxes.sort(function (a, b) { return (a.order || 0) - (b.order || 0); });
    }

    // Intenta una instantánea PNG del canvas del visor. '' si no se puede (contexto sin preserveDrawingBuffer
    // o canvas vacío); la hoja simplemente no incluye imagen.
    function snapshot(canvasEl) {
        try {
            var canvas = canvasEl && canvasEl.querySelector ? canvasEl.querySelector('canvas') : null;
            if (!canvas || typeof canvas.toDataURL !== 'function') { return ''; }
            return canvas.toDataURL('image/png');
        } catch (e) {
            return '';
        }
    }

    // Construye el HTML autocontenido de la hoja.
    function buildHtml(plan, canvasEl, L) {
        L = L || {};
        var v = (plan && plan.vehicle) || {};
        var boxes = loadBoxes(plan);
        var img = snapshot(canvasEl);

        var rows = boxes.map(function (b) {
            var dims = fmt(b.l) + ' × ' + fmt(b.w) + ' × ' + fmt(b.h) + ' m' + (b.rotated ? ' (' + esc(L.rotated || 'rotated') + ')' : '');
            var weight = typeof b.weight_kg === 'number' && b.weight_kg > 0 ? fmt(b.weight_kg, 2) + ' kg' : '—';
            var dest = b.destination ? esc(b.destination) + (typeof b.stop === 'number' ? ' (#' + esc(b.stop) + ')' : '') : '—';
            return '<tr>'
                + '<td class="n">' + esc(b.order) + '</td>'
                + '<td>' + esc(b.label) + ' <span class="sku">' + esc(b.sku) + '</span></td>'
                + '<td>' + dims + '</td>'
                + '<td class="r">' + weight + '</td>'
                + '<td>' + dest + '</td>'
                + '</tr>';
        }).join('');

        var unplaced = ((plan && Array.isArray(plan.unplaced)) ? plan.unplaced : []).map(function (u) {
            return '<li>' + esc(u.label) + ' <span class="sku">' + esc(u.sku) + '</span> ×' + esc(u.qty) + '</li>';
        }).join('');

        var cargo = (typeof v.cargo_l_cm === 'number')
            ? fmt(v.cargo_l_cm, 0) + ' × ' + fmt(v.cargo_w_cm, 0) + ' × ' + fmt(v.cargo_h_cm, 0) + ' cm'
            : '—';

        var style = 'body{font-family:Arial,Helvetica,sans-serif;color:#111;margin:24px;}'
            + 'h1{font-size:18px;margin:0 0 4px;}h2{font-size:13px;margin:16px 0 6px;color:#444;}'
            + '.meta{font-size:12px;color:#555;margin-bottom:12px;}'
            + '.kpis{display:flex;gap:16px;font-size:12px;margin:8px 0 12px;}'
            + '.kpis b{display:block;font-size:16px;color:#111;}'
            + 'table{width:100%;border-collapse:collapse;font-size:12px;}'
            + 'th,td{border:1px solid #ccc;padding:4px 6px;text-align:left;}'
            + 'th{background:#f3f4f6;}td.n,td.r{text-align:right;}td.n{width:36px;font-weight:bold;}'
            + '.sku{color:#777;}ul{font-size:12px;}img{max-width:100%;border:1px solid #ccc;margin-top:8px;}'
            + '@media print{body{margin:0;}button{display:none;}}';

        var volPct = Math.round((plan && plan.volume_pct || 0) * 100);
        var wPct = Math.round((plan && plan.weight_pct || 0) * 100);

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            + '<title>' + esc(L.title || 'Stowage sheet') + '</title><style>' + style + '</style></head><body>'
            + '<h1>' + esc(L.title || 'Stowage sheet') + '</h1>'
            + '<div class="meta">' + esc(L.vehicle || 'Vehicle') + ': <b>' + esc(v.plate || '—') + '</b> · '
            + esc(L.cargoBox || 'Cargo box') + ': ' + cargo + ' · '
            + esc(L.date || 'Date') + ': ' + esc((plan && plan.plan_date) || '—') + '</div>'
            + '<div class="kpis">'
            + '<span>' + esc(L.volume || 'Volume') + '<b>' + volPct + '%</b></span>'
            + '<span>' + esc(L.weight || 'Weight') + '<b>' + wPct + '%</b></span>'
            + '<span>' + esc(L.pieces || 'Pieces') + '<b>' + boxes.length + '</b></span>'
            + '</div>'
            + (img ? '<img src="' + img + '" alt="3D" />' : '')
            + '<h2>' + esc(L.loadingOrder || 'Loading order') + '</h2>'
            + '<table><thead><tr>'
            + '<th>#</th><th>' + esc(L.product || 'Product') + '</th><th>' + esc(L.dimensions || 'Dimensions') + '</th>'
            + '<th>' + esc(L.weight || 'Weight') + '</th><th>' + esc(L.destination || 'Destination') + '</th>'
            + '</tr></thead><tbody>' + (rows || '<tr><td colspan="5">—</td></tr>') + '</tbody></table>'
            + (unplaced ? '<h2>' + esc(L.notFitting || 'Packages that do not fit') + '</h2><ul>' + unplaced + '</ul>' : '')
            + '<button onclick="window.print()" style="margin-top:16px;padding:8px 16px;">' + esc(L.print || 'Print') + '</button>'
            + '</body></html>';
    }

    /**
     * Abre la hoja en una ventana nueva y lanza la impresión. Si el navegador bloquea el popup, devuelve
     * false (la vista puede avisar). canvasEl: el contenedor del visor (opcional) para la instantánea.
     */
    function open(plan, canvasEl, L) {
        var html = buildHtml(plan, canvasEl, L);
        var win = window.open('', '_blank');
        if (!win) { return false; }
        win.document.open();
        win.document.write(html);
        win.document.close();
        // Deja que el navegador pinte (y cargue la imagen) antes de imprimir.
        win.focus();
        setTimeout(function () { try { win.print(); } catch (e) { /* el usuario imprime a mano */ } }, 400);
        return true;
    }

    window.DismacTruck3DSheet = { open: open, buildHtml: buildHtml };
})();
