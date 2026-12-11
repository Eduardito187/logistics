/**
 * GW-009 — Recorrido en primera persona ("caminar") por los pasillos del gemelo (submódulo del visor).
 *
 * Modo escritorio: PointerLockControls (three/addons, SELF-HOST, CERO CDN) para MIRAR con el ratón + WASD/
 * flechas para MOVERSE. La clase PointerLockControls la INYECTA la vista en `enable(PLCClass)` (import dinámico
 * del addon por el importmap); si no llega (o el dispositivo es táctil, donde no existe Pointer Lock), el modo
 * cae a un joystick en pantalla para moverse y arrastre para mirar. La TRASLACIÓN es siempre propia (sobre el
 * plano XZ, a la altura de los ojos ~1.7 m) y se mantiene dentro de la envolvente; PointerLock solo gira la
 * cámara. Al salir, restaura OrbitControls y la cámara previa.
 *
 * Unidades: METROS. Ciclo de vida: no crea geometría; engancha/retira listeners + un tick por frame y lo
 * limpia todo en dispose(). SPA-safe (se desactiva solo si la página se libera).
 *
 * API: create(ctx) -> { enable(PLCClass), disable, toggle(PLCClass), isActive, setLayout, dispose }.
 */
(function () {
    'use strict';

    function create(ctx, opts) {
        opts = opts || {};
        if (!ctx || !ctx.THREE || !ctx.viewer) { return null; }
        var THREE = ctx.THREE;
        var viewer = ctx.viewer;
        var dom = viewer.renderer && viewer.renderer.domElement ? viewer.renderer.domElement : null;
        var containerEl = dom && dom.parentElement ? dom.parentElement : null;
        var onChange = typeof opts.onChange === 'function' ? opts.onChange : function () {};

        var EYE = 1.7;        // altura de los ojos (metros)
        var SPEED = 3.6;      // velocidad de marcha (m/s)
        var LOOK = 0.0025;    // sensibilidad del arrastre táctil (rad/px)

        var active = false;
        var plc = null;
        var saved = null;     // estado previo { pos, target, orbitEnabled }
        var bounds = { w: 20, d: 20, h: 6 };

        var keys = { f: 0, b: 0, l: 0, r: 0 };
        var joy = { x: 0, z: 0 };     // vector del joystick táctil (-1..1)
        var yaw = 0;
        var pitch = 0;
        var usePlc = false;           // true si el look lo maneja PointerLockControls

        // Overlay táctil (joystick + ayuda de arrastre), creado solo en modo táctil/sin PLC.
        var joyEl = null;
        var joyKnob = null;
        var joyPointerId = null;
        var lookPointerId = null;
        var lastLook = null;

        var _dir = new THREE.Vector3();
        var _right = new THREE.Vector3();
        var _up = new THREE.Vector3(0, 1, 0);

        function isCoarsePointer() {
            return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
        }

        // Punto de arranque del paseo: sobre la salida del nodo (mirando al centro) o el frente de la nave.
        function startPose() {
            var b = ctx.getBounds ? ctx.getBounds() : bounds;
            bounds = { w: b.w || 20, d: b.d || 20, h: b.h || 6 };
            var e = ctx.getRouteExit ? ctx.getRouteExit() : { x: 0, z: 0 };
            var sx = ((e.x && e.x > 0) || (e.z && e.z > 0)) ? e.x : bounds.w / 2;
            var sz = ((e.x && e.x > 0) || (e.z && e.z > 0)) ? e.z : bounds.d - 1;
            var cx = bounds.w / 2;
            var cz = bounds.d / 2;
            yaw = Math.atan2(cx - sx, cz - sz); // encara al centro
            pitch = 0;
            return { x: sx, z: sz };
        }

        // Aplica yaw/pitch a la cámara (euler YXZ). Lo usan el arrastre táctil y el arranque.
        function applyLook() {
            var cam = viewer.camera;
            cam.rotation.order = 'YXZ';
            cam.rotation.set(pitch, yaw, 0);
        }

        // ── Teclado (WASD + flechas) ──────────────────────────────────────────────────────────────────────
        function onKeyDown(e) { setKey(e, 1); }
        function onKeyUp(e) { setKey(e, 0); }
        function setKey(e, v) {
            var k = e.code || e.key;
            if (k === 'KeyW' || k === 'ArrowUp') { keys.f = v; }
            else if (k === 'KeyS' || k === 'ArrowDown') { keys.b = v; }
            else if (k === 'KeyA' || k === 'ArrowLeft') { keys.l = v; }
            else if (k === 'KeyD' || k === 'ArrowRight') { keys.r = v; }
            else { return; }
            if (v) { e.preventDefault(); }
        }

        // ── Arrastre para mirar (táctil o escritorio sin PLC) ────────────────────────────────────────────────
        function onLookDown(ev) {
            if (joyPointerId !== null && ev.pointerId === joyPointerId) { return; }
            lookPointerId = ev.pointerId;
            lastLook = { x: ev.clientX, y: ev.clientY };
        }
        function onLookMove(ev) {
            if (lookPointerId === null || ev.pointerId !== lookPointerId || !lastLook) { return; }
            yaw -= (ev.clientX - lastLook.x) * LOOK;
            pitch -= (ev.clientY - lastLook.y) * LOOK;
            pitch = Math.max(-Math.PI / 2 + 0.05, Math.min(Math.PI / 2 - 0.05, pitch));
            lastLook = { x: ev.clientX, y: ev.clientY };
            applyLook();
        }
        function onLookUp(ev) {
            if (ev.pointerId === lookPointerId) { lookPointerId = null; lastLook = null; }
        }

        // ── Joystick táctil de movimiento (esquina inferior izquierda) ────────────────────────────────────────
        function buildJoystick() {
            if (!containerEl) { return; }
            joyEl = document.createElement('div');
            joyEl.style.cssText = 'position:absolute;left:16px;bottom:16px;width:108px;height:108px;z-index:5;'
                + 'border-radius:50%;background:rgba(15,23,42,.45);border:1px solid rgba(148,163,184,.5);'
                + 'touch-action:none;';
            joyKnob = document.createElement('div');
            joyKnob.style.cssText = 'position:absolute;left:50%;top:50%;width:44px;height:44px;margin:-22px 0 0 -22px;'
                + 'border-radius:50%;background:rgba(56,189,248,.8);';
            joyEl.appendChild(joyKnob);
            containerEl.appendChild(joyEl);
            joyEl.addEventListener('pointerdown', onJoyDown);
            joyEl.addEventListener('pointermove', onJoyMove);
            joyEl.addEventListener('pointerup', onJoyUp);
            joyEl.addEventListener('pointercancel', onJoyUp);
        }
        function onJoyDown(ev) {
            joyPointerId = ev.pointerId;
            try { joyEl.setPointerCapture(ev.pointerId); } catch (e) { /* captura no soportada */ }
            onJoyMove(ev);
        }
        function onJoyMove(ev) {
            if (ev.pointerId !== joyPointerId) { return; }
            var rect = joyEl.getBoundingClientRect();
            var cx = rect.left + rect.width / 2;
            var cy = rect.top + rect.height / 2;
            var dx = (ev.clientX - cx) / (rect.width / 2);
            var dy = (ev.clientY - cy) / (rect.height / 2);
            var len = Math.sqrt(dx * dx + dy * dy);
            if (len > 1) { dx /= len; dy /= len; }
            joy.x = dx;          // derecha (+)
            joy.z = dy;          // adelante = arriba del joystick (-)
            joyKnob.style.transform = 'translate(' + (dx * 32) + 'px,' + (dy * 32) + 'px)';
        }
        function onJoyUp(ev) {
            if (ev.pointerId !== joyPointerId) { return; }
            joyPointerId = null;
            joy.x = 0;
            joy.z = 0;
            if (joyKnob) { joyKnob.style.transform = 'translate(0,0)'; }
        }

        // ── Tick por frame: traslación sobre el plano XZ, altura fija y recorte a la envolvente ────────────────
        function tick(dt) {
            if (!active) { return; }
            var cam = viewer.camera;
            var fwd = (keys.f - keys.b) - joy.z; // joystick: arriba (dy<0) = adelante
            var strafe = (keys.r - keys.l) + joy.x;
            if (fwd !== 0 || strafe !== 0) {
                cam.getWorldDirection(_dir);
                _dir.y = 0;
                if (_dir.lengthSq() < 1e-6) { _dir.set(0, 0, -1); }
                _dir.normalize();
                _right.crossVectors(_dir, _up).normalize();
                var step = SPEED * dt;
                cam.position.addScaledVector(_dir, fwd * step);
                cam.position.addScaledVector(_right, strafe * step);
            }
            // Altura de ojos fija y recorte a la nave (margen de 0.4 m).
            cam.position.y = EYE;
            var m = 0.4;
            cam.position.x = Math.max(m, Math.min(bounds.w - m, cam.position.x));
            cam.position.z = Math.max(m, Math.min(bounds.d - m, cam.position.z));
        }

        // Activa el modo. `PLCClass` = clase PointerLockControls (o null para caer a táctil/arrastre).
        function enable(PLCClass) {
            if (active || !dom) { return; }
            active = true;
            saved = {
                pos: viewer.camera.position.clone(),
                target: viewer.controls.target.clone(),
                orbitEnabled: viewer.controls.enabled,
            };
            viewer.controls.enabled = false;

            var start = startPose();
            viewer.camera.position.set(start.x, EYE, start.z);
            applyLook();

            usePlc = !!PLCClass && !isCoarsePointer();
            if (usePlc) {
                plc = new PLCClass(viewer.camera, dom);
                dom.addEventListener('click', requestLock);
            } else {
                dom.addEventListener('pointerdown', onLookDown);
                dom.addEventListener('pointermove', onLookMove);
                dom.addEventListener('pointerup', onLookUp);
                dom.addEventListener('pointercancel', onLookUp);
                buildJoystick();
            }
            window.addEventListener('keydown', onKeyDown);
            window.addEventListener('keyup', onKeyUp);
            ctx.addFrameCallback(tick);
            onChange(true);
        }

        function requestLock() { if (plc && !plc.isLocked) { plc.lock(); } }

        function disable() {
            if (!active) { return; }
            active = false;
            ctx.removeFrameCallback(tick);
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('keyup', onKeyUp);
            keys = { f: 0, b: 0, l: 0, r: 0 };
            joy = { x: 0, z: 0 };
            if (plc) {
                dom.removeEventListener('click', requestLock);
                if (plc.isLocked) { plc.unlock(); }
                plc.dispose();
                plc = null;
            } else if (dom) {
                dom.removeEventListener('pointerdown', onLookDown);
                dom.removeEventListener('pointermove', onLookMove);
                dom.removeEventListener('pointerup', onLookUp);
                dom.removeEventListener('pointercancel', onLookUp);
            }
            if (joyEl && joyEl.parentNode) { joyEl.parentNode.removeChild(joyEl); }
            joyEl = null;
            joyKnob = null;
            // Restaura OrbitControls y la cámara previa.
            if (saved) {
                viewer.camera.rotation.set(0, 0, 0);
                viewer.camera.position.copy(saved.pos);
                viewer.controls.target.copy(saved.target);
                viewer.controls.enabled = saved.orbitEnabled;
                viewer.controls.update();
                saved = null;
            }
            onChange(false);
        }

        function toggle(PLCClass) { if (active) { disable(); } else { enable(PLCClass); } }

        function isActive() { return active; }

        // Si cambia el nodo mientras se camina, refresca los límites de la nave (el recorte usa `bounds`).
        function setLayout() {
            var b = ctx.getBounds ? ctx.getBounds() : null;
            if (b && b.w > 0 && b.d > 0) { bounds = { w: b.w, d: b.d, h: b.h || 6 }; }
        }

        function dispose() { disable(); }

        return {
            enable: enable,
            disable: disable,
            toggle: toggle,
            isActive: isActive,
            setLayout: setLayout,
            dispose: dispose,
        };
    }

    if (typeof window !== 'undefined') { window.DismacWarehouse3DFirstPerson = { create: create }; }
    if (typeof module !== 'undefined' && module.exports) { module.exports = { create: create }; }
})();
