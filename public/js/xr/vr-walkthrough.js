/*
 * XR-001 — Walk-through VR del almacén.
 *
 * Recorre el gemelo del almacén (la MISMA escena del gemelo, reconstruida ligera por `xr-scene.js`) con un
 * headset vía WebXR `immersive-vr`. Reusa el núcleo 3D (E3D): `three` por el importmap self-host y
 * `core.InstancedBoxes` para los bins. El renderer de three corre con `xr.enabled` y `setAnimationLoop`
 * (obligatorio en una sesión XR; `requestAnimationFrame` no sincroniza con el compositor del visor).
 *
 * TOLERANTE: el consumidor sólo debería llamar a `startVrWalkthrough` si `immersive-vr` está soportado
 * (ver `xr-support.js`); aun así se comprueba y, si no hay soporte, no arranca. Locomoción: palanca del
 * mando izquierdo para desplazarse y la del derecho para girar; si no hay mandos, el recorrido es por
 * posición de cabeza (room-scale). CERO CDN: sin fetch, sin llamadas afuera.
 *
 * El VRButton es de three/addons (vendorizado self-host, resuelto por el importmap). Sus textos
 * ('ENTER VR'/'EXIT VR') son de la librería; el resto de la UI va en inglés traducible.
 */

import * as THREE from 'three';
import { VRButton } from 'three/addons/webxr/VRButton.js';
import { buildWarehouseScene, createXrOverlay } from './xr-scene.js';
import { supportsImmersiveVr } from './xr-support.js';

/**
 * Arranca el walk-through VR sobre un layout de almacén.
 *
 * @param  object opts  { core, layout, labels, onClose }.
 * @return Promise<object|null>  Controlador { dispose } o null si no hay soporte/WebGL.
 */
