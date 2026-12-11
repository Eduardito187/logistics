/*
 * XR-003 — Picking guiado AR: flechas hacia el bin del próximo pick.
 *
 * Sobre la maqueta del gemelo (misma escena del layout, sin fetch) marca el bin del próximo pick y hace
 * flotar una FLECHA que apunta hacia él; al confirmar, avanza al siguiente de la worklist de preparación.
 * Integra con la worklist si el consumidor la pasa (`worklist` array o `fetchWorklist()` async que
 * devuelve ítems `{ code }`); si no hay, cae a MODO DEMO con los primeros bins del layout.
 *
 * REGLA DURA: el bin se identifica SIEMPRE por su código legible (nunca UUID).
 *
 * Vía principal: WebXR `immersive-ar` (ARButton self-host) con colocación por hit-test. Si el dispositivo
 * no soporta AR, DEGRADA a una vista 3D en pantalla de la maqueta con la misma guía y los mismos botones
 * (nunca pantalla en blanco). CERO CDN: `three` por importmap; sin llamadas afuera salvo la worklist del
 * propio backend. Texto visible en inglés (traducible por es.json).
 */

import * as THREE from 'three';
import { ARButton } from 'three/addons/webxr/ARButton.js';
import { buildWarehouseScene, createXrOverlay } from './xr-scene.js';
import { supportsImmersiveAr } from './xr-support.js';

// Resuelve la worklist a un array de códigos de bin (tolerante a varias formas de entrada).
async function resolveWorklist(opts, picks) {
    let items = null;
    if (typeof opts.fetchWorklist === 'function') {
        try { items = await opts.fetchWorklist(); } catch (_e) { items = null; }
    } else if (Array.isArray(opts.worklist)) {
        items = opts.worklist;
    }
    if (Array.isArray(items) && items.length > 0) {
        return items
            .map((it) => (typeof it === 'string' ? it : (it && (it.code || it.location_code))))
            .filter((c) => !!c)
            .map((c) => String(c));
    }
    // MODO DEMO: los primeros bins colocados del layout (hasta 6), por su código.
    return picks.slice(0, 6).map((p) => p.code);
}

/**
 * Arranca el picking guiado AR.
 *
 * @param  object opts  { core, layout, labels, worklist?, fetchWorklist?, onClose? }.
 * @return Promise<object|null>  Controlador { dispose, mode }.
 */
