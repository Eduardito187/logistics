/**
 * Tests de LÓGICA PURA de los submódulos del gemelo 3D (GW-006 ops, GW-013 time-diff). Corren en Node:
 *   node public/js/warehouse3d/__tests__/submodules.pure.test.cjs
 *
 * Los submódulos son scripts CLÁSICOS de navegador (se cargan por <script src> y exponen window.*), pero el
 * package es ESM ("type":"module"), así que no se pueden `require()` directo. Este test los evalúa en un SHIM
 * CommonJS (module/exports presentes, window ausente) para que corra su rama `module.exports` sin tocar el DOM
 * ni THREE: así quedan accesibles solo las funciones PURAS (normalización de ops y diff A↔B).
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

// Carga un submódulo del visor en un shim CJS y devuelve sus exports puros.
function loadPure(relFile) {
    const src = fs.readFileSync(path.join(__dirname, '..', relFile), 'utf8');
    const mod = { exports: {} };
    // window = undefined → se omite la asignación global del navegador; module/exports → corre la rama de Node.
    const fn = new Function('module', 'exports', 'window', src);
    fn(mod, mod.exports, undefined);
    return mod.exports;
}

const ops = loadPure('ops-animations.js');
const timeDiff = loadPure('time-diff.js');

test('normalizeType mapea variantes de put-away a put_away', () => {
    assert.strictEqual(ops.normalizeType('put-away'), 'put_away');
    assert.strictEqual(ops.normalizeType('PutAway'), 'put_away');
    assert.strictEqual(ops.normalizeType('stow'), 'put_away');
});

test('normalizeType mapea pick y transfer (y move → transfer)', () => {
    assert.strictEqual(ops.normalizeType('pick'), 'pick');
    assert.strictEqual(ops.normalizeType('transfer'), 'transfer');
    assert.strictEqual(ops.normalizeType('move'), 'transfer');
});

test('normalizeType devuelve null para lo desconocido o vacío', () => {
    assert.strictEqual(ops.normalizeType('count'), null);
    assert.strictEqual(ops.normalizeType(''), null);
    assert.strictEqual(ops.normalizeType(null), null);
});

test('normalizeOps acepta objeto suelto, {ops:[...]} y arreglo, y descarta lo inválido', () => {
    assert.strictEqual(ops.normalizeOps(null).length, 0);
    assert.strictEqual(ops.normalizeOps({ type: 'pick', location_id: 'A' }).length, 1);
    assert.strictEqual(ops.normalizeOps({ ops: [{ type: 'move', from_location_id: 'A', to_location_id: 'B' }] }).length, 1);
    const list = ops.normalizeOps([{ type: 'pick', bin_id: 'A' }, { type: 'nope' }, { type: 'put_away', location_id: 'C' }]);
    assert.strictEqual(list.length, 2);
    assert.strictEqual(list[0].location_id, 'A'); // bin_id → location_id
    assert.strictEqual(list[0].type, 'pick');
    assert.strictEqual(list[1].type, 'put_away');
});

test('computeDiff clasifica entered / left / changed y cuenta cada uno', () => {
    const a = { bins: [
        { location_id: 'x', occupied_qty: 5, distinct_skus: 2 },
        { location_id: 'y', occupied_qty: 3, distinct_skus: 1 },
        { location_id: 'z', occupied_qty: 4, distinct_skus: 2 },
    ] };
    const b = { bins: [
        { location_id: 'x', occupied_qty: 8, distinct_skus: 2 }, // entered (ganó)
        { location_id: 'y', occupied_qty: 1, distinct_skus: 1 }, // left (perdió)
        { location_id: 'z', occupied_qty: 4, distinct_skus: 5 }, // changed (misma qty, otra mezcla)
    ] };
    const d = timeDiff.computeDiff(a, b);
    assert.strictEqual(d.gained, 1);
    assert.strictEqual(d.lost, 1);
    assert.strictEqual(d.changed, 1);
    assert.strictEqual(d.changes.length, 3);
    const byId = {};
    d.changes.forEach((c) => { byId[c.location_id] = c.state; });
    assert.strictEqual(byId.x, 'entered');
    assert.strictEqual(byId.y, 'left');
    assert.strictEqual(byId.z, 'changed');
});

test('computeDiff trata un bin ausente como cantidad 0 (aparecer = entered)', () => {
    const a = { bins: [] };
    const b = { bins: [{ location_id: 'nuevo', occupied_qty: 2, distinct_skus: 1 }] };
    const d = timeDiff.computeDiff(a, b);
    assert.strictEqual(d.gained, 1);
    assert.strictEqual(d.changes[0].state, 'entered');
});

test('computeDiff sin cambios de cantidad ni mezcla no reporta nada', () => {
    const same = { bins: [{ location_id: 'x', occupied_qty: 5, distinct_skus: 2 }] };
    const d = timeDiff.computeDiff(same, same);
    assert.strictEqual(d.changes.length, 0);
    assert.strictEqual(d.gained + d.lost + d.changed, 0);
});
