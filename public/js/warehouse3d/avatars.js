/**
 * GW-007 — Avatares de operarios (preparadores) y montacargas en el piso del gemelo (submódulo del visor).
 *
 * Si la vista entrega posiciones reales (setAvatars), coloca un marcador 3D por avatar en su coordenada; si NO
 * hay telemetría indoor, el MODO DEMO simula operarios y montacargas que caminan por la nave hacia bins al
 * azar (aproximación tolerante: la posición exacta llegará de telemetría de piso cuando exista). Marcadores
 * simples y baratos: el operario es un cuerpo + cabeza; el montacargas es una base + mástil. El color va por
 * tipo (el significado SIEMPRE con etiqueta de texto en la leyenda de la vista, no solo por color).
 *
 * Unidades: METROS (x = pos_x = X de mundo, y = pos_y = Z de mundo). NO mezclar con los cm del catálogo.
 * Ciclo de vida: Group propio + tick por frame; se libera en dispose().
 *
 * API: create(ctx) -> { setAvatars, setLayout, startDemo, stopDemo, isDemoRunning, clear, dispose }.
 */
(function () {
    'use strict';

    function create(ctx) {
        if (!ctx || !ctx.THREE || !ctx.world) { return null; }
        var THREE = ctx.THREE;

        var COLOR = { picker: 0x14b8a6, forklift: 0xf59e0b, head: 0xe5e7eb, mast: 0x475569 };
        var SPEED = { picker: 1.0, forklift: 2.0 }; // metros por segundo

        var group = new THREE.Group();
        ctx.world.add(group);

        // Geometrías y materiales COMPARTIDOS (un juego para todos los avatares; se liberan en dispose()).
        var geos = {
            body: new THREE.CylinderGeometry(0.18, 0.24, 1.0, 12),
            head: new THREE.SphereGeometry(0.17, 12, 10),
            base: new THREE.BoxGeometry(0.8, 0.4, 1.1),
            mast: new THREE.BoxGeometry(0.1, 1.3, 0.1),
        };
        var mats = {
            picker: new THREE.MeshStandardMaterial({ color: COLOR.picker, roughness: 0.6 }),
            forklift: new THREE.MeshStandardMaterial({ color: COLOR.forklift, roughness: 0.5, metalness: 0.2 }),
            head: new THREE.MeshStandardMaterial({ color: COLOR.head, roughness: 0.7 }),
            mast: new THREE.MeshStandardMaterial({ color: COLOR.mast, roughness: 0.5, metalness: 0.4 }),
        };

        var avatars = [];  // { group, type, target, speed, demo }
        var placed = [];   // bins colocados (destinos del modo demo)
        var bounds = { w: 20, d: 20, h: 6 };
        var demoRunning = false;

        // Construye el Group de un avatar según su tipo, con la base apoyada en el piso (y = 0).
        function buildAvatar(type) {
            var g = new THREE.Group();
            if (type === 'forklift') {
                var base = new THREE.Mesh(geos.base, mats.forklift);
                base.position.y = 0.2;
                var mast = new THREE.Mesh(geos.mast, mats.mast);
                mast.position.set(0, 0.85, -0.5);
                g.add(base);
                g.add(mast);
            } else {
                var body = new THREE.Mesh(geos.body, mats.picker);
                body.position.y = 0.5;
                var head = new THREE.Mesh(geos.head, mats.head);
                head.position.y = 1.15;
                g.add(body);
                g.add(head);
            }
            return g;
        }

        // Punto aleatorio dentro de la nave (con margen para no pegarse a las paredes).
        function randomPoint() {
            var m = 1.0;
            return {
                x: m + Math.random() * Math.max(0.1, (bounds.w - 2 * m)),
                z: m + Math.random() * Math.max(0.1, (bounds.d - 2 * m)),
            };
        }

        // Destino demo: el frente de un bin al azar si hay bins; si no, un punto aleatorio.
        function randomTarget() {
            if (placed.length) {
                var b = placed[Math.floor(Math.random() * placed.length)];
                var dw = (typeof b.dim_w === 'number' && b.dim_w > 0) ? b.dim_w : 1;
                var dd = (typeof b.dim_d === 'number' && b.dim_d > 0) ? b.dim_d : 1;
                return { x: b.pos_x + dw / 2, z: b.pos_y + dd / 2 };
            }
            return randomPoint();
        }

        // Quita todos los avatares del mundo (sin liberar geometrías/materiales compartidos).
        function clear() {
            for (var i = 0; i < avatars.length; i++) { group.remove(avatars[i].group); }
            avatars = [];
        }

        // Coloca avatares desde datos reales. list = [{ type, x, y }] (x,y en metros de piso). Apaga el demo.
        function setAvatars(list) {
            stopDemo();
            clear();
            var items = Array.isArray(list) ? list : [];
            for (var i = 0; i < items.length; i++) {
                var it = items[i] || {};
                var type = it.type === 'forklift' ? 'forklift' : 'picker';
                var g = buildAvatar(type);
                g.position.set(typeof it.x === 'number' ? it.x : 0, 0, typeof it.y === 'number' ? it.y : 0);
                group.add(g);
                avatars.push({ group: g, type: type, target: null, speed: SPEED[type], demo: false });
            }
        }

        // Tick por frame: mueve los avatares demo hacia su objetivo; al llegar eligen otro. Giran hacia el rumbo.
        function tick(dt) {
            if (!demoRunning) { return; }
            for (var i = 0; i < avatars.length; i++) {
                var a = avatars[i];
                if (!a.demo) { continue; }
                if (!a.target) { a.target = randomTarget(); }
                var dx = a.target.x - a.group.position.x;
                var dz = a.target.z - a.group.position.z;
                var dist = Math.sqrt(dx * dx + dz * dz);
                if (dist < 0.15) { a.target = randomTarget(); continue; }
                var step = Math.min(dist, a.speed * dt);
                a.group.position.x += (dx / dist) * step;
                a.group.position.z += (dz / dist) * step;
                a.group.rotation.y = Math.atan2(dx, dz);
            }
        }

        // Modo demo: crea `n` avatares (mezcla de operarios y montacargas) en posiciones al azar.
        function startDemo(n) {
            clear();
            var count = (typeof n === 'number' && n > 0) ? Math.min(24, Math.round(n)) : 6;
            for (var i = 0; i < count; i++) {
                var type = (i % 3 === 0) ? 'forklift' : 'picker';
                var g = buildAvatar(type);
                var p = randomPoint();
                g.position.set(p.x, 0, p.z);
                group.add(g);
                avatars.push({ group: g, type: type, target: randomTarget(), speed: SPEED[type], demo: true });
            }
            demoRunning = true;
        }

        function stopDemo() { demoRunning = false; }

        function isDemoRunning() { return demoRunning; }

        // Recibe el layout del nodo: guarda bins (destinos demo) y la envolvente (límites de paseo).
        function setLayout(layout) {
            placed = (layout && Array.isArray(layout.bins)) ? layout.bins.filter(function (b) {
                return typeof b.pos_x === 'number' && typeof b.pos_y === 'number';
            }) : [];
            var b = ctx.getBounds ? ctx.getBounds() : null;
            if (b && b.w > 0 && b.d > 0) { bounds = { w: b.w, d: b.d, h: b.h || 6 }; }
            // Si el demo está corriendo, reubica los avatares dentro de la nueva nave.
            if (demoRunning) {
                for (var i = 0; i < avatars.length; i++) {
                    var p = randomPoint();
                    avatars[i].group.position.set(p.x, 0, p.z);
                    avatars[i].target = randomTarget();
                }
            }
        }

        function dispose() {
            stopDemo();
            ctx.removeFrameCallback(tick);
            clear();
            ctx.world.remove(group);
            geos.body.dispose();
            geos.head.dispose();
            geos.base.dispose();
            geos.mast.dispose();
            mats.picker.dispose();
            mats.forklift.dispose();
            mats.head.dispose();
            mats.mast.dispose();
        }

        ctx.addFrameCallback(tick);

        return {
            setAvatars: setAvatars,
            setLayout: setLayout,
            startDemo: startDemo,
            stopDemo: stopDemo,
            isDemoRunning: isDemoRunning,
            clear: clear,
            dispose: dispose,
        };
    }

    if (typeof window !== 'undefined') { window.DismacWarehouse3DAvatars = { create: create }; }
    if (typeof module !== 'undefined' && module.exports) { module.exports = { create: create }; }
})();
