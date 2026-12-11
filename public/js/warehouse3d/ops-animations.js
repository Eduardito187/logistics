/**
 * GW-006 — Animaciones de operación del gemelo (submódulo del visor del almacén).
 *
 * Dibuja una CAJA que viaja para representar las tres operaciones de piso: put-away (la caja entra desde la
 * salida hacia su bin), pick (la caja sale del bin hacia la salida) y transferencia (la caja va de un bin a
 * otro, W-004). Son ayudas VISUALES client-side: NO cambian el estado del WMS. Se disparan por la señal de
 * tiempo real `warehouse.scene_updated` (vía `playFromSignal`, que cablea la vista si hay socket) o en MODO
 * DEMO (sin datos: inventa operaciones plausibles sobre los bins existentes; nunca inventa productos).
 *
 * Unidades: todo en METROS (las posiciones de bin ya vienen en metros desde el contexto del visor); NO mezclar
 * con los centímetros del catálogo/vehículo. Ciclo de vida: crea su propio Group dentro del mundo del visor,
 * registra un tick por frame para avanzar las cajas en vuelo y se libera por completo en dispose().
 *
 * API: create(ctx, opts) -> { play, playFromSignal, setLayout, startDemo, stopDemo, isDemoRunning, dispose }.
 */
(function () {
    'use strict';

    // Normaliza el tipo de operación venido del backend/socket a uno de los tres soportados (o null).
    // Tolera variantes (put-away/putaway/put_away, move/transfer). Función PURA (testeable en Node).
    function normalizeType(raw) {
        var t = String(raw == null ? '' : raw).toLowerCase().replace(/[\s-]+/g, '_');
        if (t === 'put_away' || t === 'putaway' || t === 'receive' || t === 'stow') { return 'put_away'; }
        if (t === 'pick' || t === 'pickup' || t === 'retrieve') { return 'pick'; }
        if (t === 'transfer' || t === 'move' || t === 'relocate') { return 'transfer'; }
        return null;
    }

    // Convierte un payload de señal (objeto suelto, {ops:[...]} o un arreglo) en una lista de operaciones
    // normalizadas { type, location_id?, from_location_id?, to_location_id? }. Función PURA (testeable en Node).
    function normalizeOps(payload) {
        if (!payload) { return []; }
        var raw = [];
        if (Array.isArray(payload)) { raw = payload; } else if (Array.isArray(payload.ops)) { raw = payload.ops; } else { raw = [payload]; }
        var out = [];
        for (var i = 0; i < raw.length; i++) {
            var op = raw[i] || {};
            var type = normalizeType(op.type || op.operation || op.event);
            if (!type) { continue; }
            out.push({
                type: type,
                location_id: op.location_id || op.bin_id || op.to_location_id || null,
                from_location_id: op.from_location_id || op.source_location_id || null,
                to_location_id: op.to_location_id || op.dest_location_id || op.location_id || null,
            });
        }
        return out;
    }

    function create(ctx, opts) {
        opts = opts || {};
        if (!ctx || !ctx.THREE || !ctx.world) { return null; }
        var THREE = ctx.THREE;

        var MAX_ACTIVE = 24;      // tope de cajas en vuelo (acota el costo con muchas señales)
        var HOP = 0.9;            // altura del arco del salto (metros)
        var DUR = 1.3;            // duración de un viaje (segundos)
        var BOX = 0.32;           // lado de la caja animada (metros)

        var group = new THREE.Group();
        ctx.world.add(group);

        // Geometría compartida + un material por tipo (tinte emisivo para leer la operación de un vistazo).
        var geo = new THREE.BoxGeometry(BOX, BOX, BOX);
        var mats = {
            put_away: new THREE.MeshStandardMaterial({ color: 0xd4a373, emissive: 0x0aac23, emissiveIntensity: 0.35, roughness: 0.8 }),
            pick: new THREE.MeshStandardMaterial({ color: 0xd4a373, emissive: 0xdc3c3d, emissiveIntensity: 0.35, roughness: 0.8 }),
            transfer: new THREE.MeshStandardMaterial({ color: 0xd4a373, emissive: 0x257de0, emissiveIntensity: 0.35, roughness: 0.8 }),
        };

        var active = [];   // { mesh, from, to, t }
        var pool = [];     // mallas libres para reutilizar
        var placed = [];   // bins colocados del layout actual (para el modo demo)
        var demoTimer = null;

        // Punto de salida en coordenadas de mundo: usa la salida del nodo; si no hay, el frente-centro de la nave.
        function exitPoint() {
            var e = ctx.getRouteExit ? ctx.getRouteExit() : { x: 0, z: 0 };
            var b = ctx.getBounds ? ctx.getBounds() : { w: 10, d: 10, h: 5 };
            if ((e.x && e.x > 0) || (e.z && e.z > 0)) { return new THREE.Vector3(e.x, 0.4, e.z); }
            return new THREE.Vector3((b.w || 10) / 2, 0.4, (b.d || 10));
        }

        // Toma una malla del pool (o crea una), le fija el material del tipo y la hace visible.
        function acquire(type) {
            var mesh = pool.pop();
            if (!mesh) { mesh = new THREE.Mesh(geo, mats[type]); group.add(mesh); } else { mesh.material = mats[type]; }
            mesh.visible = true;
            return mesh;
        }

        // Devuelve una malla al pool (oculta; no se libera la geometría/material compartidos).
        function release(mesh) {
            mesh.visible = false;
            pool.push(mesh);
        }

        // Arranca una operación. op = { type, location_id?, from_location_id?, to_location_id? }.
        function play(op) {
            if (!op || active.length >= MAX_ACTIVE) { return; }
            var type = normalizeType(op.type);
            if (!type) { return; }
            var from = null;
            var to = null;
            if (type === 'put_away') {
                from = exitPoint();
                to = ctx.binWorldCenter(op.to_location_id || op.location_id);
            } else if (type === 'pick') {
                from = ctx.binWorldCenter(op.location_id || op.from_location_id);
                to = exitPoint();
            } else { // transfer
                from = ctx.binWorldCenter(op.from_location_id);
                to = ctx.binWorldCenter(op.to_location_id || op.location_id);
            }
            if (!from || !to) { return; } // bin sin posición: operación tolerante, no se dibuja
            var mesh = acquire(type);
            mesh.position.copy(from);
            active.push({ mesh: mesh, from: from.clone(), to: to.clone(), t: 0 });
        }

        // Despacha las operaciones de una señal de tiempo real (o un objeto/arreglo suelto).
        function playFromSignal(payload) {
            var ops = normalizeOps(payload);
            for (var i = 0; i < ops.length; i++) { play(ops[i]); }
        }

        // Tick por frame: avanza cada caja por su arco (lerp + salto senoidal) y la recicla al llegar.
        function tick(dt) {
            for (var i = active.length - 1; i >= 0; i--) {
                var a = active[i];
                a.t += dt / DUR;
                var e = a.t >= 1 ? 1 : a.t * a.t * (3 - 2 * a.t); // smoothstep
                a.mesh.position.lerpVectors(a.from, a.to, e);
                a.mesh.position.y += Math.sin(Math.PI * e) * HOP;
                a.mesh.rotation.y += dt * 2.0;
                if (a.t >= 1) { release(a.mesh); active.splice(i, 1); }
            }
        }

        // Recibe el layout del nodo (al abrir o al cambiar de nodo): guarda los bins y descarta lo que volaba.
        function setLayout(layout) {
            placed = (layout && Array.isArray(layout.bins)) ? layout.bins.filter(function (b) {
                return typeof b.pos_x === 'number' && typeof b.pos_y === 'number' && typeof b.pos_z === 'number';
            }) : [];
            for (var i = 0; i < active.length; i++) { release(active[i].mesh); }
            active = [];
        }

        // Elige una operación demo plausible sobre los bins colocados (prioriza bins con stock para pick/transfer).
        function randomDemoOp() {
            if (!placed.length) { return null; }
            var withStock = placed.filter(function (b) {
                return (typeof b.occupied_qty === 'number' && b.occupied_qty > 0) || (Array.isArray(b.contents) && b.contents.length > 0);
            });
            var pick = function (arr) { return arr[Math.floor(Math.random() * arr.length)]; };
            var roll = Math.random();
            if (roll < 0.34) { return { type: 'put_away', to_location_id: pick(placed).location_id }; }
            if (roll < 0.67 && withStock.length) { return { type: 'pick', location_id: pick(withStock).location_id }; }
            var src = pick(withStock.length ? withStock : placed);
            var dst = pick(placed);
            return { type: 'transfer', from_location_id: src.location_id, to_location_id: dst.location_id };
        }

        // Modo demo: lanza una operación al azar cada `intervalMs` (por defecto 2.2 s). Idempotente.
        function startDemo(intervalMs) {
            stopDemo();
            var ms = (typeof intervalMs === 'number' && intervalMs > 0) ? intervalMs : 2200;
            demoTimer = setInterval(function () {
                var op = randomDemoOp();
                if (op) { play(op); }
            }, ms);
        }

        function stopDemo() {
            if (demoTimer !== null) { clearInterval(demoTimer); demoTimer = null; }
        }

        function isDemoRunning() { return demoTimer !== null; }

        function dispose() {
            stopDemo();
            ctx.removeFrameCallback(tick);
            for (var i = group.children.length - 1; i >= 0; i--) { group.remove(group.children[i]); }
            ctx.world.remove(group);
            geo.dispose();
            mats.put_away.dispose();
            mats.pick.dispose();
            mats.transfer.dispose();
            active = [];
            pool = [];
        }

        ctx.addFrameCallback(tick);
        if (opts.layout) { setLayout(opts.layout); }

        return {
            play: play,
            playFromSignal: playFromSignal,
            setLayout: setLayout,
            startDemo: startDemo,
            stopDemo: stopDemo,
            isDemoRunning: isDemoRunning,
            dispose: dispose,
        };
    }

    // Exposición: global para el navegador; funciones puras para los tests en Node (sin ejecutar lo del DOM/3D).
    if (typeof window !== 'undefined') { window.DismacWarehouse3DOps = { create: create }; }
    if (typeof module !== 'undefined' && module.exports) { module.exports = { normalizeType: normalizeType, normalizeOps: normalizeOps, create: create }; }
})();
