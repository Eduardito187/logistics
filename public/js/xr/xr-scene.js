/*
 * MÓDULO XR — Escena del almacén para inmersión + overlay (soporte compartido de XR-001/002/003).
 *
 * Reconstruye el gemelo del almacén (GW/E3D) a partir del MISMO `layout` que ya consume
 * `dismac-warehouse3d.js` (envolvente + bins con pos/dim/ocupación), pero en una versión LIGERA pensada
 * para headset/tablet: piso + un lote INSTANCIADO de bins (reusa `core.InstancedBoxes`, un draw-call) +
 * marca de salida. No depende del visor de escritorio ni toca su código.
 *
 * Unidades: el almacén está en METROS (gotcha conocido: catálogo/vehículo en cm, almacén en m). Las
 * coordenadas replican el mapeo del gemelo de escritorio: three (x, y, z) = (pos_x, pos_z, pos_y), con
 * el centro desplazado media dimensión. CERO CDN: no hace fetch; `three` se resuelve por el importmap
 * self-host y `core` lo pasa el consumidor (núcleo 3D self-host ya importado).
 */

// Paleta de ocupación (misma semántica que el gemelo: vacío verde, parcial ámbar, lleno rojo).
const COLOR_EMPTY = 0x22c55e;
const COLOR_PARTIAL = 0xf59e0b;
const COLOR_FULL = 0xef4444;
const COLOR_EXIT = 0x38bdf8;

// Dimensión positiva o 1 por defecto (tolerante a datos incompletos).
function dimOf(bin, key) {
    const v = bin[key];
    return typeof v === 'number' && v > 0 ? v : 1;
}

// ¿El bin tiene coordenadas? (si no, no se dibuja; igual que el gemelo de escritorio).
function isPlaced(bin) {
    return typeof bin.pos_x === 'number' && typeof bin.pos_y === 'number' && typeof bin.pos_z === 'number';
}

// Fracción de ocupación 0..1 (volumen si se conoce; si no, señal binaria por cantidad).
function occupancyRatio(bin) {
    const used = bin.used_volume_m3;
    const max = bin.max_volume_m3;
    if (typeof used === 'number' && typeof max === 'number' && max > 0) {
        return Math.max(0, Math.min(1, used / max));
    }
    if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) { return 0.5; }
    return 0;
}

function colorForRatio(ratio) {
    if (ratio <= 0) { return COLOR_EMPTY; }
    if (ratio >= 0.85) { return COLOR_FULL; }
    return COLOR_PARTIAL;
}

// Código legible del bin (NUNCA UUID; regla dura del admin). Cae al nombre o a un correlativo.
function binCode(bin, index) {
    return String(bin.code || bin.name || ('BIN-' + (index + 1)));
}

/**
 * Construye el grupo 3D del almacén ligero para XR.
 *
 * @param  object THREE   Módulo three ya importado.
 * @param  object core    Núcleo 3D (para `InstancedBoxes`).
 * @param  object layout  Layout del nodo (envelope + bins), igual que el gemelo de escritorio.
 * @return object         { group, picks, size, center, dispose } — picks: [{ code, center:Vector3, ratio }].
 */
