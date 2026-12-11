/*
 * XR-002 — AR en tablet: superponer el gemelo del almacén (ocupación/SKU/tareas) sobre el mundo real.
 *
 * Dos vías SELF-HOST, elegidas por robustez (la más amplia primero, la otra tolerante):
 *
 *   (a) `<model-viewer>` (vendorizado self-host): quick-look AR de un glTF del gemelo. Es la vía MÁS
 *       robusta en tablets (cubre iOS Quick Look y Android Scene Viewer, que NO exponen WebXR). Requiere
 *       una URL de glTF alcanzable (`gltfUrl`, p. ej. el endpoint `GET /app/warehouse/scene.gltf`).
 *   (b) WebXR `immersive-ar` con ARButton de three/addons: coloca una maqueta del gemelo (construida del
 *       MISMO layout, sin fetch) sobre una superficie detectada. Es el camino cuando no hay glTF a mano
 *       o el dispositivo soporta WebXR-AR nativo.
 *
 * Estrategia: si hay `gltfUrl` + módulo model-viewer → (a); si no, y hay soporte immersive-ar → (b); si
 * no hay ninguno, mensaje degradado (NUNCA pantalla en blanco). CERO CDN: model-viewer se importa de un
 * módulo self-host; `three` por el importmap; no hay llamadas afuera salvo cargar el glTF del propio
 * backend. Todo texto visible en inglés (traducible por es.json).
 */

import * as THREE from 'three';
import { ARButton } from 'three/addons/webxr/ARButton.js';
import { buildWarehouseScene, createXrOverlay } from './xr-scene.js';
import { supportsImmersiveAr } from './xr-support.js';

/**
 * Arranca la AR de tablet para un layout de almacén.
 *
 * @param  object opts  { core, layout, gltfUrl, modelViewerUrl, labels, onClose }.
 * @return Promise<object|null>  Controlador { dispose, mode } o null si no hay ninguna vía disponible.
 */
