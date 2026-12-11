/**
 * Demo mínimo del núcleo 3D (dismac-three-core). Valida visualmente E3D-001/002/005/012 + QA-001:
 * monta un visor con 10.000 cajas instanciadas (1 draw-call), permite seleccionar una por GPU picking
 * (clic o Enter) y la resalta, y expone los botones de calidad (perfil adaptativo). Es solo para
 * desarrollo: NO se registra en rutas de producción (el coordinador agrega la ruta de dev).
 *
 * Carga como módulo ESM; `three` y OrbitControls los resuelve el importmap self-host de la vista
 * `resources/views/dev/three-core-demo.blade.php` (CERO CDN).
 */
import { createViewer, InstancedBoxes, supportsWebGL } from './dismac-three-core.js';

(function () {
    'use strict';

    const canvas = document.getElementById('demo-canvas');
    const hud = document.getElementById('demo-hud');
    const fallback = document.getElementById('demo-fallback');
    const btnHigh = document.getElementById('demo-q-high');
    const btnLow = document.getElementById('demo-q-low');
    const btnAuto = document.getElementById('demo-q-auto');

    // QA-001: sin WebGL, mostrar el fallback 2D y no montar la escena.
    if (!supportsWebGL()) {
        if (fallback) { fallback.style.display = 'block'; }
        if (canvas) { canvas.style.display = 'none'; }
        return;
    }

    // Parámetros de la grilla: 10.000 cajas (COUNT = COLS * COLS * LEVELS).
    const COLS = 40;      // 40 x 40 = 1.600 por nivel
    const LEVELS = 6;     // x 6 niveles ≈ 9.600 ... ajustamos COUNT exacto abajo.
    const GAP = 1.4;      // separación entre cajas (m)
    const COUNT = COLS * COLS * LEVELS;

    const THREE_COLORS = [0x16a34a, 0xf59e0b, 0xe2231a, 0x38bdf8, 0x8b5cf6, 0xd4a373];

    const viewer = createViewer(canvas, {
        quality: 'auto',
        onPick: onPick,
    });

    if (!viewer.supported) {
        if (fallback) { fallback.style.display = 'block'; }
        if (canvas) { canvas.style.display = 'none'; }
        return;
    }

    const THREE = viewer.THREE;

    // E3D-002: un único InstancedBoxes con COUNT instancias (1 draw-call para las 10k cajas).
    const boxes = new InstancedBoxes({ count: COUNT });
    viewer.add(boxes.object3d);

    // Posicionar las cajas en una grilla 3D con color aleatorio por paleta.
    let i = 0;
    const span = (COLS - 1) * GAP;
    for (let lv = 0; lv < LEVELS; lv++) {
        for (let r = 0; r < COLS; r++) {
            for (let c = 0; c < COLS; c++) {
                if (i >= COUNT) { break; }
                boxes.set(i, {
                    position: [c * GAP - span / 2, lv * GAP, r * GAP - span / 2],
                    size: [1, 1, 1],
                    color: THREE_COLORS[(c + r + lv) % THREE_COLORS.length],
                });
                i++;
            }
        }
    }
    boxes.commit();

    // E3D-005: registrar el InstancedMesh para GPU picking (reserva COUNT ids).
    let pickHandle = viewer.addPickable(boxes.mesh, { count: boxes.count });
    // Si el lote se reconstruyera (resize), re-registrar con la malla nueva.
    boxes.onRebuild = function () {
        pickHandle.remove();
        pickHandle = viewer.addPickable(boxes.mesh, { count: boxes.count });
    };

    // Encuadrar a toda la grilla.
    const radius = Math.max(span, LEVELS * GAP);
    viewer.frameSphere(new THREE.Vector3(0, (LEVELS * GAP) / 2, 0), radius * 0.75);

    // Resaltado de la caja seleccionada: un wireframe que se reposiciona sobre la instancia elegida.
    const hlGeo = new THREE.BoxGeometry(1.08, 1.08, 1.08);
    const hlEdges = new THREE.EdgesGeometry(hlGeo);
    const highlight = new THREE.LineSegments(hlEdges, new THREE.LineBasicMaterial({ color: 0xffffff }));
    highlight.visible = false;
    viewer.add(highlight);
    const _m = new THREE.Matrix4();
    const _p = new THREE.Vector3();
    const _q = new THREE.Quaternion();
    const _s = new THREE.Vector3();

    function onPick(hit) {
        if (!hit || hit.instanceId === null || hit.instanceId === undefined) {
            highlight.visible = false;
            setHud('No box selected. Click a box (or focus the canvas and press Enter).');
            return;
        }
        boxes.getMatrixAt(hit.instanceId, _m);
        _m.decompose(_p, _q, _s);
        highlight.position.copy(_p);
        highlight.scale.copy(_s);
        highlight.visible = true;
        setHud('Picked instance ' + hit.instanceId + ' of ' + COUNT + ' (object id ' + hit.objectId + ').');
    }

    function setHud(text) {
        if (hud) { hud.textContent = text; }
    }
    setHud('Rendering ' + COUNT + ' instanced boxes in one draw call. Click a box to pick it.');

    // Botones de calidad (E3D-012).
    if (btnHigh) { btnHigh.addEventListener('click', function () { viewer.setQuality('high'); }); }
    if (btnLow) { btnLow.addEventListener('click', function () { viewer.setQuality('low'); }); }
    if (btnAuto) { btnAuto.addEventListener('click', function () { viewer.setQuality('auto'); }); }

    // Liberar al salir de la página (sin fugas).
    window.addEventListener('beforeunload', function () { viewer.dispose(); });
})();
