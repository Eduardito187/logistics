/**
 * dismac-three-core — Núcleo 3D reutilizable (Ola 0 fundacional del roadmap 3D, códigos E3D-001/002/005/012
 * + base de QA-001). Módulo ESM SELF-HOST (CERO CDN): el consumidor resuelve `three` por un <script type=
 * "importmap"> self-host que apunta SOLO a `asset('vendor/three/...')`. Este núcleo es AGNÓSTICO del dominio:
 * lo consumen el gemelo de almacén, la estiba del camión y futuros visores. NO contiene nada del almacén.
 *
 * ────────────────────────────────────────────────────────────────────────────────────────────────────────
 * API PÚBLICA
 * ────────────────────────────────────────────────────────────────────────────────────────────────────────
 *
 *   import { createViewer, InstancedBoxes, supportsWebGL } from './dismac-three-core.js';
 *
 *   supportsWebGL(): boolean
 *       true si el navegador puede crear un contexto WebGL/WebGL2 (QA-001). Si es false, el consumidor
 *       debe mostrar un fallback 2D (plano SVG + tabla) y NO llamar a createViewer esperando una escena.
 *
 *   createViewer(canvasOrContainer, opts): Viewer
 *       Crea el visor. `canvasOrContainer` puede ser un <canvas> o un contenedor (se le crea el canvas).
 *       Si no hay WebGL, DEVUELVE un objeto con `{ supported: false, dispose() }` (NO lanza): el consumidor
 *       comprueba `viewer.supported` para decidir el fallback. opts (todas opcionales):
 *         - orthographic   boolean  usar cámara ortográfica en vez de perspectiva (por defecto false)
 *         - fov            number   campo de visión de la perspectiva (por defecto 55)
 *         - near, far      number   planos de recorte (se reajustan al encuadrar)
 *         - background     color    color de fondo de la escena (hex/THREE.Color; por defecto 0x0b1220)
 *         - pixelRatioCap  number   tope de devicePixelRatio (por defecto 2)
 *         - antialias      boolean  antialias del renderer (por defecto true; se fija al crear)
 *         - quality        string   'auto' | 'high' | 'low' (por defecto 'auto'; ver setQuality)
 *         - shadows        boolean  habilitar sombras suaves (por defecto true; 'low'/auto-bajo las apaga)
 *         - autoStart      boolean  arrancar el bucle de render al crear (por defecto true)
 *         - keyboard       boolean  control por teclado del canvas (flechas rotan, +/- zoom; por defecto true)
 *         - onReady(viewer)              hook: una vez, tras montar la escena.
 *         - onPick({ objectId, instanceId, x, y, event })  hook: al seleccionar (clic/Enter). instanceId es
 *                                        null para objetos no instanciados.
 *         - onFrame(dt, elapsed, viewer) hook: cada frame (dt y elapsed en segundos).
 *
 *   Viewer (objeto devuelto):
 *     Propiedades expuestas para que el consumidor monte SU dominio:
 *       .supported  boolean          false solo si no hay WebGL.
 *       .THREE      módulo three      (reexportado para no re-importar en el consumidor).
 *       .scene, .camera, .renderer, .controls
 *     Métodos:
 *       .add(obj3d) / .remove(obj3d)          agregar/quitar al grupo de mundo del visor.
 *       .start() / .stop()                    arrancar/detener el bucle de render.
 *       .renderOnce()                         forzar un frame (útil si el bucle está detenido).
 *       .setQuality('auto'|'high'|'low')      E3D-012: perfil adaptativo (ver abajo).
 *       .useOrthographic(boolean)             cambiar entre perspectiva y ortográfica preservando encuadre.
 *       .frameSphere(center, radius)          encuadrar la cámara a una esfera (Vector3 + radio en metros).
 *       .frameBox(box3)                       encuadrar a un THREE.Box3.
 *       .addPickable(obj3d, { count })        E3D-005: registrar un objeto para GPU picking. Para un
 *                                             InstancedMesh pasar `count` = nº de instancias (o se lee de
 *                                             .count). Devuelve un handle { objectId, remove() }.
 *       .removePickable(objOrHandle)          quitar del registro de picking.
 *       .pickAt(x, y) -> { objectId, instanceId } | null
 *                                             E3D-005: selección O(1) por color-buffer en GPU. x,y en
 *                                             píxeles CSS relativos al canvas (como pointer offsetX/offsetY).
 *       .onReady/.onPick/.onFrame             asignables también tras crear (además de por opts).
 *       .dispose()                            liberación ESTRICTA: detiene el bucle, desconecta el
 *                                             ResizeObserver, quita listeners, libera geometrías/materiales/
 *                                             texturas/render-targets y el renderer. SPA-safe.
 *
 *   InstancedBoxes — E3D-002: miles de cajas/bins en 1 draw-call por material.
 *       const boxes = new InstancedBoxes({ count: 10000, material });   // material opcional
 *       viewer.add(boxes.object3d);                                     // agregar UNA vez
 *       const handle = viewer.addPickable(boxes.mesh, { count: boxes.count });
 *       boxes.set(i, { position:[x,y,z], size:[w,h,d], color: 0xff0000 });
 *       boxes.resize(n);     // cambia cuántas instancias se dibujan (rebuild si supera la capacidad)
 *       boxes.commit();      // subir matrices/colores a la GPU (llamar tras una tanda de set())
 *       boxes.dispose();     // liberar
 *     Objetivo de diseño: ~100k instancias fluidas (geometría unitaria compartida + atributos por instancia).
 *
 * ────────────────────────────────────────────────────────────────────────────────────────────────────────
 * E3D-012 — PERFIL ADAPTATIVO
 *   setQuality('high'): pixelRatio hasta pixelRatioCap, sombras ON (PCFSoft, 2048).
 *   setQuality('low'):  pixelRatio 1, sombras OFF. Para tablet/móvil/gama baja.
 *   setQuality('auto'): arranca por heurística (pantalla chica o coarse pointer → low) y MIDE fps; si el fps
 *                       sostenido cae bajo el umbral, baja a 'low' solo (no vuelve a subir para no oscilar).
 *   Nota: `antialias` se fija al crear el renderer (no se puede cambiar en caliente); 'low' NO lo togglea.
 *
 * EJEMPLO MÍNIMO (ver demo.js):
 *   if (!supportsWebGL()) { mostrarFallback2D(); }
 *   else {
 *     const viewer = createViewer(document.getElementById('c'), {
 *       onReady: (v) => { ... }, onPick: ({ objectId, instanceId }) => { ... },
 *     });
 *     if (!viewer.supported) { mostrarFallback2D(); }
 *   }
 *
 * CERO CDN: este archivo no descarga nada; `three` y `OrbitControls` salen del importmap self-host del
 * consumidor. Accesibilidad: el canvas recibe tabindex, foco visible y control por teclado (QA-002 base).
 */

