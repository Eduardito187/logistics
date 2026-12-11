/**
 * streaming.js — E3D-011: carga progresiva / streaming de la escena del almacén por chunks.
 *
 * Consume el endpoint YA EXISTENTE `GET /app/warehouse/scene?node_id&chunk_col&chunk_row` (formato `packed`,
 * columnar y typed-array friendly) y monta la escena INCREMENTALMENTE: un InstancedMesh por chunk, agregado al
 * visor a medida que llega, en vez de cargar cientos de miles de ubicaciones de una. Para almacenes grandes
 * esto da primer-pintado temprano y memoria acotada (los chunks lejanos pueden liberarse).
 *
 * Flujo:
 *   1) `bootstrap()` pide UN chunk sembrador (por defecto 0,0) SOLO para leer el manifiesto `chunks` (lista de
 *      chunks no vacíos con su conteo), el `tiling` y el `envelope`, que vienen en CUALQUIER respuesta. Es
 *      barato (un chunk, no la escena completa). Si ese chunk trae bins, se montan igual (no se desperdicia).
 *   2) `streamAll()` recorre los chunks del manifiesto (ordenables por cercanía a la cámara) y pide cada uno,
 *      montándolo apenas llega, con una cola de concurrencia acotada que cede al rAF entre tandas.
 *
 * Integra con memory.js: si el visor tiene `viewer.resources` (installMemoryBudget), cada InstancedBoxes se
 * rastrea ahí; `dispose()` del streamer libera cada chunk montado.
 *
 * CERO CDN: importa `three` y el núcleo self-host; usa `fetch` same-origin (rutas relativas). Sin estado
 * global mutable.
 */

import { InstancedBoxes } from './dismac-three-core.js';

/**
 * @param {Object} viewer  visor de createViewer (debe ser `.supported`)
 * @param {Object} opts
 *   - baseUrl    string   endpoint (por defecto '/app/warehouse/scene')
 *   - nodeId     string   UUID del nodo (obligatorio)
 *   - mode       string   modo de color (occupancy | rotation | aging); opcional
 *   - cell       number   lado de celda del teselado en metros; opcional
 *   - seedCol/seedRow  int  chunk sembrador para el bootstrap (por defecto 0,0)
 *   - maxConcurrent  int  descargas en vuelo a la vez (por defecto 3)
 *   - sortByCamera   boolean  pedir primero los chunks más cercanos a la cámara (por defecto true)
 *   - material   THREE.Material  material compartido para todas las cajas (opcional; p. ej. mats.cardboard)
 *   - headers    object   cabeceras extra para fetch (p. ej. Authorization); opcional
 *   - fetchImpl  function fetch a usar (por defecto window.fetch); inyectable para test
 *   - onChunk(info)    hook tras montar un chunk: { col, row, count, loaded, total }
 *   - onProgress(p)    hook con el avance 0..1
 *   - onComplete(summary)  hook al terminar: { chunks, bins }
 *   - onError(err, chunk)  hook ante un fallo de chunk (no aborta el resto)
 * @returns {{bootstrap: function(): Promise<object>, streamAll: function(): Promise<object>, loadChunk: function(number, number): Promise<object|null>, mounted: function(): object[], dispose: function(): void, meta: function(): object|null}}
 */
