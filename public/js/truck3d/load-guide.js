/**
 * TR-006 — Guía de carga/descarga paso a paso (self-host, CERO CDN). Script CLÁSICO global: expone
 * `window.DismacTruck3DGuide.create(opts)`. Arma, a partir del plan ya recibido, una lista NUMERADA (pieza
 * 1, 2, 3…) para que el preparador cargue (o descargue) el camión en orden, con la posición de cada bulto y
 * una casilla que se tilda al completarlo (emula el tilde por escaneo mientras no haya loading scan).
 *
 * No dibuja en 3D: es un panel DOM. Al hacer clic en un paso avisa por `onStep(order)` para que la vista
 * mueva la secuencia del visor a esa pieza (viewer.setLoadStep). La CARGA va en orden ascendente (1→N, lo
 * primero al fondo); la DESCARGA en orden inverso (N→1, lo último cargado sale primero = LIFO).
 *
 * GOTCHA de unidades: el plan trae las cajas en METROS y el cajón del vehículo en CENTÍMETROS; aquí solo se
 * usan para describir la posición (profundidad desde la cabina, lado, nivel), nunca se mezclan sin convertir.
 * Producto SIEMPRE por nombre + SKU, nunca "bulto".
 */
(function () {
    'use strict';

    // Escapa texto para insertarlo como HTML.
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function num(v) {
        return typeof v === 'number' && isFinite(v) ? v : 0;
    }

    // Cajas dibujables del plan, ordenadas por orden de carga (mismo criterio que el visor).
    function loadBoxes(plan) {
        var boxes = (plan && Array.isArray(plan.boxes)) ? plan.boxes.slice() : [];
        return boxes.filter(function (b) {
            return b && typeof b.l === 'number' && typeof b.w === 'number' && typeof b.h === 'number'
                && b.l > 0 && b.w > 0 && b.h > 0;
        }).sort(function (a, b) { return (a.order || 0) - (b.order || 0); });
    }

    function create(opts) {
        opts = opts || {};
        var container = opts.container;
        var onStep = typeof opts.onStep === 'function' ? opts.onStep : function () {};
        var L = opts.labels || {};
        if (!container) { return null; }

        var mode = 'load'; // 'load' | 'unload'
        var boxes = []; // cajas en orden de carga (asc)
        var done = {}; // order → true (tildadas por el preparador)

        // Describe la posición de una caja en lenguaje del preparador: profundidad desde la cabina (x),
        // lado (y respecto al ancho del cajón) y nivel (z). El plan va en metros; el cajón en cm → a metros.
        function positionText(box, vehicle) {
            var depth = num(box.x) + num(box.l) / 2; // centro, en metros desde la cabina (x=0)
            var cargoWidthM = vehicle && typeof vehicle.cargo_w_cm === 'number' ? vehicle.cargo_w_cm / 100 : 0;
            var centerY = num(box.y) + num(box.w) / 2;
            var side = L.sideCenter || 'center';
            if (cargoWidthM > 0) {
                var frac = centerY / cargoWidthM;
                if (frac < 0.38) { side = L.sideLeft || 'left'; }
                else if (frac > 0.62) { side = L.sideRight || 'right'; }
            }
            var level = num(box.z) <= 0.02 ? (L.levelFloor || 'floor') : (L.levelStacked || 'stacked');
            var depthTxt = (L.depth || 'depth') + ' ' + depth.toFixed(2) + ' m';
            return depthTxt + ' · ' + side + ' · ' + level;
        }

        // Pasos según el modo: carga asc, descarga desc.
        function steps() {
            return mode === 'unload' ? boxes.slice().reverse() : boxes.slice();
        }

        function render(vehicle) {
            var list = steps();
            var total = boxes.length;
            var doneCount = 0;
            for (var k in done) { if (done[k]) { doneCount++; } }

            var title = mode === 'unload' ? (L.unloadTitle || 'Unloading guide') : (L.loadTitle || 'Loading guide');
            var hint = mode === 'unload'
                ? (L.unloadHint || 'Unload in this order; the last loaded comes out first (LIFO).')
                : (L.loadHint || 'Load in this order; place the first ones at the back.');

            var html = '<div class="flex items-center justify-between gap-2">'
                + '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(title) + '</h3>'
                + '<div class="inline-flex rounded-lg border border-gray-200 dark:border-white/10 text-xs overflow-hidden">'
                + '<button type="button" data-mode="load" class="px-2 py-1 ' + (mode === 'load' ? 'bg-primary-600 text-white' : 'text-gray-500 dark:text-gray-400') + '">' + esc(L.load || 'Load') + '</button>'
                + '<button type="button" data-mode="unload" class="px-2 py-1 ' + (mode === 'unload' ? 'bg-primary-600 text-white' : 'text-gray-500 dark:text-gray-400') + '">' + esc(L.unload || 'Unload') + '</button>'
                + '</div></div>'
                + '<p class="mt-1 text-xs text-gray-400">' + esc(hint) + '</p>';

            if (!total) {
                html += '<p class="mt-2 text-sm text-gray-500 dark:text-gray-400">' + esc(L.empty || 'No packages to load.') + '</p>';
                container.innerHTML = html;
                bind(vehicle);
                return;
            }

            html += '<div class="mt-2 text-xs text-gray-500 dark:text-gray-400">'
                + esc((L.progress || ':done of :total done').replace(':done', doneCount).replace(':total', total)) + '</div>'
                + '<ol class="mt-2 max-h-72 space-y-1 overflow-y-auto text-sm">';
            list.forEach(function (b, i) {
                var order = b.order || (i + 1);
                var isDone = !!done[order];
                var dest = b.destination ? ' <span class="text-gray-400">→ ' + esc(b.destination) + '</span>' : '';
                html += '<li class="flex items-start gap-2 ' + (isDone ? 'opacity-60' : '') + '">'
                    + '<input type="checkbox" data-done="' + esc(order) + '" ' + (isDone ? 'checked' : '')
                    + ' class="mt-0.5 rounded border-gray-300 text-primary-600 dark:border-white/10 dark:bg-gray-800" />'
                    + '<button type="button" data-step="' + esc(order) + '" class="flex-1 text-left">'
                    + '<span class="font-mono text-gray-400">' + esc(i + 1) + '.</span> '
                    + '<span class="' + (isDone ? 'line-through' : '') + '">' + esc(b.label) + ' <span class="text-gray-400">· ' + esc(b.sku) + '</span>' + dest + '</span>'
                    + '<span class="block text-xs text-gray-400">' + esc(positionText(b, vehicle)) + '</span>'
                    + '</button></li>';
            });
            html += '</ol>';
            container.innerHTML = html;
            bind(vehicle);
        }

        function bind(vehicle) {
            container.querySelectorAll('button[data-mode]').forEach(function (btn) {
                btn.addEventListener('click', function () { mode = btn.getAttribute('data-mode'); render(vehicle); });
            });
            container.querySelectorAll('button[data-step]').forEach(function (btn) {
                btn.addEventListener('click', function () { onStep(parseInt(btn.getAttribute('data-step'), 10) || 0); });
            });
            container.querySelectorAll('input[data-done]').forEach(function (chk) {
                chk.addEventListener('change', function () {
                    var k = parseInt(chk.getAttribute('data-done'), 10) || 0;
                    done[k] = chk.checked;
                    render(vehicle);
                });
            });
        }

        return {
            // Reconstruye la guía para un plan nuevo (resetea los tildes).
            build: function (plan) {
                boxes = loadBoxes(plan);
                done = {};
                render(plan ? plan.vehicle : null);
            },
            // Modo de la guía desde fuera (carga/descarga).
            setMode: function (m) { mode = m === 'unload' ? 'unload' : 'load'; },
        };
    }

    window.DismacTruck3DGuide = { create: create };
})();