import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

// ── GPU picking (E3D-005): shaders que CODIFICAN un id entero en el color RGB de 24 bits ──────────────────
// Se renderiza solo lo "pickable" a un WebGLRenderTarget y se lee 1 píxel: selección O(1) sin raycast CPU.
// Se usa ShaderMaterial (GLSL3) a propósito: evita el tone-mapping y la gestión de color que SÍ aplican los
// materiales integrados, que corromperían los ids leídos. El id 0 queda reservado para "fondo / nada".

// Versión instanciada: id = uBase + gl_InstanceID (requiere WebGL2 por gl_InstanceID).
const PICK_VERT_INSTANCED = `
flat out vec3 vPickColor;
uniform float uBase;
void main() {
    float id = uBase + float(gl_InstanceID);
    float r = floor(id / 65536.0);
    float g = floor(mod(id, 65536.0) / 256.0);
    float b = mod(id, 256.0);
    vPickColor = vec3(r, g, b) / 255.0;
    gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0);
}`;

// Versión no instanciada (una malla = un id): id = uBase, sin gl_InstanceID.
const PICK_VERT_SINGLE = `
flat out vec3 vPickColor;
uniform float uBase;
void main() {
    float id = uBase;
    float r = floor(id / 65536.0);
    float g = floor(mod(id, 65536.0) / 256.0);
    float b = mod(id, 256.0);
    vPickColor = vec3(r, g, b) / 255.0;
    gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
}`;

const PICK_FRAG = `
flat in vec3 vPickColor;
void main() {
    gl_FragColor = vec4(vPickColor, 1.0);
}`;

/**
 * QA-001 — ¿el navegador soporta WebGL? Crea un canvas de prueba y pide el contexto. No deja nada colgado.
 * @returns {boolean}
 */
