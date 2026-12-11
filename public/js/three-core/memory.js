/**
 * memory.js — E3D-007: presupuesto de memoria + liberación ESTRICTA de recursos GPU.
 *
 * Problema que resuelve: cuando el visor cambia de nodo/escena SIN destruirse (p. ej. el gemelo del almacén
 * pasa de un CD a otro), las geometrías, materiales, texturas y render-targets del nodo anterior quedan vivos
 * en la GPU si no se liberan a mano — Three.js no los recolecta solo. Este submódulo da:
 *
 *   1) `disposeObject3D(root)`  — recorre un subárbol y libera sus geometrías, materiales y las texturas de
 *                                 esos materiales. Sirve para vaciar el grupo de mundo entre nodos.
 *   2) `ResourceTracker`        — registro de disposables vivos (geometrías/materiales/texturas/targets y
 *                                 objetos 3D). `dispose()` los libera; `stats()` da el contador de recursos
 *                                 vivos (detector de fugas en dev, E3D-007).
 *   3) `MemoryBudget`           — lee `renderer.info.memory` (geometrías + texturas que la propia Three.js
 *                                 contabiliza) y los programas, y compara contra un presupuesto; `check()`
 *                                 dice si se excede para que el consumidor degrade (menos bins, LOD, etc.).
 *   4) `installMemoryBudget(viewer, opts)` — compone sobre el núcleo: agrega `viewer.resources` (un
 *                                 ResourceTracker), `viewer.track()`, `viewer.disposeScene()` (vacía el grupo
 *                                 de mundo entre nodos) y `viewer.memoryStats()`, y ENVUELVE `viewer.dispose`
 *                                 para que la liberación del núcleo también libere lo rastreado. No edita el
 *                                 núcleo: lo extiende (octane-safe, sin estado global).
 *
 * CERO CDN: no importa nada (opera sobre objetos three que le pasa el consumidor); apto para cualquier
 * importmap self-host. Las referencias a tipos THREE.* en los docblocks son solo documentación.
 */

/**
 * Libera las texturas referenciadas por un material (cada propiedad que sea THREE.Texture).
 *
 * @param {THREE.Material} material  material a inspeccionar
 * @returns {number}                 cantidad de texturas liberadas
 */
export function disposeMaterialTextures(material) {
    if (!material) { return 0; }
    let freed = 0;
    for (const key in material) {
        const value = material[key];
        if (value && value.isTexture && typeof value.dispose === 'function') {
            value.dispose();
            freed++;
        }
    }
    return freed;
}

/**
 * Libera un material y sus texturas.
 *
 * @param {THREE.Material} material  material a liberar
 * @returns {void}
 */
export function disposeMaterial(material) {
    if (!material) { return; }
    disposeMaterialTextures(material);
    if (typeof material.dispose === 'function') { material.dispose(); }
}

/**
 * Recorre un subárbol y libera geometrías, materiales y texturas. NO quita el subárbol de su padre (eso lo
 * hace el consumidor con `parent.remove(root)`); solo libera recursos GPU. Devuelve un contador de lo liberado
 * para el detector de fugas.
 *
 * @param {THREE.Object3D} root  raíz del subárbol
 * @returns {{geometries: number, materials: number, textures: number}}
 */
export function disposeObject3D(root) {
    const freed = { geometries: 0, materials: 0, textures: 0 };
    if (!root || typeof root.traverse !== 'function') { return freed; }
    root.traverse(function (object) {
        if (object.geometry && typeof object.geometry.dispose === 'function') {
            object.geometry.dispose();
            freed.geometries++;
        }
        if (object.material) {
            const materials = Array.isArray(object.material) ? object.material : [object.material];
            for (let i = 0; i < materials.length; i++) {
                const material = materials[i];
                if (!material) { continue; }
                freed.textures += disposeMaterialTextures(material);
                if (typeof material.dispose === 'function') { material.dispose(); }
                freed.materials++;
            }
        }
        // InstancedMesh tiene su propio dispose (libera instanceMatrix/instanceColor).
        if (object.isInstancedMesh && typeof object.dispose === 'function') { object.dispose(); }
    });
    return freed;
}

/**
 * Vacía un THREE.Group/Object3D: libera cada hijo y lo quita del grupo. Deja el grupo vivo y vacío, listo para
 * montar el nodo siguiente. Pensado para el grupo de mundo del visor al cambiar de escena (E3D-007).
 *
 * @param {THREE.Object3D} group  grupo a vaciar
 * @returns {{geometries: number, materials: number, textures: number, objects: number}}
 */
export function clearGroup(group) {
    const freed = { geometries: 0, materials: 0, textures: 0, objects: 0 };
    if (!group || !Array.isArray(group.children)) { return freed; }
    // Copiar porque `remove` muta `children` mientras iteramos.
    const children = group.children.slice();
    for (let i = 0; i < children.length; i++) {
        const child = children[i];
        const sub = disposeObject3D(child);
        freed.geometries += sub.geometries;
        freed.materials += sub.materials;
        freed.textures += sub.textures;
        freed.objects++;
        group.remove(child);
    }
    return freed;
}

/**
 * ResourceTracker — registro de recursos vivos para liberarlos en bloque y contarlos (E3D-007).
 * Rastrea cualquier cosa con `.dispose()` (geometría, material, textura, render-target) y objetos 3D (cuyos
 * subárboles se liberan con `disposeObject3D`). No usa estado global: una instancia por visor/escena.
 */