export function createSceneStreamer(viewer, opts) {
    opts = opts || {};
    const baseUrl = opts.baseUrl || '/app/warehouse/scene';
    const nodeId = opts.nodeId;
    const mode = opts.mode || null;
    const cell = typeof opts.cell === 'number' ? opts.cell : null;
    const maxConcurrent = Math.max(1, opts.maxConcurrent | 0 || 3);
    const sortByCamera = opts.sortByCamera !== false;
    const sharedMaterial = opts.material || null;
    const headers = Object.assign({ Accept: 'application/json' }, opts.headers || {});
    const doFetch = opts.fetchImpl || (typeof window !== 'undefined' ? window.fetch.bind(window) : null);

    let meta = null;              // tiling + envelope + chunks del manifiesto
    let mountedChunks = [];       // [{ col, row, boxes }]
    let binsLoaded = 0;
    let disposed = false;

    // Construye la URL del endpoint para un chunk (o la escena si col/row son null).
    function buildUrl(col, row) {
        const params = new URLSearchParams();
        params.set('node_id', String(nodeId));
        params.set('format', 'packed');
        if (mode) { params.set('mode', mode); }
        if (cell !== null) { params.set('cell', String(cell)); }
        if (col !== null && row !== null) {
            params.set('chunk_col', String(col));
            params.set('chunk_row', String(row));
        }
        return baseUrl + '?' + params.toString();
    }

    // Descarga y desenvuelve el payload (`{ data: ... }`).
    async function fetchScene(col, row) {
        if (!doFetch) { throw new Error('No fetch implementation available'); }
        const response = await doFetch(buildUrl(col, row), { headers: headers, credentials: 'same-origin' });
        if (!response.ok) { throw new Error('Scene request failed: ' + response.status); }
        const json = await response.json();
        return json && json.data ? json.data : json;
    }

    // Monta un payload columnar (packed) como un InstancedBoxes y lo agrega al visor. Devuelve el handle o null.
    function mountPacked(payload, col, row) {
        if (disposed || !payload) { return null; }
        const count = payload.count | 0;
        if (count <= 0) { return null; }
        const pos = payload.pos || [];
        const dim = payload.dim || [];
        const colors = payload.colors || [];

        const boxes = new InstancedBoxes({
            count: count,
            material: sharedMaterial || undefined,
        });
        for (let i = 0; i < count; i++) {
            const base = i * 3;
            boxes.set(i, {
                position: [pos[base] || 0, pos[base + 1] || 0, pos[base + 2] || 0],
                size: [dim[base] || 1, dim[base + 1] || 1, dim[base + 2] || 1],
                color: colors[i] !== undefined ? colors[i] : 0xffffff,
            });
        }
        boxes.commit();
        viewer.add(boxes.object3d);
        // Rastrear para liberar (memory.js) si el visor lo soporta.
        if (viewer.resources && typeof viewer.resources.track === 'function') {
            viewer.resources.track(boxes.object3d);
        }
        const entry = { col: col, row: row, boxes: boxes, count: count };
        mountedChunks.push(entry);
        binsLoaded += count;
        return entry;
    }

    // Ordena la lista de chunks del manifiesto por cercanía (plano del piso) a la cámara.
    function orderChunks(chunks) {
        if (!sortByCamera || !meta || !meta.tiling) { return chunks.slice(); }
        const tiling = meta.tiling;
        const cam = viewer.camera ? viewer.camera.position : { x: 0, z: 0 };
        const side = tiling.cell || 1;
        return chunks.slice().sort(function (a, b) {
            const ax = tiling.origin_x + (a.col + 0.5) * side;
            const az = tiling.origin_y + (a.row + 0.5) * side;
            const bx = tiling.origin_x + (b.col + 0.5) * side;
            const bz = tiling.origin_y + (b.row + 0.5) * side;
            const da = (ax - cam.x) * (ax - cam.x) + (az - cam.z) * (az - cam.z);
            const db = (bx - cam.x) * (bx - cam.x) + (bz - cam.z) * (bz - cam.z);
            return da - db;
        });
    }

    /**
     * Pide y monta un chunk puntual.
     *
     * @param {number} col  columna del chunk
     * @param {number} row  fila del chunk
     * @returns {Promise<object|null>}  handle del chunk montado o null si vacío
     */
    async function loadChunk(col, row) {
        const payload = await fetchScene(col, row);
        return mountPacked(payload, col, row);
    }

    /**
     * Bootstrap: lee el manifiesto (chunks/tiling/envelope) con un chunk sembrador barato y monta ese chunk si
     * trae bins.
     *
     * @returns {Promise<object>}  el meta del manifiesto
     */
    async function bootstrap() {
        const seedCol = typeof opts.seedCol === 'number' ? opts.seedCol : 0;
        const seedRow = typeof opts.seedRow === 'number' ? opts.seedRow : 0;
        const payload = await fetchScene(seedCol, seedRow);
        meta = {
            node_id: payload.node_id,
            color_mode: payload.color_mode,
            unit: payload.unit,
            envelope: payload.envelope || null,
            tiling: payload.tiling || null,
            chunks: Array.isArray(payload.chunks) ? payload.chunks : [],
            total: payload.total | 0,
        };
        // Si el chunk sembrador coincide con uno no vacío, montarlo ya (no desperdiciar la descarga).
        if ((payload.count | 0) > 0) { mountPacked(payload, seedCol, seedRow); }
        return meta;
    }

    /**
     * Recorre el manifiesto y monta cada chunk no vacío, con concurrencia acotada y cediendo al rAF entre
     * tandas para no congelar el hilo. Hace bootstrap si no se hizo. El chunk sembrador ya montado se saltea.
     *
     * @returns {Promise<object>}  resumen { chunks, bins }
     */
    async function streamAll() {
        if (!meta) { await bootstrap(); }
        if (disposed) { return { chunks: mountedChunks.length, bins: binsLoaded }; }

        const alreadyMounted = new Set(mountedChunks.map(function (c) { return c.col + ':' + c.row; }));
        const pending = orderChunks(meta.chunks).filter(function (c) {
            return !alreadyMounted.has(c.col + ':' + c.row);
        });
        const total = pending.length + mountedChunks.length;

        let index = 0;
        while (index < pending.length) {
            // Corte temprano si se liberó el streamer mientras corría (la condición del while avanza por
            // `index`, que siempre crece: así el loop termina sí o sí y no es infinito).
            if (disposed) { break; }
            const batch = pending.slice(index, index + maxConcurrent);
            index += maxConcurrent;
            await Promise.all(batch.map(async function (chunk) {
                try {
                    await loadChunk(chunk.col, chunk.row);
                    if (typeof opts.onChunk === 'function') {
                        opts.onChunk({ col: chunk.col, row: chunk.row, count: chunk.count, loaded: mountedChunks.length, total: total });
                    }
                } catch (error) {
                    if (typeof opts.onError === 'function') { opts.onError(error, chunk); }
                }
            }));
            if (typeof opts.onProgress === 'function') {
                opts.onProgress(total > 0 ? Math.min(1, mountedChunks.length / total) : 1);
            }
            // Ceder un frame para que el pintado incremental sea visible y la UI respire.
            await nextFrame();
        }

        const summary = { chunks: mountedChunks.length, bins: binsLoaded };
        if (typeof opts.onComplete === 'function') { opts.onComplete(summary); }
        return summary;
    }

    // Promesa que resuelve en el próximo frame (o un tick si no hay rAF).
    function nextFrame() {
        return new Promise(function (resolve) {
            if (typeof requestAnimationFrame === 'function') { requestAnimationFrame(function () { resolve(); }); }
            else { setTimeout(resolve, 0); }
        });
    }

    // Libera cada chunk montado y lo quita del visor.
    function dispose() {
        disposed = true;
        for (let i = 0; i < mountedChunks.length; i++) {
            const entry = mountedChunks[i];
            viewer.remove(entry.boxes.object3d);
            if (viewer.resources && typeof viewer.resources.untrack === 'function') {
                viewer.resources.untrack(entry.boxes.object3d);
            }
            entry.boxes.dispose();
        }
        mountedChunks = [];
        binsLoaded = 0;
    }

    return {
        bootstrap: bootstrap,
        streamAll: streamAll,
        loadChunk: loadChunk,
        mounted: function () { return mountedChunks.slice(); },
        meta: function () { return meta; },
        dispose: dispose,
    };
}

export default { createSceneStreamer };
