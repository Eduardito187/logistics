/**
 * GW-013 — Comparar en el tiempo (diff A vs B) del gemelo (submódulo del visor).
 *
 * Complementa el "Compare with now" ya existente (instante pasado vs VIVO) permitiendo comparar DOS instantes
 * cualesquiera A y B del MISMO nodo (p. ej. inicio vs fin de turno) usando el endpoint de escena con `?at=`
 * (la vista trae cada layout con $wire.layoutAt y nos pasa los dos objetos ya resueltos). Resalta por bin lo
 * que GANÓ stock de A a B (verde), lo que PERDIÓ (rojo) o lo que cambió de mezcla a igual cantidad (azul),
 * reutilizando el mismo código de colores que el visor (showDiff).
 *
 * Este submódulo es LÓGICA PURA + orquestación delgada: no toca la escena 3D directamente, solo llama a
 * `viewer.showDiff` / `viewer.clearDiff` (API pública del dominio). Sin dependencia de THREE → testeable en Node.
 *
 * API: create({ viewer, onSummary }) -> { compare(layoutA, layoutB), clear }.
 */
(function () {
    'use strict';

    // Mapa location_id -> { qty, skus } de un layout. Función PURA.
    function occByLocation(layout) {
        var m = {};
        var bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
        for (var i = 0; i < bins.length; i++) {
            var b = bins[i];
            if (b.location_id == null) { continue; }
            m[b.location_id] = {
                qty: typeof b.occupied_qty === 'number' ? b.occupied_qty : 0,
                skus: typeof b.distinct_skus === 'number' ? b.distinct_skus : 0,
            };
        }
        return m;
    }

    // Diferencia A -> B por bin: entered (ganó unidades), left (perdió), changed (igual cantidad, otra mezcla).
    // Devuelve { changes:[{ location_id, state }], gained, lost, changed }. Función PURA (testeable en Node).
    function computeDiff(layoutA, layoutB) {
        var a = occByLocation(layoutA);
        var b = occByLocation(layoutB);
        var ids = {};
        var k;
        for (k in a) { if (Object.prototype.hasOwnProperty.call(a, k)) { ids[k] = true; } }
        for (k in b) { if (Object.prototype.hasOwnProperty.call(b, k)) { ids[k] = true; } }
        var changes = [];
        var gained = 0;
        var lost = 0;
        var changed = 0;
        for (var id in ids) {
            if (!Object.prototype.hasOwnProperty.call(ids, id)) { continue; }
            var pa = a[id] || { qty: 0, skus: 0 };
            var pb = b[id] || { qty: 0, skus: 0 };
            if (pb.qty > pa.qty) { changes.push({ location_id: id, state: 'entered' }); gained++; }
            else if (pb.qty < pa.qty) { changes.push({ location_id: id, state: 'left' }); lost++; }
            else if (pb.skus !== pa.skus) { changes.push({ location_id: id, state: 'changed' }); changed++; }
        }
        return { changes: changes, gained: gained, lost: lost, changed: changed };
    }

    function create(opts) {
        opts = opts || {};
        var viewer = opts.viewer;
        var onSummary = typeof opts.onSummary === 'function' ? opts.onSummary : function () {};

        // Compara dos layouts ya resueltos y pinta el diff en la escena; informa el resumen a la vista.
        function compare(layoutA, layoutB) {
            var d = computeDiff(layoutA, layoutB);
            if (viewer && typeof viewer.showDiff === 'function') { viewer.showDiff(d.changes); }
            onSummary(d);
            return d;
        }

        function clear() {
            if (viewer && typeof viewer.clearDiff === 'function') { viewer.clearDiff(); }
        }

        return { compare: compare, clear: clear };
    }

    if (typeof window !== 'undefined') { window.DismacWarehouse3DTimeDiff = { create: create }; }
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { occByLocation: occByLocation, computeDiff: computeDiff, create: create };
    }
})();