export class ResourceTracker {
    constructor() {
        /** @type {Set<object>} recursos con dispose() directo (geometry/material/texture/target) */
        this._resources = new Set();
        /** @type {Set<THREE.Object3D>} objetos 3D cuyos subárboles se liberan al disponer */
        this._objects = new Set();
    }

    /**
     * Rastrea un recurso o un objeto 3D. Acepta uno o varios. Devuelve el primero para encadenar.
     *
     * @param {object} resource  recurso con dispose(), o THREE.Object3D
     * @returns {object}         el mismo recurso
     */
    track(resource) {
        if (!resource) { return resource; }
        if (resource.isObject3D) {
            this._objects.add(resource);
        } else if (typeof resource.dispose === 'function') {
            this._resources.add(resource);
        }
        return resource;
    }

    /**
     * Deja de rastrear un recurso (sin liberarlo).
     *
     * @param {object} resource  recurso a soltar
     * @returns {void}
     */
    untrack(resource) {
        if (!resource) { return; }
        this._resources.delete(resource);
        this._objects.delete(resource);
    }

    /**
     * Libera cada recurso y objeto rastreado y vacía el registro.
     *
     * @returns {void}
     */
    dispose() {
        this._objects.forEach(function (object) { disposeObject3D(object); });
        this._objects.clear();
        this._resources.forEach(function (resource) {
            if (typeof resource.dispose === 'function') { resource.dispose(); }
        });
        this._resources.clear();
    }

    /**
     * Contador de recursos vivos rastreados (detector de fugas en dev).
     *
     * @returns {{resources: number, objects: number}}
     */
    stats() {
        return { resources: this._resources.size, objects: this._objects.size };
    }
}

/**
 * MemoryBudget — presupuesto de memoria GPU basado en `renderer.info` (E3D-007). Three.js contabiliza
 * geometrías y texturas vivas; este objeto compara esos conteos (y los programas) contra topes y dice si se
 * excede, para que el consumidor degrade (menos bins, bajar LOD) antes de saturar la GPU.
 */
export class MemoryBudget {
    /**
     * @param {THREE.WebGLRenderer} renderer  renderer cuyo `info` se lee
     * @param {Object}              opts
     *   - maxGeometries  tope de geometrías vivas (por defecto 20000)
     *   - maxTextures    tope de texturas vivas (por defecto 512)
     *   - maxPrograms    tope de programas compilados (por defecto 128)
     */
    constructor(renderer, opts) {
        opts = opts || {};
        this.renderer = renderer;
        this.maxGeometries = opts.maxGeometries || 20000;
        this.maxTextures = opts.maxTextures || 512;
        this.maxPrograms = opts.maxPrograms || 128;
    }

    /**
     * Lee el estado actual de memoria del renderer.
     *
     * @returns {{geometries: number, textures: number, programs: number}}
     */
    usage() {
        const info = this.renderer && this.renderer.info ? this.renderer.info : null;
        const memory = info && info.memory ? info.memory : { geometries: 0, textures: 0 };
        const programs = info && Array.isArray(info.programs) ? info.programs.length : 0;
        return { geometries: memory.geometries || 0, textures: memory.textures || 0, programs: programs };
    }

    /**
     * Comprueba el presupuesto. `within` es false si algún recurso supera su tope.
     *
     * @returns {{within: boolean, over: string[], usage: {geometries: number, textures: number, programs: number}}}
     */
    check() {
        const usage = this.usage();
        const over = [];
        if (usage.geometries > this.maxGeometries) { over.push('geometries'); }
        if (usage.textures > this.maxTextures) { over.push('textures'); }
        if (usage.programs > this.maxPrograms) { over.push('programs'); }
        return { within: over.length === 0, over: over, usage: usage };
    }
}

/**
 * installMemoryBudget — compone el presupuesto de memoria SOBRE un visor del núcleo sin editarlo (E3D-007).
 * Agrega al visor:
 *   - `viewer.resources`     : un ResourceTracker (rastreá acá lo que montes por nodo).
 *   - `viewer.track(res)`    : atajo a `viewer.resources.track`.
 *   - `viewer.budget`        : un MemoryBudget sobre el renderer.
 *   - `viewer.disposeScene()`: vacía el grupo de mundo (libera el nodo actual) y lo rastreado, SIN destruir el
 *                              visor; devuelve el contador de lo liberado (cambio de nodo, E3D-007).
 *   - `viewer.memoryStats()` : { tracker, usage } para el HUD de dev.
 * Además ENVUELVE `viewer.dispose` para que la liberación del núcleo libere también lo rastreado.
 *
 * @param {Object} viewer  visor de createViewer (debe ser `.supported`)
 * @param {Object} opts    opciones de MemoryBudget
 * @returns {Object}       el mismo visor, extendido
 */
export function installMemoryBudget(viewer, opts) {
    if (!viewer || !viewer.supported) { return viewer; }
    const tracker = new ResourceTracker();
    const budget = new MemoryBudget(viewer.renderer, opts);

    viewer.resources = tracker;
    viewer.budget = budget;
    viewer.track = function (resource) { return tracker.track(resource); };

    viewer.disposeScene = function () {
        const freed = clearGroup(viewer.world);
        tracker.dispose();
        return freed;
    };

    viewer.memoryStats = function () {
        return { tracker: tracker.stats(), usage: budget.usage() };
    };

    // Encadenar el dispose del núcleo: primero lo rastreado, luego la liberación original.
    const coreDispose = viewer.dispose;
    viewer.dispose = function () {
        tracker.dispose();
        if (typeof coreDispose === 'function') { coreDispose(); }
    };

    return viewer;
}

export default { disposeObject3D, clearGroup, ResourceTracker, MemoryBudget, installMemoryBudget };