export async function startArTablet(opts) {
    opts = opts || {};
    const labels = opts.labels || {};
    const canModelViewer = !!(opts.gltfUrl && opts.modelViewerUrl);
    const canWebXrAr = await supportsImmersiveAr();

    if (!canModelViewer && !canWebXrAr) { return null; }

    let dispose = () => {};
    const overlay = createXrOverlay({
        title: labels.arTitle || 'AR warehouse (tablet)',
        close: labels.close || 'Close',
        status: labels.arLoading || 'Preparing AR…',
    }, () => dispose());
    document.body.appendChild(overlay.root);

    // ── Vía (a): model-viewer self-host ───────────────────────────────────────────────────────────────
    if (canModelViewer) {
        try {
            await import(/* @vite-ignore */ opts.modelViewerUrl); // registra el custom element <model-viewer>
            const mv = document.createElement('model-viewer');
            mv.setAttribute('src', opts.gltfUrl);
            mv.setAttribute('ar', '');
            mv.setAttribute('ar-modes', 'webxr scene-viewer quick-look');
            mv.setAttribute('camera-controls', '');
            mv.setAttribute('shadow-intensity', '1');
            mv.setAttribute('alt', labels.arAlt || 'Augmented reality model of the warehouse digital twin');
            mv.style.cssText = 'width:100%;height:100%;background:#0b1220;';
            overlay.mount.insertBefore(mv, overlay.statusEl);
            overlay.setStatus(labels.arModelHint || 'Tap the AR button to place the warehouse on a surface.');

            let disposed = false;
            dispose = function () {
                if (disposed) { return; }
                disposed = true;
                if (mv.parentNode) { mv.parentNode.removeChild(mv); }
                overlay.close();
                if (typeof opts.onClose === 'function') { opts.onClose(); }
            };
            return { dispose, mode: 'model-viewer' };
        } catch (_e) {
            // Si el módulo model-viewer no carga, se intenta WebXR-AR; si tampoco, mensaje.
            if (!canWebXrAr) {
                overlay.setStatus(labels.arUnavailable || 'AR is not available on this device.');
                let disposed = false;
                dispose = function () {
                    if (disposed) { return; }
                    disposed = true;
                    overlay.close();
                    if (typeof opts.onClose === 'function') { opts.onClose(); }
                };
                return { dispose, mode: 'none' };
            }
        }
    }

    // ── Vía (b): WebXR immersive-ar con maqueta del layout ─────────────────────────────────────────────
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.xr.enabled = true;
    renderer.domElement.style.cssText = 'display:block;width:100%;height:100%;';
    overlay.mount.insertBefore(renderer.domElement, overlay.statusEl);

    const scene = new THREE.Scene();
    scene.add(new THREE.HemisphereLight(0xffffff, 0x334155, 1.0));
    const dir = new THREE.DirectionalLight(0xffffff, 0.8);
    dir.position.set(0.5, 1, 0.25);
    scene.add(dir);

    const camera = new THREE.PerspectiveCamera(60, 1, 0.01, 50);

    // Maqueta: la escena del gemelo escalada a ~0.5 m de lado para posarse en una mesa; oculta hasta colocar.
    const built = buildWarehouseScene(THREE, opts.core, opts.layout);
    const model = new THREE.Group();
    const span = Math.max(built.size.x, built.size.z, 1);
    const scale = 0.5 / span;
    built.group.position.set(-built.center.x, 0, -built.center.z); // centrar la maqueta en su origen
    model.add(built.group);
    model.scale.setScalar(scale);
    model.visible = false;
    scene.add(model);

    // Retícula de hit-test: anillo en el piso detectado; al tocar, se fija la maqueta ahí.
    const reticleGeo = new THREE.RingGeometry(0.06, 0.08, 24).rotateX(-Math.PI / 2);
    const reticleMat = new THREE.MeshBasicMaterial({ color: 0x38bdf8 });
    const reticle = new THREE.Mesh(reticleGeo, reticleMat);
    reticle.matrixAutoUpdate = false;
    reticle.visible = false;
    scene.add(reticle);

    let hitTestSource = null;
    let localSpace = null;
    let placed = false;

    const controller = renderer.xr.getController(0);
    controller.addEventListener('select', () => {
        if (reticle.visible) {
            model.position.setFromMatrixPosition(reticle.matrix);
            model.visible = true;
            placed = true;
            overlay.setStatus(labels.arPlacedHint || 'Warehouse placed. Colors show bin occupancy.');
        }
    });
    scene.add(controller);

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

    // ARButton con hit-test (y dom-overlay para que la línea de estado se vea sobre la cámara).
    const arButton = ARButton.createButton(renderer, {
        requiredFeatures: ['hit-test'],
        optionalFeatures: ['dom-overlay'],
        domOverlay: { root: overlay.mount },
    });
    arButton.style.position = 'static';
    arButton.style.transform = 'none';
    overlay.buttonSlot.appendChild(arButton);
    overlay.setStatus(labels.arHint || 'Tap Start AR, then point at the floor and tap to place the warehouse.');

    renderer.xr.addEventListener('sessionstart', async () => {
        const session = renderer.xr.getSession();
        try {
            const viewerSpace = await session.requestReferenceSpace('viewer');
            localSpace = await session.requestReferenceSpace('local');
            hitTestSource = await session.requestHitTestSource({ space: viewerSpace });
        } catch (_e) {
            overlay.setStatus(labels.arNoHitTest || 'Surface detection is not available; move the device slowly.');
        }
    });
    renderer.xr.addEventListener('sessionend', () => {
        hitTestSource = null;
        localSpace = null;
        placed = false;
        model.visible = false;
    });

    renderer.setAnimationLoop((_t, frame) => {
        if (frame && hitTestSource && localSpace && !placed) {
            const results = frame.getHitTestResults(hitTestSource);
            if (results.length > 0) {
                const pose = results[0].getPose(localSpace);
                if (pose) {
                    reticle.visible = true;
                    reticle.matrix.fromArray(pose.transform.matrix);
                }
            } else {
                reticle.visible = false;
            }
        } else {
            reticle.visible = false;
        }
        renderer.render(scene, camera);
    });

    let disposed = false;
    dispose = function () {
        if (disposed) { return; }
        disposed = true;
        renderer.setAnimationLoop(null);
        const session = renderer.xr.getSession();
        if (session) { session.end().catch(() => {}); }
        if (ro) { ro.disconnect(); } else { window.removeEventListener('resize', resize); }
        built.dispose();
        reticleGeo.dispose();
        reticleMat.dispose();
        renderer.dispose();
        if (typeof renderer.forceContextLoss === 'function') { renderer.forceContextLoss(); }
        overlay.close();
        if (typeof opts.onClose === 'function') { opts.onClose(); }
    };

    return { dispose, mode: 'webxr-ar' };
}
