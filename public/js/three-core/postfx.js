/**
 * postfx.js — E3D-010: postprocesado OPCIONAL (apagado por defecto) sobre el núcleo.
 *
 * Arma un EffectComposer con, en orden:
 *   RenderPass   — render base de la escena.
 *   SSAOPass     — oclusión ambiental de contacto (profundidad); da sombreado en esquinas/juntas. Opcional.
 *   UnrealBloom  — bloom SUTIL; pensado para realzar alertas (bins en rojo/ámbar). Opcional.
 *   OutlinePass  — contorno del/los objeto(s) seleccionado(s). Opcional.
 *   OutputPass   — tone-mapping + conversión de color de salida (reemplaza el del renderer).
 *
 * Como el bucle del núcleo renderiza directo con `renderer.render`, al ACTIVAR el postproceso tomamos el
 * control del render: `attach()` detiene el bucle del núcleo y corre uno propio que dibuja por el composer
 * (respetando `viewer.onFrame` y `controls`). `detach()` restaura el bucle del núcleo. Así nunca se dibuja dos
 * veces. Togglable con `setEnabled` y por `opts` (apagado por defecto → equipos lentos no pagan el costo).
 *
 * CERO CDN: importa `three` y los addons `three/addons/postprocessing/*` (resueltos por el importmap
 * SELF-HOST; hay que vendorizarlos — ver el reporte del agente).
 *
 * Uso:
 *   const fx = await createPostFX(viewer, { postfx: true, ssao: true, bloom: true, outline: true });
 *   fx.setSelection([mesh]);   // objetos a contornear
 *   // al salir del nodo/página: fx.dispose();
 */

import * as THREE from 'three';
import { EffectComposer } from 'three/addons/postprocessing/EffectComposer.js';
import { RenderPass } from 'three/addons/postprocessing/RenderPass.js';
import { OutputPass } from 'three/addons/postprocessing/OutputPass.js';
import { SSAOPass } from 'three/addons/postprocessing/SSAOPass.js';
import { UnrealBloomPass } from 'three/addons/postprocessing/UnrealBloomPass.js';
import { OutlinePass } from 'three/addons/postprocessing/OutlinePass.js';

/**
 * Crea el stack de postproceso sobre un visor del núcleo.
 *
 * @param {Object} viewer  visor de createViewer (debe ser `.supported` y WebGL)
 * @param {Object} opts
 *   - postfx   boolean  arrancar con el postproceso activo (por defecto false → bucle del núcleo)
 *   - ssao     boolean  incluir SSAO (por defecto true)
 *   - bloom    boolean  incluir bloom (por defecto true)
 *   - outline  boolean  incluir contorno de selección (por defecto true)
 *   - bloomStrength / bloomRadius / bloomThreshold  números del UnrealBloomPass (defaults sutiles)
 *   - outlineColor  color del contorno (por defecto cian)
 * @returns {{composer: object, setEnabled: function(boolean): void, isEnabled: function(): boolean, setSelection: function(THREE.Object3D[]): void, resize: function(): void, attach: function(): void, detach: function(): void, dispose: function(): void}}
 */
