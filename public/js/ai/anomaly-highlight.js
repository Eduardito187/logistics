/**
 * AI-002 — Detección de anomalías resaltada (capa CLIENTE). Script CLÁSICO global (no ESM), CERO CDN: solo
 * consume el payload de `GET /warehouse/nodes/{node}/ai/anomalies` y la API pública del gemelo
 * (`window.DismacWarehouse3D.mount(...)` → { highlight, clearHighlight, flyTo }) o del mapa. NO calcula nada:
 * el cómputo es del backend (determinista, por regla). Acá solo se pinta y se explica en lenguaje natural.
 *
 * Uso:
 *   var ai = window.DismacAIAnomalies;
 *   ai.apply(viewer, payload);               // resalta los bins y vuela a los más graves
 *   ai.render(document.getElementById('x'), payload, { onFocus: function (ids) { viewer.flyTo(ids); } });
 */
(function () {
    'use strict';

    // Paleta de ESTADO (daltonismo-safe, coherente con la skill dataviz y el gemelo 3D). El significado SIEMPRE
    // va con etiqueta de texto, nunca solo por color.
    var SEVERITY = {
        info: { color: '#257de0', rank: 0 },
        warning: { color: '#fbb315', rank: 1 },
        serious: { color: '#f18a59', rank: 2 },
        critical: { color: '#dc3c3d', rank: 3 },
    };

    function severityMeta(sev) {
        return SEVERITY[sev] || { color: '#64748b', rank: -1 };
    }

    function anomaliesOf(payload) {
        return payload && Array.isArray(payload.anomalies) ? payload.anomalies : [];
    }

    // Resalta en el visor todos los bins con anomalía y vuela a los más graves (si el visor lo soporta).
    function apply(viewer, payload) {
        if (!viewer || typeof viewer.highlight !== 'function') { return; }
        var items = anomaliesOf(payload).filter(function (a) { return a.location_id; });
        viewer.highlight(items.map(function (a) { return a.location_id; }));

        var top = items.slice().sort(function (a, b) {
            return severityMeta(b.severity).rank - severityMeta(a.severity).rank;
        }).slice(0, 5).map(function (a) { return a.location_id; });
        if (top.length && typeof viewer.flyTo === 'function') { viewer.flyTo(top); }
    }

    function clear(viewer) {
        if (viewer && typeof viewer.clearHighlight === 'function') { viewer.clearHighlight(); }
    }

    // Construye una lista legible de anomalías (bin por `code`, nunca UUID; motivo en lenguaje natural).
    function render(container, payload, options) {
        if (!container) { return; }
        var opts = options || {};
        var items = anomaliesOf(payload);
        container.textContent = '';

        if (!items.length) {
            var empty = document.createElement('p');
            empty.className = 'dismac-ai-empty';
            empty.textContent = opts.emptyText || 'No anomalies detected.';
            container.appendChild(empty);
            return;
        }

        var list = document.createElement('ul');
        list.className = 'dismac-ai-anomalies';
        items.forEach(function (a) {
            list.appendChild(anomalyRow(a, opts));
        });
        container.appendChild(list);
    }

    function anomalyRow(a, opts) {
        var meta = severityMeta(a.severity);
        var row = document.createElement('li');
        row.className = 'dismac-ai-anomaly dismac-ai-anomaly--' + String(a.severity || 'neutral');

        var dot = document.createElement('span');
        dot.className = 'dismac-ai-dot';
        dot.style.backgroundColor = meta.color;
        dot.setAttribute('aria-hidden', 'true');
        row.appendChild(dot);

        var body = document.createElement('div');
        body.className = 'dismac-ai-anomaly__body';

        var head = document.createElement('strong');
        head.textContent = (a.code || '') + ' · ' + String(a.severity || '');
        body.appendChild(head);

        var reason = document.createElement('span');
        reason.className = 'dismac-ai-anomaly__reason';
        reason.textContent = a.reason || '';
        body.appendChild(reason);

        row.appendChild(body);

        if (a.location_id && typeof opts.onFocus === 'function') {
            row.classList.add('is-clickable');
            row.addEventListener('click', function () { opts.onFocus([a.location_id]); });
        }
        return row;
    }

    window.DismacAIAnomalies = { apply: apply, clear: clear, render: render, SEVERITY: SEVERITY };
})();
