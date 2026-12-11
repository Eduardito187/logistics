/**
 * AI-004 — Narración / tour automático (capa CLIENTE). Script CLÁSICO global (no ESM), CERO CDN: consume el
 * payload de `GET /warehouse/nodes/{node}/ai/narration` (paradas con CLAVE de plantilla + params numéricos) y
 * las resuelve contra las plantillas EN (de es.json o de un diccionario pasado) para construir el texto. NO
 * genera prosa con un LLM: solo rellena placeholders `:nombre` con los números reales. Vuela la cámara del
 * gemelo a `location_ids` de cada parada.
 *
 * Uso:
 *   var tour = window.DismacAINarration.create(container, payload, {
 *       viewer: viewer,                              // { flyTo, highlight, clearHighlight }
 *       t: function (key) { return dictionary[key]; } // resuelve la plantilla EN→(idioma activo)
 *   });
 *   tour.play(); tour.next(); tour.prev(); tour.goTo(2);
 */
(function () {
    'use strict';

    function stopsOf(payload) {
        return payload && Array.isArray(payload.stops) ? payload.stops : [];
    }

    // Reemplaza los placeholders `:nombre` de una plantilla por los params (string|number). Determinista.
    function interpolate(template, params) {
        var text = String(template == null ? '' : template);
        var data = params || {};
        Object.keys(data).forEach(function (name) {
            text = text.split(':' + name).join(String(data[name]));
        });
        return text;
    }

    function create(container, payload, options) {
        var opts = options || {};
        var stops = stopsOf(payload);
        var viewer = opts.viewer || null;
        var resolve = typeof opts.t === 'function'
            ? opts.t
            : function (key) { return (opts.templates && opts.templates[key]) || key; };
        var index = 0;

        function textFor(key, params) {
            return interpolate(resolve(key), params);
        }

        function focusStop(stop) {
            if (!viewer || !stop) { return; }
            if (stop.location_ids && stop.location_ids.length && typeof viewer.flyTo === 'function') {
                if (typeof viewer.highlight === 'function') { viewer.highlight(stop.location_ids); }
                viewer.flyTo(stop.location_ids);
            } else if (typeof viewer.clearHighlight === 'function') {
                viewer.clearHighlight();
            }
        }

        function renderStop() {
            if (!container) { return; }
            container.textContent = '';
            var stop = stops[index];
            if (!stop) { return; }

            var title = document.createElement('h3');
            title.className = 'dismac-ai-tour__title';
            title.textContent = textFor(stop.title_key, {});
            container.appendChild(title);

            var ul = document.createElement('ul');
            ul.className = 'dismac-ai-tour__bullets';
            (stop.bullets || []).forEach(function (b) {
                var li = document.createElement('li');
                li.textContent = textFor(b.key, b.params);
                ul.appendChild(li);
            });
            container.appendChild(ul);

            var step = document.createElement('p');
            step.className = 'dismac-ai-tour__step';
            step.textContent = (index + 1) + ' / ' + stops.length;
            container.appendChild(step);

            focusStop(stop);
        }

        function goTo(i) {
            if (!stops.length) { return; }
            index = Math.max(0, Math.min(stops.length - 1, i | 0));
            renderStop();
        }

        return {
            play: function () { goTo(0); },
            next: function () { goTo(index + 1); },
            prev: function () { goTo(index - 1); },
            goTo: goTo,
            count: function () { return stops.length; },
            current: function () { return index; },
        };
    }

    window.DismacAINarration = { create: create, interpolate: interpolate };
})();
