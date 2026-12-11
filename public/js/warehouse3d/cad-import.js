/**
 * GW-016 — Import CAD/BIM del almacén real (submódulo del visor). ALCANCE: SOLO glTF (.glb / .gltf).
 *
 * Ingresa un modelo glTF de la nave física para CALZAR el gemelo sobre el edificio real (capa de referencia
 * semitransparente debajo de los bins/racks vivos). IFC y DWG quedan EXPLÍCITAMENTE FUERA DE ALCANCE: no se
 * intentan cargar (requerirían conversión a glTF previa). La clase GLTFLoader (three/addons, SELF-HOST, CERO
 * CDN) la INYECTA la vista (import dinámico del addon por el importmap); este submódulo no importa nada.
 *
 * Tolerante: sin archivo no hace nada; un modelo inválido reporta error y deja la escena intacta. No toca la
 * geometría viva del almacén. Unidades: glTF viene en METROS por convención (si no calza, setScale ajusta).
 * Ciclo de vida: Group propio dentro del mundo del visor; libera geometrías/materiales/texturas en clear()/
 * dispose().
 *
 * API: create(ctx) -> { loadModel(data, path, GLTFLoaderClass, onDone, onError), setOpacity, setVisible,
 *                       setScale, clear, hasModel, dispose }.
 */
(function () {
    'use strict';

    function create(ctx) {
        if (!ctx || !ctx.THREE || !ctx.world) { return null; }
        var THREE = ctx.THREE;

        var group = new THREE.Group();
        ctx.world.add(group);

        var root = null;       // raíz del modelo cargado (gltf.scene)
        var opacity = 0.5;

        // Libera geometrías, materiales y texturas del subárbol dado (liberación estricta, SPA-safe).
        function disposeTree(obj) {
            obj.traverse(function (node) {
                if (node.geometry && typeof node.geometry.dispose === 'function') { node.geometry.dispose(); }
                if (node.material) {
                    var mats = Array.isArray(node.material) ? node.material : [node.material];
                    for (var i = 0; i < mats.length; i++) {
                        var m = mats[i];
                        if (!m) { continue; }
                        for (var k in m) {
                            var v = m[k];
                            if (v && v.isTexture && typeof v.dispose === 'function') { v.dispose(); }
                        }
                        if (typeof m.dispose === 'function') { m.dispose(); }
                    }
                }
            });
        }

        // Quita el modelo actual de la escena y libera sus recursos.
        function clear() {
            if (root) {
                group.remove(root);
                disposeTree(root);
                root = null;
            }
        }

        // Aplica la opacidad de referencia a todos los materiales del modelo (semitransparente para ver los bins).
        function applyOpacity() {
            if (!root) { return; }
            root.traverse(function (node) {
                if (!node.material) { return; }
                var mats = Array.isArray(node.material) ? node.material : [node.material];
                for (var i = 0; i < mats.length; i++) {
                    if (!mats[i]) { continue; }
                    mats[i].transparent = opacity < 1;
                    mats[i].opacity = opacity;
                    mats[i].depthWrite = opacity >= 1;
                    mats[i].needsUpdate = true;
                }
            });
        }

        // Carga un modelo glTF. `data` = ArrayBuffer (.glb) o texto JSON (.gltf); `path` = base para recursos
        // externos (''); `GLTFLoaderClass` = clase inyectada por la vista. Reemplaza el modelo anterior.
        function loadModel(data, path, GLTFLoaderClass, onDone, onError) {
            if (!data || typeof GLTFLoaderClass !== 'function') {
                if (typeof onError === 'function') { onError(new Error('No data or loader')); }
                return;
            }
            var loader = new GLTFLoaderClass();
            try {
                loader.parse(data, path || '', function (gltf) {
                    clear();
                    root = gltf.scene || gltf.scenes && gltf.scenes[0];
                    if (!root) { if (typeof onError === 'function') { onError(new Error('Empty glTF')); } return; }
                    group.add(root);
                    applyOpacity();
                    if (typeof onDone === 'function') { onDone({ objects: countMeshes(root) }); }
                }, function (err) {
                    if (typeof onError === 'function') { onError(err); }
                });
            } catch (e) {
                if (typeof onError === 'function') { onError(e); }
            }
        }

        function countMeshes(obj) {
            var n = 0;
            obj.traverse(function (node) { if (node.isMesh) { n++; } });
            return n;
        }

        function setOpacity(o) {
            opacity = Math.max(0, Math.min(1, typeof o === 'number' ? o : 0.5));
            applyOpacity();
        }

        function setVisible(v) { group.visible = !!v; }

        function setScale(s) {
            if (root && typeof s === 'number' && s > 0) { root.scale.set(s, s, s); }
        }

        function hasModel() { return !!root; }

        function dispose() {
            clear();
            ctx.world.remove(group);
        }

        return {
            loadModel: loadModel,
            setOpacity: setOpacity,
            setVisible: setVisible,
            setScale: setScale,
            clear: clear,
            hasModel: hasModel,
            dispose: dispose,
        };
    }

    if (typeof window !== 'undefined') { window.DismacWarehouse3DCadImport = { create: create }; }
    if (typeof module !== 'undefined' && module.exports) { module.exports = { create: create }; }
})();
