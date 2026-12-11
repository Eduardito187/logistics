/**
 * AI-001 — Auto-slotting visualizado (capa CLIENTE). Script CLÁSICO global (no ESM), CERO CDN: consume el
 * payload de `GET /warehouse/nodes/{node}/ai/slotting-plan` y la API pública del gemelo
 * (`{ highlight, flyTo, clearHighlight }`). NO calcula nada: el "antes/después" lo decide el backend por
 * regla (rotación/ABC + cercanía a la salida). Acá solo se pinta origen→destino y se lista.
 *
 * Uso:
 *   var ai = window.DismacAISlotting;
 *   ai.previewMove(viewer, move);             // resalta origen y destino y vuela a ambos
 *   ai.render(container, payload, { onPreview: function (move) { ai.previewMove(viewer, move); } });
 */
(function () {
    'use strict';

    var FROM_COLOR = '#dc3c3d'; // rojo: dónde está hoy (lejos del muelle)
    var TO_COLOR = '#0aac23';   // verde: dónde debería ir (más cerca)

    function movesOf(payload) {
        return payload && Array.isArray(payload.moves) ? payload.moves : [];
    }

    // Resalta el bin de origen y el de destino de una sugerencia y encuadra ambos.
    function previewMove(viewer, move) {
        if (!viewer || !move || typeof viewer.highlight !== 'function') { return; }
        var ids = [];
        if (move.from && move.from.location_id) { ids.push(move.from.location_id); }
        if (move.to && move.to.location_id) { ids.push(move.to.location_id); }
        viewer.highlight(ids);
        if (ids.length && typeof viewer.flyTo === 'function') { viewer.flyTo(ids); }
    }

    function clear(viewer) {
        if (viewer && typeof viewer.clearHighlight === 'function') { viewer.clearHighlight(); }
    }

    // Lista las sugerencias con su "antes/después" (distancias en metros) y el producto «Nombre (SKU)».
    function render(container, payload, options) {
        if (!container) { return; }
        var opts = options || {};
        var moves = movesOf(payload);
        container.textContent = '';

        if (!moves.length) {
            var empty = document.createElement('p');
            empty.className = 'dismac-ai-empty';
            empty.textContent = opts.emptyText || 'No slotting suggestions right now.';
            container.appendChild(empty);
            return;
        }

        var list = document.createElement('ul');
        list.className = 'dismac-ai-slotting';
        moves.forEach(function (move) { list.appendChild(moveRow(move, opts)); });
        container.appendChild(list);
    }

    function moveRow(move, opts) {
        var row = document.createElement('li');
        row.className = 'dismac-ai-move';

        var head = document.createElement('strong');
        head.textContent = (move.product || '') + ' · class ' + (move.rotation_class || '');
        row.appendChild(head);

        var path = document.createElement('span');
        path.className = 'dismac-ai-move__path';
        path.appendChild(badge(move.from, FROM_COLOR));
        var arrow = document.createElement('span');
        arrow.className = 'dismac-ai-move__arrow';
        arrow.textContent = ' → ';
        path.appendChild(arrow);
        path.appendChild(badge(move.to, TO_COLOR));
        row.appendChild(path);

        var reason = document.createElement('span');
        reason.className = 'dismac-ai-move__reason';
        reason.textContent = move.reason || '';
        row.appendChild(reason);

        if (typeof opts.onPreview === 'function') {
            row.classList.add('is-clickable');
            row.addEventListener('click', function () { opts.onPreview(move); });
        }
        return row;
    }

    function badge(endpoint, color) {
        var span = document.createElement('span');
        span.className = 'dismac-ai-move__bin';
        span.style.borderColor = color;
        var code = endpoint && endpoint.code ? endpoint.code : '?';
        var dist = endpoint && typeof endpoint.distance_m === 'number' ? ' (' + endpoint.distance_m + 'm)' : '';
        span.textContent = code + dist;
        return span;
    }

    window.DismacAISlotting = { previewMove: previewMove, clear: clear, render: render };
})();