export async function startArPicking(opts) {
    opts = opts || {};
    const labels = opts.labels || {};
    const canWebXrAr = await supportsImmersiveAr();

    let dispose = () => {};
    const overlay = createXrOverlay({
        title: labels.pickTitle || 'AR guided picking',
        close: labels.close || 'Close',
        status: labels.pickLoading || 'Loading worklist…',
    }, () => dispose());
    document.body.appendChild(overlay.root);

    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.xr.enabled = canWebXrAr;
    renderer.domElement.style.cssText = 'display:block;width:100%;height:100%;';
    overlay.mount.insertBefore(renderer.domElement, overlay.statusEl);

    const scene = new THREE.Scene();
    if (!canWebXrAr) { scene.background = new THREE.Color(0x0b1220); }
    scene.add(new THREE.HemisphereLight(0xffffff, 0x334155, 1.0));
    const dir = new THREE.DirectionalLight(0xffffff, 0.8);
    dir.position.set(0.5, 1, 0.25);
    scene.add(dir);

    const camera = new THREE.PerspectiveCamera(60, 1, 0.01, 100);

    // Maqueta centrada en su origen, escalada a ~0.6 m.
    const built = buildWarehouseScene(THREE, opts.core, opts.layout);
    const picksByCode = {};
    built.picks.forEach((p) => { picksByCode[p.code] = p; });
    const model = new THREE.Group();
    const span = Math.max(built.size.x, built.size.z, 1);
    const scale = 0.6 / span;
    built.group.position.set(-built.center.x, 0, -built.center.z);
    model.add(built.group);
    model.scale.setScalar(scale);
    scene.add(model);

    // Flecha guía: cono que apunta hacia abajo, flotando sobre el bin objetivo (coordenadas de la maqueta).
    const arrowGroup = new THREE.Group();
    const coneGeo = new THREE.ConeGeometry(0.6, 1.4, 16);
    const coneMat = new THREE.MeshStandardMaterial({ color: 0x38bdf8, emissive: 0x0ea5e9, emissiveIntensity: 0.6 });
    const cone = new THREE.Mesh(coneGeo, coneMat);
    cone.rotation.x = Math.PI; // punta hacia abajo
    arrowGroup.add(cone);
    arrowGroup.visible = false;
    built.group.add(arrowGroup); // vive dentro de la maqueta, en sus coordenadas de almacén

    // Anillo que resalta el bin objetivo en el piso.
    const ringGeo = new THREE.RingGeometry(0.6, 1.0, 24).rotateX(-Math.PI / 2);
    const ringMat = new THREE.MeshBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.8 });
    const ring = new THREE.Mesh(ringGeo, ringMat);
    ring.visible = false;
    built.group.add(ring);

    const worklist = await resolveWorklist(opts, built.picks);
    let cursor = 0;
    const isDemo = !(typeof opts.fetchWorklist === 'function') && !Array.isArray(opts.worklist);

    function targetFor(code) {
        return picksByCode[code] || null;
    }

    function showStep() {
        if (cursor >= worklist.length) {
            arrowGroup.visible = false;
            ring.visible = false;
            overlay.setStatus(labels.pickDone || 'Picking list complete.');
            return;
        }
        const code = worklist[cursor];
        const target = targetFor(code);
        if (target) {
            // La flecha flota 2 m sobre el centro del bin; el anillo se posa en su base.
            arrowGroup.position.set(target.center.x, target.center.y + 2, target.center.z);
            ring.position.set(target.center.x, 0.02, target.center.z);
            arrowGroup.visible = true;
            ring.visible = true;
        } else {
            // El código no está en el layout (bin sin coordenadas): se guía por texto solamente.
            arrowGroup.visible = false;
            ring.visible = false;
        }
        const prefix = isDemo ? (labels.pickDemo || 'Demo') + ' · ' : '';
        const counter = (cursor + 1) + '/' + worklist.length;
        overlay.setStatus(prefix + (labels.pickNext || 'Next pick: :code (:n)')
            .replace(':code', code)
            .replace(':n', counter));
    }

    // Botones de la worklist en la barra del overlay (inglés traducible).
    const nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.textContent = labels.pickConfirm || 'Confirm pick';
    nextBtn.style.cssText = 'background:#38bdf8;color:#07263a;border:0;border-radius:.4rem;'
        + 'padding:.35rem .7rem;font-size:.8rem;font-weight:600;cursor:pointer;';
    nextBtn.addEventListener('click', () => {
        if (cursor < worklist.length) { cursor++; showStep(); }
    });
    overlay.buttonSlot.appendChild(nextBtn);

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

    // ── Colocación: AR por hit-test o, si no hay AR, maqueta fija frente a la cámara ───────────────────
    let hitTestSource = null;
    let localSpace = null;
    let placed = false;
    let reticle = null; // retícula de hit-test; sólo existe en la vía WebXR-AR

    if (canWebXrAr) {
        model.visible = false;

        const reticleGeo = new THREE.RingGeometry(0.06, 0.08, 24).rotateX(-Math.PI / 2);
        const reticleMat = new THREE.MeshBasicMaterial({ color: 0x22c55e });
        reticle = new THREE.Mesh(reticleGeo, reticleMat);
        reticle.matrixAutoUpdate = false;
        reticle.visible = false;
        scene.add(reticle);

        const controller = renderer.xr.getController(0);
        controller.addEventListener('select', () => {
            if (reticle.visible && !placed) {
                model.position.setFromMatrixPosition(reticle.matrix);
                model.visible = true;
                placed = true;
                reticle.visible = false;
                showStep();
            }
        });
        scene.add(controller);

        const arButton = ARButton.createButton(renderer, {
            requiredFeatures: ['hit-test'],
            optionalFeatures: ['dom-overlay'],
            domOverlay: { root: overlay.mount },
        });
        arButton.style.position = 'static';
        arButton.style.transform = 'none';
        overlay.buttonSlot.insertBefore(arButton, nextBtn);
        overlay.setStatus(labels.pickArHint || 'Tap Start AR, point at the floor and tap to anchor the warehouse.');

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
            hitTestSource = null; localSpace = null; placed = false; model.visible = false;
        });
    } else {
        // DEGRADADO sin AR: maqueta fija al frente y guía en pantalla (misma worklist).
        model.position.set(0, -0.25, -0.9);
        model.rotation.y = Math.PI * 0.15;
        camera.position.set(0, 0, 0);
        showStep();
        overlay.setStatus(labels.pickNoAr
            ? labels.pickNoAr
            : (labels.pickNext || 'Next pick: :code').replace(':code', worklist[0] || '—').replace(':n', '1/' + worklist.length));
    }

    const clock = new THREE.Clock();
    renderer.setAnimationLoop((_t, frame) => {
        const elapsed = clock.getElapsedTime();
        // Rebote suave de la flecha para llamar la atención.
        if (arrowGroup.visible) { cone.position.y = Math.sin(elapsed * 3) * 0.2; }
        if (ring.visible) { ring.material.opacity = 0.5 + 0.3 * (0.5 + 0.5 * Math.sin(elapsed * 3)); }

        if (frame && hitTestSource && localSpace && !placed && reticle) {
            const results = frame.getHitTestResults(hitTestSource);
            if (results.length > 0) {
                const pose = results[0].getPose(localSpace);
                if (pose) { reticle.visible = true; reticle.matrix.fromArray(pose.transform.matrix); }
            } else {
                reticle.visible = false;
            }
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
        coneGeo.dispose(); coneMat.dispose();
        ringGeo.dispose(); ringMat.dispose();
        if (reticle) { reticle.geometry.dispose(); reticle.material.dispose(); }
        renderer.dispose();
        if (typeof renderer.forceContextLoss === 'function') { renderer.forceContextLoss(); }
        overlay.close();
        if (typeof opts.onClose === 'function') { opts.onClose(); }
    };

    return { dispose, mode: canWebXrAr ? 'webxr-ar' : 'screen' };
}