export function supportsWebGL() {
    try {
        const canvas = document.createElement('canvas');
        const gl = canvas.getContext('webgl2')
            || canvas.getContext('webgl')
            || canvas.getContext('experimental-webgl');
        return !!(window.WebGLRenderingContext && gl);
    } catch (e) {
        return false;
    }
}

/**
 * E3D-002 — Lote de cajas instanciadas: un InstancedMesh con geometría unitaria compartida, un draw-call por
 * material, color y matriz por instancia. Pensado para decenas de miles de cajas/bins. El consumidor agrega
 * `object3d` a la escena una sola vez; si `resize` supera la capacidad, se reconstruye el InstancedMesh (y se
 * dispara `onRebuild` para que el picking se vuelva a registrar).
 */
export class InstancedBoxes {
    /**
     * @param {Object} opts
     *   - count     nº de instancias (capacidad inicial). Por defecto 1.
     *   - material  THREE.Material compartido (por defecto MeshStandardMaterial mate, color por instancia).
     *   - geometry  THREE.BufferGeometry unitaria (por defecto BoxGeometry(1,1,1); NO se libera si es propia).
     *   - castShadow / receiveShadow  booleanos (por defecto true).
     */
    constructor(opts) {
        opts = opts || {};
        this.object3d = new THREE.Group();
        this._ownGeometry = !opts.geometry;
        this.geometry = opts.geometry || new THREE.BoxGeometry(1, 1, 1);
        this._ownMaterial = !opts.material;
        this.material = opts.material || new THREE.MeshStandardMaterial({ roughness: 0.75, metalness: 0.0 });
        this._castShadow = opts.castShadow !== false;
        this._receiveShadow = opts.receiveShadow !== false;
        this._capacity = Math.max(1, opts.count | 0 || 1);
        this.count = this._capacity;
        this._m = new THREE.Matrix4();
        this._q = new THREE.Quaternion();
        this._p = new THREE.Vector3();
        this._s = new THREE.Vector3(1, 1, 1);
        this._c = new THREE.Color();
        // Hook que el visor engancha para re-registrar el picking cuando se reconstruye la malla.
        this.onRebuild = null;
        this._build(this._capacity);
    }

    // Crea (o recrea) el InstancedMesh interno con la capacidad dada.
    _build(capacity) {
        if (this.mesh) {
            this.object3d.remove(this.mesh);
            this.mesh.dispose();
        }
        const mesh = new THREE.InstancedMesh(this.geometry, this.material, capacity);
        mesh.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(capacity * 3), 3);
        mesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
        mesh.castShadow = this._castShadow;
        mesh.receiveShadow = this._receiveShadow;
        mesh.count = Math.min(this.count, capacity);
        this._capacity = capacity;
        this.mesh = mesh;
        this.object3d.add(mesh);
    }

    /**
     * Fija una instancia. `position` y `size` son [x,y,z] (centro y lado en metros); `color` es hex/THREE.Color.
     * NO sube a la GPU: llamar `commit()` tras la tanda. Fuera de rango se ignora en silencio.
     */
    set(index, props) {
        if (index < 0 || index >= this._capacity || !this.mesh) { return; }
        props = props || {};
        const pos = props.position || [0, 0, 0];
        const size = props.size || [1, 1, 1];
        this._p.set(pos[0] || 0, pos[1] || 0, pos[2] || 0);
        this._s.set(size[0] || 1, size[1] || 1, size[2] || 1);
        this._m.compose(this._p, this._q.identity(), this._s);
        this.mesh.setMatrixAt(index, this._m);
        if (props.color !== undefined && props.color !== null) {
            this._c.set(props.color);
            this.mesh.setColorAt(index, this._c);
        }
    }

    // Lee la matriz de una instancia (por si el consumidor la necesita, p. ej. para resaltar).
    getMatrixAt(index, out) {
        const m = out || new THREE.Matrix4();
        if (this.mesh && index >= 0 && index < this._capacity) { this.mesh.getMatrixAt(index, m); }
        return m;
    }

    /**
     * Cambia cuántas instancias se dibujan. Si `n` <= capacidad, solo ajusta `mesh.count` (barato). Si supera
     * la capacidad, reconstruye el InstancedMesh (se pierden las matrices previas; el consumidor debe re-set).
     * Dispara `onRebuild(this)` cuando reconstruye (para re-registrar el picking con la malla nueva).
     */
    resize(n) {
        n = Math.max(0, n | 0);
        this.count = n;
        if (n <= this._capacity) {
            this.mesh.count = n;
            return;
        }
        this._build(n);
        if (typeof this.onRebuild === 'function') { this.onRebuild(this); }
    }

    // Sube matrices y colores a la GPU. Llamar tras una tanda de set().
    commit() {
        if (!this.mesh) { return; }
        this.mesh.instanceMatrix.needsUpdate = true;
        if (this.mesh.instanceColor) { this.mesh.instanceColor.needsUpdate = true; }
        this.mesh.computeBoundingSphere();
    }

    // Libera la malla y, si son propias, la geometría y el material.
    dispose() {
        if (this.mesh) {
            this.object3d.remove(this.mesh);
            this.mesh.dispose();
            this.mesh = null;
        }
        if (this._ownGeometry && this.geometry) { this.geometry.dispose(); }
        if (this._ownMaterial && this.material) { this.material.dispose(); }
    }
}