export function buildWarehouseScene(THREE, core, layout) {
    layout = layout || {};
    const group = new THREE.Group();
    const env = layout.envelope || null;
    const allBins = Array.isArray(layout.bins) ? layout.bins : [];
    const placed = allBins.filter(isPlaced);

    // Tamaño de la envolvente: del dato si existe; si no, se deriva de los bins (tolerante).
    let w = env && env.width > 0 ? env.width : 0;
    let d = env && env.depth > 0 ? env.depth : 0;
    let h = env && env.height > 0 ? env.height : 0;
    for (let i = 0; i < placed.length; i++) {
        const bin = placed[i];
        w = Math.max(w, bin.pos_x + dimOf(bin, 'dim_w'));
        d = Math.max(d, bin.pos_y + dimOf(bin, 'dim_d'));
        h = Math.max(h, bin.pos_z + dimOf(bin, 'dim_h'));
    }
    if (w <= 0) { w = 20; }
    if (d <= 0) { d = 20; }
    if (h <= 0) { h = 4; }

    const disposables = [];

    // Piso mate con grilla, anclado en la esquina (0,0) como el gemelo de escritorio.
    const floorGeo = new THREE.PlaneGeometry(w, d);
    const floorMat = new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.95, metalness: 0 });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.rotation.x = -Math.PI / 2;
    floor.position.set(w / 2, 0, d / 2);
    floor.receiveShadow = true;
    group.add(floor);
    disposables.push(floorGeo, floorMat);

    const grid = new THREE.GridHelper(Math.max(w, d), Math.max(2, Math.round(Math.max(w, d))), 0x334155, 0x1f2a3a);
    grid.position.set(w / 2, 0.01, d / 2);
    group.add(grid);
    disposables.push(grid.geometry, grid.material);

    // Bins instanciados (reusa E3D). Cada instancia lleva su color de ocupación.
    const picks = [];
    if (placed.length > 0 && core && typeof core.InstancedBoxes === 'function') {
        const boxes = new core.InstancedBoxes({ count: placed.length, castShadow: true, receiveShadow: false });
        for (let i = 0; i < placed.length; i++) {
            const bin = placed[i];
            const dw = dimOf(bin, 'dim_w');
            const dd = dimOf(bin, 'dim_d');
            const dh = dimOf(bin, 'dim_h');
            const ratio = occupancyRatio(bin);
            const cx = bin.pos_x + dw / 2;
            const cy = bin.pos_z + dh / 2;
            const cz = bin.pos_y + dd / 2;
            boxes.set(i, { position: [cx, cy, cz], size: [dw, dh, dd], color: colorForRatio(ratio) });
            picks.push({ code: binCode(bin, i), center: new THREE.Vector3(cx, cy, cz), ratio });
        }
        boxes.commit();
        group.add(boxes.object3d);
        disposables.push(boxes); // InstancedBoxes expone dispose()
    }

    // Marca de salida (muelle): un pilar fino sobre el punto de salida, para orientarse en VR.
    const exit = (env && typeof env.exit_x === 'number' && typeof env.exit_y === 'number')
        ? { x: env.exit_x, z: env.exit_y }
        : { x: 0, z: 0 };
    const exitGeo = new THREE.CylinderGeometry(0.15, 0.15, 2.4, 12);
    const exitMat = new THREE.MeshStandardMaterial({ color: COLOR_EXIT, emissive: COLOR_EXIT, emissiveIntensity: 0.4 });
    const exitMesh = new THREE.Mesh(exitGeo, exitMat);
    exitMesh.position.set(exit.x, 1.2, exit.z);
    group.add(exitMesh);
    disposables.push(exitGeo, exitMat);

    return {
        group,
        picks,
        size: new THREE.Vector3(w, h, d),
        center: new THREE.Vector3(w / 2, h / 2, d / 2),
        dispose() {
            for (let i = 0; i < disposables.length; i++) {
                const o = disposables[i];
                if (o && typeof o.dispose === 'function') { o.dispose(); }
            }
        },
    };
}

/**
 * Crea un overlay a pantalla completa (fixed) para alojar el lienzo XR, el botón Enter/Exit y una línea
 * de estado. Todo texto visible en INGLÉS (el consumidor pasa `labels` ya traducidos por es.json).
 *
 * @param  object labels   { title, close, status }.
 * @param  object onClose  Callback opcional al pulsar Close (antes de quitar el overlay del DOM).
 * @return object          { root, mount, statusEl, buttonSlot, closeBtn, setStatus, close }.
 */
export function createXrOverlay(labels, onClose) {
    labels = labels || {};
    const root = document.createElement('div');
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-label', labels.title || 'Immersive view');
    root.style.cssText = 'position:fixed;inset:0;z-index:9999;background:#0b1220;display:flex;flex-direction:column;';

    const bar = document.createElement('div');
    bar.style.cssText = 'display:flex;align-items:center;gap:.75rem;padding:.6rem .9rem;'
        + 'border-bottom:1px solid rgba(148,163,184,.25);color:#e5e7eb;font:600 .95rem ui-sans-serif,system-ui,sans-serif;';
    const title = document.createElement('span');
    title.textContent = labels.title || 'Immersive view';
    const buttonSlot = document.createElement('span');
    buttonSlot.style.cssText = 'margin-left:auto;display:flex;gap:.5rem;align-items:center;';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.textContent = labels.close || 'Close';
    closeBtn.style.cssText = 'background:rgba(255,255,255,.08);color:#e5e7eb;border:1px solid rgba(148,163,184,.3);'
        + 'border-radius:.4rem;padding:.35rem .7rem;font-size:.8rem;cursor:pointer;';
    bar.appendChild(title);
    bar.appendChild(buttonSlot);
    bar.appendChild(closeBtn);

    const mount = document.createElement('div');
    mount.style.cssText = 'position:relative;flex:1;min-height:0;';

    const statusEl = document.createElement('div');
    statusEl.setAttribute('aria-live', 'polite');
    statusEl.style.cssText = 'position:absolute;left:.75rem;bottom:.75rem;max-width:80%;color:#e5e7eb;'
        + 'background:rgba(15,23,42,.82);border:1px solid rgba(148,163,184,.35);border-radius:.4rem;'
        + 'padding:.4rem .6rem;font:.8rem/1.4 ui-sans-serif,system-ui,sans-serif;';
    statusEl.textContent = labels.status || '';
    mount.appendChild(statusEl);

    root.appendChild(bar);
    root.appendChild(mount);

    function close() {
        if (root.parentNode) { root.parentNode.removeChild(root); }
    }
    closeBtn.addEventListener('click', () => {
        if (typeof onClose === 'function') { onClose(); }
        close();
    });

    return {
        root,
        mount,
        statusEl,
        buttonSlot,
        closeBtn,
        setStatus(text) { statusEl.textContent = text == null ? '' : String(text); },
        close,
    };
}