export function createPostFX(viewer, opts) {
    opts = opts || {};
    const renderer = viewer.renderer;
    const scene = viewer.scene;

    const size = renderer.getSize(new THREE.Vector2());
    const composer = new EffectComposer(renderer);
    composer.setPixelRatio(renderer.getPixelRatio());
    composer.setSize(size.x, size.y);

    const renderPass = new RenderPass(scene, viewer.camera);
    composer.addPass(renderPass);

    let ssaoPass = null;
    if (opts.ssao !== false) {
        ssaoPass = new SSAOPass(scene, viewer.camera, size.x, size.y);
        ssaoPass.kernelRadius = 8;
        ssaoPass.minDistance = 0.002;
        ssaoPass.maxDistance = 0.1;
        composer.addPass(ssaoPass);
    }

    let bloomPass = null;
    if (opts.bloom !== false) {
        bloomPass = new UnrealBloomPass(
            new THREE.Vector2(size.x, size.y),
            typeof opts.bloomStrength === 'number' ? opts.bloomStrength : 0.35,
            typeof opts.bloomRadius === 'number' ? opts.bloomRadius : 0.4,
            typeof opts.bloomThreshold === 'number' ? opts.bloomThreshold : 0.85,
        );
        composer.addPass(bloomPass);
    }

    let outlinePass = null;
    if (opts.outline !== false) {
        outlinePass = new OutlinePass(new THREE.Vector2(size.x, size.y), scene, viewer.camera);
        outlinePass.edgeStrength = 3.0;
        outlinePass.edgeGlow = 0.3;
        outlinePass.edgeThickness = 1.0;
        outlinePass.visibleEdgeColor.set(opts.outlineColor !== undefined ? opts.outlineColor : 0x38bdf8);
        outlinePass.hiddenEdgeColor.set(0x1e3a5f);
        composer.addPass(outlinePass);
    }

    // OutputPass final: aplica tone-mapping y espacio de color de salida (antes lo hacía el renderer).
    const outputPass = new OutputPass();
    composer.addPass(outputPass);

    // Ajusta el composer y los pases dependientes del tamaño al tamaño actual del renderer.
    function resize() {
        const current = renderer.getSize(new THREE.Vector2());
        composer.setPixelRatio(renderer.getPixelRatio());
        composer.setSize(current.x, current.y);
        if (ssaoPass) { ssaoPass.setSize(current.x, current.y); }
        if (bloomPass) { bloomPass.setSize(current.x, current.y); }
        if (outlinePass) { outlinePass.setSize(current.x, current.y); }
    }

    function setSelection(objects) {
        if (outlinePass) { outlinePass.selectedObjects = Array.isArray(objects) ? objects : []; }
    }

    // ── Control del bucle: cuando el postproceso está activo, dibujamos nosotros (no el núcleo) ────────────
    let enabled = false;
    let rafId = null;
    const clock = new THREE.Clock();
    const lastSize = new THREE.Vector2(size.x, size.y);

    function loop() {
        if (!enabled) { return; }
        rafId = requestAnimationFrame(loop);
        const dt = clock.getDelta();
        if (viewer.controls) { viewer.controls.update(); }
        // El pase de render y el outline deben apuntar a la cámara VIGENTE (puede alternar orto/persp).
        renderPass.camera = viewer.camera;
        if (ssaoPass) { ssaoPass.camera = viewer.camera; }
        if (outlinePass) { outlinePass.renderCamera = viewer.camera; }
        // Resize perezoso: si el renderer cambió de tamaño (ResizeObserver del núcleo), seguir al composer.
        const now = renderer.getSize(new THREE.Vector2());
        if (now.x !== lastSize.x || now.y !== lastSize.y) { lastSize.copy(now); resize(); }
        if (typeof viewer.onFrame === 'function') { viewer.onFrame(dt, clock.elapsedTime, viewer); }
        composer.render(dt);
    }

    function attach() {
        if (enabled) { return; }
        enabled = true;
        if (typeof viewer.stop === 'function') { viewer.stop(); }
        clock.start();
        resize();
        rafId = requestAnimationFrame(loop);
    }

    function detach() {
        if (!enabled) { return; }
        enabled = false;
        if (rafId !== null) { cancelAnimationFrame(rafId); rafId = null; }
        if (typeof viewer.start === 'function') { viewer.start(); }
    }

    function setEnabled(on) { if (on) { attach(); } else { detach(); } }

    function dispose() {
        detach();
        if (typeof composer.dispose === 'function') { composer.dispose(); }
        if (ssaoPass && typeof ssaoPass.dispose === 'function') { ssaoPass.dispose(); }
        if (bloomPass && typeof bloomPass.dispose === 'function') { bloomPass.dispose(); }
        if (outlinePass && typeof outlinePass.dispose === 'function') { outlinePass.dispose(); }
        if (typeof outputPass.dispose === 'function') { outputPass.dispose(); }
    }

    if (opts.postfx === true) { attach(); }

    return {
        composer: composer,
        setEnabled: setEnabled,
        isEnabled: function () { return enabled; },
        setSelection: setSelection,
        resize: resize,
        attach: attach,
        detach: detach,
        dispose: dispose,
    };
}

export default { createPostFX };