export async function startVrWalkthrough(opts) {
    opts = opts || {};
    const core = opts.core;
    const labels = opts.labels || {};

    if (!(await supportsImmersiveVr())) { return null; }
    if (core && typeof core.supportsWebGL === 'function' && !core.supportsWebGL()) { return null; }

    // `dispose` se define más abajo; el overlay lo invoca al pulsar Close (referencia diferida).
    let dispose = () => {};
    const overlay = createXrOverlay({
        title: labels.vrTitle || 'VR warehouse walk-through',
        close: labels.close || 'Close',
        status: labels.vrHint || 'Put on your headset and press Enter VR. Left stick moves, right stick turns.',
    }, () => dispose());
    document.body.appendChild(overlay.root);

    // Renderer propio con soporte XR. Sombras suaves; fondo del gemelo.
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.xr.enabled = true;
    renderer.domElement.style.cssText = 'display:block;width:100%;height:100%;';
    overlay.mount.insertBefore(renderer.domElement, overlay.statusEl);

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0x0b1220);

    // Luces equivalentes a las del núcleo (ambiente + hemisferio + direccional con sombra).
    scene.add(new THREE.AmbientLight(0xffffff, 0.4));
    scene.add(new THREE.HemisphereLight(0x9db2d0, 0x0b1220, 0.6));
    const dir = new THREE.DirectionalLight(0xffffff, 1.1);
    dir.position.set(1, 2, 1.5);
    dir.castShadow = true;
    dir.shadow.mapSize.set(1024, 1024);
    scene.add(dir);
    scene.add(dir.target);

    const built = buildWarehouseScene(THREE, core, opts.layout);
    scene.add(built.group);

    // Dolly: contenedor de la cámara para la locomoción. La cámara arranca en el centro del almacén, a
    // altura de pie; en sesión el visor fija la pose real sobre esta base.
    const camera = new THREE.PerspectiveCamera(60, 1, 0.1, Math.max(500, built.size.length() * 6));
    const dolly = new THREE.Group();
    dolly.add(camera);
    dolly.position.set(built.center.x, 0, built.center.z);
    scene.add(dolly);

    // Mandos (si los hay). No se renderiza un modelo de mando (evita más addons): basta con leer su gamepad.
    const controllers = [renderer.xr.getController(0), renderer.xr.getController(1)];
    controllers.forEach((c) => dolly.add(c));

    function resize() {
        const w = Math.max(1, overlay.mount.clientWidth);
        const h = Math.max(1, overlay.mount.clientHeight);
        renderer.setSize(w, h, false);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
    }
    resize();
    const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
    if (ro) { ro.observe(overlay.mount); } else { window.addEventListener('resize', resize); }

    // Botón ENTER/EXIT VR de three/addons (self-host). Se monta en la barra del overlay.
    const vrButton = VRButton.createButton(renderer);
    vrButton.style.position = 'static';
    vrButton.style.transform = 'none';
    overlay.buttonSlot.appendChild(vrButton);

    const MOVE_SPEED = 2.2; // m/s
    const TURN_SPEED = 1.8; // rad/s
    const DEAD_ZONE = 0.15;
    const clock = new THREE.Clock();
    const forward = new THREE.Vector3();
    const right = new THREE.Vector3();
    const up = new THREE.Vector3(0, 1, 0);

    // Lee las palancas de los mandos de la sesión: izquierda = traslación en el plano, derecha = giro.
    function applyLocomotion(dt) {
        const session = renderer.xr.getSession();
        if (!session) { return; }
        let moveX = 0;
        let moveZ = 0;
        let turn = 0;
        for (const src of session.inputSources) {
            const gp = src && src.gamepad;
            if (!gp || !gp.axes) { continue; }
            // Convención: ejes 2/3 = thumbstick principal (fallback a 0/1).
            const ax = gp.axes.length >= 4 ? gp.axes[2] : gp.axes[0] || 0;
            const ay = gp.axes.length >= 4 ? gp.axes[3] : gp.axes[1] || 0;
            if (src.handedness === 'right') {
                if (Math.abs(ax) > DEAD_ZONE) { turn -= ax; }
            } else {
                if (Math.abs(ax) > DEAD_ZONE) { moveX += ax; }
                if (Math.abs(ay) > DEAD_ZONE) { moveZ += ay; }
            }
        }

        if (turn !== 0) { dolly.rotateY(turn * TURN_SPEED * dt); }

        if (moveX !== 0 || moveZ !== 0) {
            // Dirección relativa a hacia dónde mira la cabeza, proyectada al plano del piso.
            camera.getWorldDirection(forward);
            forward.y = 0;
            if (forward.lengthSq() < 1e-6) { forward.set(0, 0, -1); }
            forward.normalize();
            right.crossVectors(forward, up).normalize();
            dolly.position.addScaledVector(forward, -moveZ * MOVE_SPEED * dt);
            dolly.position.addScaledVector(right, moveX * MOVE_SPEED * dt);
            // Acotar al interior de la envolvente (con un margen) para no salirse del almacén.
            dolly.position.x = Math.max(0.5, Math.min(built.size.x - 0.5, dolly.position.x));
            dolly.position.z = Math.max(0.5, Math.min(built.size.z - 0.5, dolly.position.z));
        }
    }

    renderer.setAnimationLoop(() => {
        const dt = Math.min(0.1, clock.getDelta());
        applyLocomotion(dt);
        renderer.render(scene, camera);
    });

    // Estado legible según haya sesión o no.
    renderer.xr.addEventListener('sessionstart', () => overlay.setStatus(labels.vrInSession || 'Walking the warehouse. Left stick moves, right stick turns.'));
    renderer.xr.addEventListener('sessionend', () => overlay.setStatus(labels.vrHint || 'Put on your headset and press Enter VR.'));

    let disposed = false;
    dispose = function () {
        if (disposed) { return; }
        disposed = true;
        renderer.setAnimationLoop(null);
        const session = renderer.xr.getSession();
        if (session) { session.end().catch(() => {}); }
        if (ro) { ro.disconnect(); } else { window.removeEventListener('resize', resize); }
        built.dispose();
        scene.traverse((o) => {
            if (o.geometry && typeof o.geometry.dispose === 'function') { o.geometry.dispose(); }
            if (o.material) {
                const mats = Array.isArray(o.material) ? o.material : [o.material];
                mats.forEach((m) => { if (m && typeof m.dispose === 'function') { m.dispose(); } });
            }
        });
        renderer.dispose();
        if (typeof renderer.forceContextLoss === 'function') { renderer.forceContextLoss(); }
        overlay.close();
        if (typeof opts.onClose === 'function') { opts.onClose(); }
    };

    return { dispose };
}