/**
 * Crea el visor 3D. Ver la cabecera para la API completa.
 * @param {HTMLElement} canvasOrContainer  <canvas> o contenedor donde montar.
 * @param {Object} opts
 * @returns {Object} viewer
 */
export function createViewer(canvasOrContainer, opts) {
    opts = opts || {};

    // QA-001: sin WebGL no se monta nada; se devuelve un flag para que el consumidor caiga a 2D.
    if (!supportsWebGL()) {
        return {
            supported: false,
            THREE: THREE,
            dispose: function () {},
            start: function () {},
            stop: function () {},
            setQuality: function () {},
            pickAt: function () { return null; },
            addPickable: function () { return { objectId: 0, remove: function () {} }; },
            removePickable: function () {},
        };
    }

    // Resolver canvas y contenedor. Si nos dan un contenedor, le creamos un canvas que ocupa el 100%.
    let canvas;
    let container;
    let ownCanvas = false;
    if (canvasOrContainer && canvasOrContainer.tagName === 'CANVAS') {
        canvas = canvasOrContainer;
        container = canvas.parentElement || canvas;
    } else {
        container = canvasOrContainer;
        canvas = document.createElement('canvas');
        canvas.style.display = 'block';
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        container.appendChild(canvas);
        ownCanvas = true;
    }
    if (!container.style.position) { container.style.position = 'relative'; }

    // Accesibilidad (QA-002 base): el canvas es focalizable, con foco visible y rol de imagen.
    if (opts.keyboard !== false) {
        if (!canvas.hasAttribute('tabindex')) { canvas.setAttribute('tabindex', '0'); }
        canvas.style.outline = canvas.style.outline || '';
        canvas.addEventListener('focus', onFocus);
        canvas.addEventListener('blur', onBlur);
    }
    function onFocus() { canvas.style.boxShadow = '0 0 0 2px #38bdf8 inset'; }
    function onBlur() { canvas.style.boxShadow = 'none'; }

    const pixelRatioCap = typeof opts.pixelRatioCap === 'number' ? opts.pixelRatioCap : 2;

    const renderer = new THREE.WebGLRenderer({ canvas: canvas, antialias: opts.antialias !== false, alpha: false });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, pixelRatioCap));
    if (THREE.ACESFilmicToneMapping) { renderer.toneMapping = THREE.ACESFilmicToneMapping; }
    renderer.toneMappingExposure = 1.05;

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(opts.background !== undefined ? opts.background : 0x0b1220);

    // Grupo de mundo: el consumidor agrega aquí su dominio; se libera entero en dispose().
    const world = new THREE.Group();
    scene.add(world);

    // Cámaras: una perspectiva y una ortográfica; se alterna conservando posición/objetivo.
    const fov = typeof opts.fov === 'number' ? opts.fov : 55;
    const near = typeof opts.near === 'number' ? opts.near : 0.1;
    const far = typeof opts.far === 'number' ? opts.far : 5000;
    const perspCam = new THREE.PerspectiveCamera(fov, 1, near, far);
    const orthoCam = new THREE.OrthographicCamera(-1, 1, 1, -1, near, far);
    perspCam.position.set(10, 12, 14);
    orthoCam.position.copy(perspCam.position);
    let camera = opts.orthographic ? orthoCam : perspCam;

    // Luces (E3D-001): ambiente + hemisferio (environment procedural, sin HDRI → CERO CDN) + direccional con
    // sombras suaves. La direccional se reubica al encuadrar.
    scene.add(new THREE.AmbientLight(0xffffff, 0.35));
    const hemi = new THREE.HemisphereLight(0x9db2d0, 0x0b1220, 0.6);
    scene.add(hemi);
    const dir = new THREE.DirectionalLight(0xffffff, 1.15);
    dir.position.set(1, 2, 1.5);
    dir.castShadow = true;
    dir.shadow.mapSize.set(2048, 2048);
    dir.shadow.bias = -0.0005;
    scene.add(dir);
    scene.add(dir.target);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.screenSpacePanning = false;

    // ── Picking (E3D-005): registro de objetos + render target + materiales de id ─────────────────────────
    const isWebGL2 = !!(renderer.capabilities && renderer.capabilities.isWebGL2);
    const pickTarget = new THREE.WebGLRenderTarget(1, 1, {
        minFilter: THREE.NearestFilter,
        magFilter: THREE.NearestFilter,
        format: THREE.RGBAFormat,
        type: THREE.UnsignedByteType,
    });
    const pickBuffer = new Uint8Array(4);
    const pickMatInstanced = new THREE.ShaderMaterial({
        uniforms: { uBase: { value: 1 } },
        vertexShader: PICK_VERT_INSTANCED,
        fragmentShader: PICK_FRAG,
        glslVersion: THREE.GLSL3,
    });
    const pickMatSingle = new THREE.ShaderMaterial({
        uniforms: { uBase: { value: 1 } },
        vertexShader: PICK_VERT_SINGLE,
        fragmentShader: PICK_FRAG,
        glslVersion: THREE.GLSL3,
    });
    // Registro: cada entrada reserva un rango [base, base+count) de ids. objectId = base (identifica al objeto).
    let pickables = [];
    let pickCursor = 1; // el id 0 es "nada/fondo".

    function addPickable(obj3d, cfg) {
        cfg = cfg || {};
        const instanced = !!(obj3d && obj3d.isInstancedMesh);
        const count = instanced ? Math.max(1, (cfg.count | 0) || obj3d.count || 1) : 1;
        const base = pickCursor;
        pickCursor += count;
        const entry = { object: obj3d, base: base, count: count, instanced: instanced };
        pickables.push(entry);
        return {
            objectId: base,
            entry: entry,
            remove: function () { removePickable(entry); },
        };
    }

    function removePickable(objOrHandle) {
        const entry = objOrHandle && objOrHandle.entry ? objOrHandle.entry : objOrHandle;
        pickables = pickables.filter(function (e) { return e !== entry && e.object !== entry; });
    }

    // Renderiza SOLO los objetos pickables a `pickTarget`, cada uno con su material de id, oculta el resto, lee
    // 1 píxel en (x,y) [CSS px del canvas] y decodifica { objectId, instanceId }. Null si pega el fondo.
    function pickAt(x, y) {
        if (pickables.length === 0) { return null; }
        // Los shaders de id usan GLSL3 (gl_InstanceID / out). En WebGL1 no compilan: no hay GPU picking.
        if (!isWebGL2) { return null; }
        const size = renderer.getDrawingBufferSize(new THREE.Vector2());
        pickTarget.setSize(size.x, size.y);

        const cssW = canvas.clientWidth || size.x;
        const cssH = canvas.clientHeight || size.y;
        let px = Math.floor(x * size.x / cssW);
        let py = Math.floor((cssH - y) * size.y / cssH); // GL: origen abajo-izquierda.
        px = Math.max(0, Math.min(size.x - 1, px));
        py = Math.max(0, Math.min(size.y - 1, py));

        // Ocultar lo que no es pickable y aplicar el material de id a lo que sí lo es.
        const hidden = [];
        const pickSet = new Set(pickables.map(function (e) { return e.object; }));
        scene.traverse(function (o) {
            if ((o.isMesh || o.isLine || o.isPoints) && !pickSet.has(o) && o.visible) {
                o.visible = false;
                hidden.push(o);
            }
        });
        const swapped = [];
        for (let i = 0; i < pickables.length; i++) {
            const e = pickables[i];
            if (!e.object || e.object.visible === false) { continue; }
            if (e.instanced && !isWebGL2) { continue; } // gl_InstanceID necesita WebGL2.
            swapped.push({ object: e.object, material: e.object.material });
            e.object.material = e.instanced ? pickMatInstanced : pickMatSingle;
            // El uniforme uBase es compartido por material; se fija justo antes de renderizar cada objeto vía
            // onBeforeRender para que cada rango de ids sea correcto aunque se comparta el material.
            e.object.onBeforeRender = (function (base, instanced) {
                return function () {
                    (instanced ? pickMatInstanced : pickMatSingle).uniforms.uBase.value = base;
                };
            })(e.base, e.instanced);
        }

        // Render del pase de picking: fondo negro (id 0). Se anula scene.background para que NO pinte su color
        // en el target (corrompería la lectura de las zonas vacías); se restaura después.
        const prevClear = renderer.getClearColor(new THREE.Color());
        const prevClearAlpha = renderer.getClearAlpha();
        const prevBackground = scene.background;
        scene.background = null;
        renderer.setClearColor(0x000000, 1);
        renderer.setRenderTarget(pickTarget);
        renderer.clear();
        renderer.render(scene, camera);
        renderer.readRenderTargetPixels(pickTarget, px, py, 1, 1, pickBuffer);
        renderer.setRenderTarget(null);
        renderer.setClearColor(prevClear, prevClearAlpha);
        scene.background = prevBackground;

        // Restaurar materiales, onBeforeRender y visibilidad.
        for (let s = 0; s < swapped.length; s++) {
            swapped[s].object.material = swapped[s].material;
            swapped[s].object.onBeforeRender = function () {};
        }
        for (let h = 0; h < hidden.length; h++) { hidden[h].visible = true; }

        const id = (pickBuffer[0] << 16) | (pickBuffer[1] << 8) | pickBuffer[2];
        if (id === 0) { return null; }
        // Buscar el rango que contiene el id → objectId (base) + instanceId (offset dentro del rango).
        for (let i = 0; i < pickables.length; i++) {
            const e = pickables[i];
            if (id >= e.base && id < e.base + e.count) {
                return { objectId: e.base, instanceId: e.instanced ? (id - e.base) : null };
            }
        }
        return null;
    }

    // ── E3D-012: perfil adaptativo de calidad ─────────────────────────────────────────────────────────────
    const wantShadows = opts.shadows !== false;
    let quality = 'high';
    renderer.shadowMap.enabled = wantShadows;
    if (THREE.PCFSoftShadowMap) { renderer.shadowMap.type = THREE.PCFSoftShadowMap; }

    function setQuality(level) {
        if (level === 'auto') {
            // Heurística inicial: pantalla chica o puntero grueso (táctil) → arrancar en 'low'.
            const smallScreen = Math.min(window.innerWidth, window.innerHeight) < 700;
            const coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
            applyQuality((smallScreen || coarse) ? 'low' : 'high');
            autoQuality = true;
            fpsSamples = 0;
            fpsAccum = 0;
            return;
        }
        autoQuality = false;
        applyQuality(level);
    }

    function applyQuality(level) {
        quality = level === 'low' ? 'low' : 'high';
        if (quality === 'low') {
            renderer.setPixelRatio(1);
            renderer.shadowMap.enabled = false;
            dir.castShadow = false;
        } else {
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, pixelRatioCap));
            renderer.shadowMap.enabled = wantShadows;
            dir.castShadow = wantShadows;
        }
        renderer.shadowMap.needsUpdate = true;
        resize();
    }

    let autoQuality = false;
    let fpsAccum = 0;
    let fpsSamples = 0;

    // ── Resize observer (E3D-001): ajusta renderer + cámara al tamaño del contenedor ──────────────────────
    function resize() {
        const w = Math.max(1, container.clientWidth || canvas.clientWidth || 1);
        const h = Math.max(1, container.clientHeight || canvas.clientHeight || 1);
        renderer.setSize(w, h, false);
        const aspect = w / h;
        if (perspCam.isPerspectiveCamera) {
            perspCam.aspect = aspect;
            perspCam.updateProjectionMatrix();
        }
        // La ortográfica mantiene el alto encuadrado y ajusta el ancho por aspecto.
        const halfH = (orthoCam.top - orthoCam.bottom) / 2 || 1;
        orthoCam.left = -halfH * aspect;
        orthoCam.right = halfH * aspect;
        orthoCam.updateProjectionMatrix();
    }

    let ro = null;
    if (typeof ResizeObserver !== 'undefined') {
        ro = new ResizeObserver(resize);
        ro.observe(container);
    } else {
        window.addEventListener('resize', resize);
    }

    // ── Encuadre de cámara a una esfera / caja ────────────────────────────────────────────────────────────
    function frameSphere(center, radius) {
        radius = radius > 0 ? radius : 10;
        controls.target.copy(center);
        controls.minDistance = Math.max(0.3, radius * 0.2);
        controls.maxDistance = radius * 8;
        const dist = radius * 2.2;
        camera.position.set(center.x + dist * 0.7, center.y + dist * 0.6, center.z + dist * 0.8);
        if (perspCam.isPerspectiveCamera) {
            perspCam.near = Math.max(0.05, radius / 1000);
            perspCam.far = radius * 60;
            perspCam.updateProjectionMatrix();
        }
        orthoCam.top = radius * 1.2;
        orthoCam.bottom = -radius * 1.2;
        orthoCam.near = 0.05;
        orthoCam.far = radius * 60;
        resize();
        // Reubicar la luz direccional y su cámara de sombra para cubrir la escena.
        dir.position.set(center.x + radius * 0.6, center.y + radius * 1.6, center.z + radius * 0.4);
        dir.target.position.copy(center);
        dir.target.updateMatrixWorld();
        if (dir.shadow && dir.shadow.camera) {
            const s = radius * 1.3;
            const sc = dir.shadow.camera;
            sc.left = -s; sc.right = s; sc.top = s; sc.bottom = -s;
            sc.near = 0.5; sc.far = radius * 6;
            sc.updateProjectionMatrix();
        }
        controls.update();
    }

    function frameBox(box3) {
        const center = box3.getCenter(new THREE.Vector3());
        const radius = box3.getSize(new THREE.Vector3()).length() / 2;
        frameSphere(center, radius);
    }

    function useOrthographic(on) {
        const target = on ? orthoCam : perspCam;
        if (target === camera) { return; }
        target.position.copy(camera.position);
        camera = target;
        controls.object = camera;
        resize();
        controls.update();
    }

    // ── Teclado (QA-002 base): flechas orbitan, +/- (y PageUp/Down) hacen zoom ───────────────────────────
    const _sph = new THREE.Spherical();
    const _off = new THREE.Vector3();
    function onKeyDown(e) {
        const step = Math.PI / 24;
        _off.copy(camera.position).sub(controls.target);
        _sph.setFromVector3(_off);
        let handled = true;
        if (e.key === 'ArrowLeft') { _sph.theta -= step; }
        else if (e.key === 'ArrowRight') { _sph.theta += step; }
        else if (e.key === 'ArrowUp') { _sph.phi = Math.max(0.05, _sph.phi - step); }
        else if (e.key === 'ArrowDown') { _sph.phi = Math.min(Math.PI - 0.05, _sph.phi + step); }
        else if (e.key === '+' || e.key === '=' || e.key === 'PageUp') { _sph.radius = Math.max(controls.minDistance, _sph.radius * 0.9); }
        else if (e.key === '-' || e.key === '_' || e.key === 'PageDown') { _sph.radius = Math.min(controls.maxDistance, _sph.radius * 1.1); }
        else if (e.key === 'Enter' || e.key === ' ') {
            // Selección por teclado: pickear el centro del canvas.
            const hit = pickAt((canvas.clientWidth || 2) / 2, (canvas.clientHeight || 2) / 2);
            if (typeof viewer.onPick === 'function') {
                viewer.onPick(Object.assign({ x: -1, y: -1, event: e }, hit || { objectId: 0, instanceId: null }));
            }
            handled = true;
        } else { handled = false; }
        if (handled) {
            e.preventDefault();
            _off.setFromSpherical(_sph);
            camera.position.copy(controls.target).add(_off);
            controls.update();
        }
    }
    if (opts.keyboard !== false) { canvas.addEventListener('keydown', onKeyDown); }

    // Selección con el puntero → onPick.
    function onPointerDown(e) {
        const rect = canvas.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        const hit = pickAt(x, y);
        if (typeof viewer.onPick === 'function') {
            viewer.onPick(Object.assign({ x: x, y: y, event: e }, hit || { objectId: 0, instanceId: null }));
        }
    }
    renderer.domElement.addEventListener('pointerdown', onPointerDown);

    // ── Bucle de render (E3D-001) ─────────────────────────────────────────────────────────────────────────
    const clock = new THREE.Clock();
    let rafId = null;
    let running = false;

    function loop() {
        if (!running) { return; }
        rafId = requestAnimationFrame(loop);
        const dt = clock.getDelta();
        const elapsed = clock.elapsedTime;
        controls.update();

        // E3D-012: medición de fps en modo auto; si baja sostenido, degradar a 'low' una vez.
        if (autoQuality && quality === 'high') {
            fpsAccum += dt;
            fpsSamples++;
            if (fpsSamples >= 60) {
                const avgFps = fpsSamples / fpsAccum;
                if (avgFps < 40) { applyQuality('low'); autoQuality = true; }
                fpsSamples = 0;
                fpsAccum = 0;
            }
        }

        if (typeof viewer.onFrame === 'function') { viewer.onFrame(dt, elapsed, viewer); }
        renderer.render(scene, camera);
    }

    function start() {
        if (running) { return; }
        running = true;
        clock.start();
        rafId = requestAnimationFrame(loop);
    }

    function stop() {
        running = false;
        if (rafId !== null) { cancelAnimationFrame(rafId); rafId = null; }
    }

    function renderOnce() {
        controls.update();
        renderer.render(scene, camera);
    }

    // ── Liberación ESTRICTA (E3D-001 / QA base): nada debe quedar vivo tras dispose() ─────────────────────
    let disposed = false;
    function dispose() {
        if (disposed) { return; }
        disposed = true;
        stop();
        if (ro) { ro.disconnect(); ro = null; } else { window.removeEventListener('resize', resize); }
        renderer.domElement.removeEventListener('pointerdown', onPointerDown);
        if (opts.keyboard !== false) {
            canvas.removeEventListener('keydown', onKeyDown);
            canvas.removeEventListener('focus', onFocus);
            canvas.removeEventListener('blur', onBlur);
        }
        // Liberar geometrías/materiales/texturas de toda la escena.
        scene.traverse(function (o) {
            if (o.geometry && typeof o.geometry.dispose === 'function') { o.geometry.dispose(); }
            if (o.material) {
                const mats = Array.isArray(o.material) ? o.material : [o.material];
                mats.forEach(function (m) {
                    if (!m) { return; }
                    for (const k in m) {
                        const v = m[k];
                        if (v && v.isTexture && typeof v.dispose === 'function') { v.dispose(); }
                    }
                    if (typeof m.dispose === 'function') { m.dispose(); }
                });
            }
        });
        pickMatInstanced.dispose();
        pickMatSingle.dispose();
        pickTarget.dispose();
        controls.dispose();
        renderer.dispose();
        renderer.forceContextLoss();
        if (ownCanvas && canvas.parentElement) { canvas.parentElement.removeChild(canvas); }
        pickables = [];
    }

    const viewer = {
        supported: true,
        THREE: THREE,
        scene: scene,
        world: world,
        renderer: renderer,
        controls: controls,
        get camera() { return camera; },
        add: function (o) { world.add(o); return viewer; },
        remove: function (o) { world.remove(o); return viewer; },
        start: start,
        stop: stop,
        renderOnce: renderOnce,
        setQuality: setQuality,
        useOrthographic: useOrthographic,
        frameSphere: frameSphere,
        frameBox: frameBox,
        addPickable: addPickable,
        removePickable: removePickable,
        pickAt: pickAt,
        dispose: dispose,
        onReady: typeof opts.onReady === 'function' ? opts.onReady : null,
        onPick: typeof opts.onPick === 'function' ? opts.onPick : null,
        onFrame: typeof opts.onFrame === 'function' ? opts.onFrame : null,
    };

    // Calidad inicial + primer encuadre + arranque.
    setQuality(opts.quality || 'auto');
    resize();
    frameSphere(new THREE.Vector3(0, 0, 0), 10);
    if (opts.autoStart !== false) { start(); }
    if (typeof viewer.onReady === 'function') { viewer.onReady(viewer); }

    return viewer;
}

// Exportación agrupada por conveniencia (además de los named exports de arriba).
export default { createViewer, InstancedBoxes, supportsWebGL };
