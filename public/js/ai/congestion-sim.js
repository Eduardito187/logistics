/**
 * AI-003 — Gemelo predictivo / simulación de congestión (capa CLIENTE). Script CLÁSICO global (no ESM),
 * CERO CDN: consume el payload de `GET /warehouse/nodes/{node}/ai/congestion` y lo dibuja. NO calcula nada:
 * la estimación (determinista, por regla; NO un pronóstico) viene del backend. Siempre se rotula como
 * ESTIMACIÓN. Puede resaltar los bins de un pasillo si se le pasa un índice pasillo→location_ids.
 *
 * Uso:
 *   var ai = window.DismacAICongestion;
 *   ai.render(container, payload, { window: 'midday_peak' });
 */
(function () {
    'use strict';

    // Paleta de nivel (coherente con dataviz/estado; el nivel SIEMPRE va con etiqueta de texto).
    var LEVEL = {
        low: '#0aac23',
        moderate: '#fbb315',
        high: '#f18a59',
        critical: '#dc3c3d',
    };

    function levelColor(level) {
        return LEVEL[level] || '#64748b';
    }

    function aislesOf(payload) {
        return payload && Array.isArray(payload.aisles) ? payload.aisles : [];
    }

    // Filtra a una ventana (si se pide) y ordena por índice desc.
    function forWindow(rows, windowName) {
        var filtered = windowName ? rows.filter(function (r) { return r.window === windowName; }) : rows;
        return filtered.slice().sort(function (a, b) { return (b.congestion_index || 0) - (a.congestion_index || 0); });
    }

    // Dibuja barras de congestión por pasillo. `options.window` acota a una ventana horaria.
    function render(container, payload, options) {
        if (!container) { return; }
        var opts = options || {};
        container.textContent = '';

        var tag = document.createElement('p');
        tag.className = 'dismac-ai-estimate-tag';
        tag.textContent = opts.estimateText || 'Rule-based estimate, not a forecast.';
        container.appendChild(tag);

        var rows = forWindow(aislesOf(payload), opts.window);
        if (!rows.length) {
            var empty = document.createElement('p');
            empty.className = 'dismac-ai-empty';
            empty.textContent = opts.emptyText || 'No congestion data.';
            container.appendChild(empty);
            return;
        }

        var maxIndex = rows.reduce(function (m, r) { return Math.max(m, r.congestion_index || 0); }, 0) || 1;
        var list = document.createElement('ul');
        list.className = 'dismac-ai-congestion';
        rows.forEach(function (r) { list.appendChild(aisleRow(r, maxIndex, opts)); });
        container.appendChild(list);
    }

    function aisleRow(r, maxIndex, opts) {
        var row = document.createElement('li');
        row.className = 'dismac-ai-aisle dismac-ai-aisle--' + String(r.level || 'neutral');

        var label = document.createElement('span');
        label.className = 'dismac-ai-aisle__label';
        label.textContent = 'Aisle ' + (r.aisle || '?') + ' · ' + String(r.level || '');
        row.appendChild(label);

        var track = document.createElement('span');
        track.className = 'dismac-ai-aisle__track';
        var bar = document.createElement('span');
        bar.className = 'dismac-ai-aisle__bar';
        var pct = Math.max(2, Math.min(100, Math.round(((r.congestion_index || 0) / maxIndex) * 100)));
        bar.style.width = pct + '%';
        bar.style.backgroundColor = levelColor(r.level);
        track.appendChild(bar);
        row.appendChild(track);

        if (typeof opts.onFocus === 'function' && r.aisle) {
            row.classList.add('is-clickable');
            row.addEventListener('click', function () { opts.onFocus(r.aisle); });
        }
        return row;
    }

    window.DismacAICongestion = { render: render, LEVEL: LEVEL };
})();
