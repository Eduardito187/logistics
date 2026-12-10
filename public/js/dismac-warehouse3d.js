/**
 * Motor del gemelo 3D del almacén (OLA VI, F11.4) para el admin Filament. Script CLÁSICO global (no ESM):
 * el bloque @script de la página carga Three.js SELF-HOST como módulo ESM (importmap self-host, CERO CDN) y
 * le PASA `THREE` y `OrbitControls` a `window.DismacWarehouse3D.mount(...)`. Así toda la lógica pesada de la
 * escena vive aquí (como dismac-live.js / dismac-maps.js) y la vista queda delgada.
 *
 * Dibuja: la ENVOLVENTE del nodo (caja wireframe width×depth×height) con piso y el punto de SALIDA si existe;
 * y cada bin CON coordenadas como un ESTANTE real: una carcasa translúcida coloreada por OCUPACIÓN (vacío =
 * verde, parcial = ámbar, lleno = rojo), su ESTRUCTURA de rack (parantes + vigas en gris acero) y, dentro, las
 * CAJAS de producto apiladas, dimensionadas por las medidas físicas reales del producto (cm→m). Para que sea
 * liviano con miles de ubicaciones se usan InstancedMesh con UNA sola geometría unitaria compartida: uno para
 * las carcasas, uno para TODA la estructura de rack y uno para TODAS las cajas de producto de la escena (tres
 * draw calls). Clic en un bin → callback con su detalle. `highlight(locationIds)` resalta (pulso) los bins de
 * un SKU buscado. Los bins SIN coordenadas no se dibujan (la página los lista aparte); las SKUs sin dimensiones
 * no dibujan cajas (el bin se lee por su carcasa). `dispose()` libera todo al salir (SPA-safe).
 *
 * Mapeo de ejes: el almacén es X = ancho (pos_x), Z = profundidad (pos_y), Y = alto (pos_z, vertical en
 * Three.js). Las coordenadas de un bin se toman como su esquina mínima; la caja se centra sobre ella.
 */
(function () {
    'use strict';

    // Paleta de ocupación (coherente con la leyenda de la vista).
    var COLOR = {
        empty: 0x16a34a, // verde: disponible
        partial: 0xf59e0b, // ámbar: parcialmente ocupado
        full: 0xe2231a, // rojo (marca Dismac): lleno
        highlight: 0x38bdf8, // celeste: bin resaltado por búsqueda de SKU
        envelope: 0x94a3b8, // gris azulado: líneas de la envolvente
        exit: 0x2563eb, // azul: punto de salida
        rack: 0x5b6472, // gris acero: estructura del rack (parantes + vigas)
        floor: 0x0f172a, // slate oscuro: piso OPACO (tapa la vista por debajo, como la base de una casa)
    };

    // Tonos "cartón" para las cajas de producto: se elige uno por SKU (hash) para que distintos productos
    // dentro de un bin se distingan sin inventar datos. Material compartido; el color va por instancia.
    var PRODUCT_PALETTE = [0xd4a373, 0xcd9777, 0xb5835a, 0xdbc1a4, 0xc08552, 0xe0b088, 0xbe8a5f, 0xd8b58c];

    // Topes para acotar la cantidad de cajas dibujadas (rendimiento con miles de bins).
    var PER_SKU_CAP = 24; // cajas por SKU dentro de un bin
    var BIN_INSET = 0.04; // margen interno del bin (metros) para no pegar las cajas a la estructura

    // Hash simple y estable de un string (para elegir color de producto por SKU).
    function hashStr(s) {
        var h = 0;
        s = String(s || '');
        for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) | 0; }
        return Math.abs(h);
    }

    function productColorHex(sku) {
        return PRODUCT_PALETTE[hashStr(sku) % PRODUCT_PALETTE.length];
    }

    function isPosNum(v) {
        return typeof v === 'number' && isFinite(v) && v > 0;
    }

    // Fracción de ocupación de un bin (0..1). Usa volumen si se conoce; si no, cae a una señal binaria por
    // unidades (ocupado = parcial). Devuelve -1 si no hay ni volumen ni unidades (se pinta como vacío).
    function occupancyRatio(bin) {
        var used = bin.used_volume_m3;
        var max = bin.max_volume_m3;
        if (typeof used === 'number' && typeof max === 'number' && max > 0) {
            return Math.max(0, Math.min(1, used / max));
        }
        if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) {
            return 0.5; // ocupado pero sin volumen conocido: "parcial".
        }
        return 0;
    }

    function colorForRatio(ratio) {
        if (ratio <= 0) { return COLOR.empty; }
        if (ratio >= 0.85) { return COLOR.full; }
        return COLOR.partial;
    }

    // ¿El bin tiene coordenadas completas para dibujarse en 3D?
    function isPlaced(bin) {
        return typeof bin.pos_x === 'number' && typeof bin.pos_y === 'number' && typeof bin.pos_z === 'number';
    }

    function mount(opts) {
        opts = opts || {};
        var THREE = opts.THREE;
        var OrbitControls = opts.OrbitControls;
        var container = opts.container;
        if (!THREE || !OrbitControls || !container) {
            return null;
        }
        var onBinClick = typeof opts.onBinClick === 'function' ? opts.onBinClick : function () {};

        var scene = new THREE.Scene();
        scene.background = new THREE.Color(0x0b1220); // fondo "noche" para contraste de las cajas.

        var camera = new THREE.PerspectiveCamera(55, 1, 0.1, 5000);

        var renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        container.appendChild(renderer.domElement);
        renderer.domElement.style.display = 'block';
        renderer.domElement.style.width = '100%';
        renderer.domElement.style.height = '100%';

        var controls = new OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        // Límites de cámara: como la base de una casa, NO se puede mirar por debajo del piso (solo de frente
        // y desde arriba). El ángulo polar se topa justo antes de la horizontal (0.495π) y nunca llega al
        // cenital exacto; el giro horizontal (azimut) queda libre para rodear el almacén. minDistance/
        // maxDistance se fijan al encuadrar según el tamaño del nodo.
        controls.maxPolarAngle = Math.PI * 0.495;
        controls.minPolarAngle = 0.08;
        controls.screenSpacePanning = false; // el paneo sigue el plano del piso, no la vertical.

        // Luces: ambiente suave + direccional para dar volumen a las cajas.
        scene.add(new THREE.AmbientLight(0xffffff, 0.75));
        var dir = new THREE.DirectionalLight(0xffffff, 0.9);
        dir.position.set(1, 2, 1.5);
        scene.add(dir);

        // Geometría unitaria compartida por TODAS las instancias (bins, estructura del rack y cajas de
        // producto son cajas escaladas): una sola geometría mantiene el render liviano con miles de bins.
        var unitBox = new THREE.BoxGeometry(1, 1, 1);
        // El bin ahora es una CARCASA translúcida (deja ver el rack y las cajas de adentro); su color sigue
        // marcando la ocupación, así los bins vacíos se leen verdes.
        var binMaterial = new THREE.MeshStandardMaterial({
            roughness: 0.7,
            metalness: 0.0,
            transparent: true,
            opacity: 0.2,
            depthWrite: false,
        });
        // Estructura del rack: metal gris, compartido por todos los parantes y vigas (un InstancedMesh).
        var rackMaterial = new THREE.MeshStandardMaterial({ color: COLOR.rack, roughness: 0.5, metalness: 0.6 });
        // Cajas de producto: material compartido; el tono (cartón) va por instancia (instanceColor).
        var productMaterial = new THREE.MeshStandardMaterial({ roughness: 0.85, metalness: 0.0 });
        // Armarios (kind=cabinet): caja OPACA cerrada (no se ve el contenido). Color de ocupación por instancia.
        var cabinetMaterial = new THREE.MeshStandardMaterial({ roughness: 0.6, metalness: 0.1 });

        // Grupos que se reemplazan al recargar layout (para liberar sin tocar luces/cámara).
        var worldGroup = new THREE.Group();
        scene.add(worldGroup);

        var instanced = null; // InstancedMesh de las carcasas de los bins colocados.
        var rackMesh = null; // InstancedMesh de la estructura del rack (parantes + vigas).
        var productMesh = null; // InstancedMesh ÚNICO de todas las cajas de producto de todos los bins.
        var cabinetMesh = null; // InstancedMesh ÚNICO de los armarios (cajas opacas cerradas).
        var placedBins = []; // lista de bins dibujados, en el MISMO orden que las instancias.
        var indexByLocation = {}; // location_id -> índice de instancia.
        var highlightGroup = new THREE.Group(); // wireframes de pulso sobre los bins resaltados.
        worldGroup.add(highlightGroup);
        var highlightEdges = null; // EdgesGeometry reutilizada por los wireframes de resaltado.

        var raycaster = new THREE.Raycaster();
        var pointer = new THREE.Vector2();
        var tmpMatrix = new THREE.Matrix4();
        var tmpColor = new THREE.Color();

        // Libera el contenido del mundo (envolvente, bins, resaltados) para recargar un layout nuevo.
        // Libera un InstancedMesh sin tocar su geometría/material compartidos (la geometría unitaria y los
        // materiales se liberan una sola vez en dispose()).
        function disposeInstanced(mesh) {
            if (!mesh) { return; }
            worldGroup.remove(mesh);
            mesh.dispose(); // libera solo los buffers de instancia (matriz/color); la geometría es compartida.
        }

        function clearWorld() {
            disposeInstanced(instanced);
            instanced = null;
            disposeInstanced(rackMesh);
            rackMesh = null;
            disposeInstanced(productMesh);
            productMesh = null;
            disposeInstanced(cabinetMesh);
            cabinetMesh = null;
            clearHighlight();
            // Quita y libera todo salvo el grupo de resaltado (que se reusa vacío).
            for (var i = worldGroup.children.length - 1; i >= 0; i--) {
                var child = worldGroup.children[i];
                if (child === highlightGroup) { continue; }
                worldGroup.remove(child);
                disposeObject(child);
            }
            placedBins = [];
            indexByLocation = {};
        }

        function disposeObject(obj) {
            obj.traverse(function (node) {
                if (node.geometry && node.geometry !== unitBox) {
                    node.geometry.dispose();
                }
                if (node.material && node.material !== binMaterial) {
                    var mats = Array.isArray(node.material) ? node.material : [node.material];
                    mats.forEach(function (m) { if (m && typeof m.dispose === 'function') { m.dispose(); } });
                }
            });
        }

        // Agrega los 8 miembros de la estructura del rack de un bin (4 parantes verticales + 4 vigas
        // horizontales arriba y abajo) como tuplas [sx, sy, sz, px, py, pz]. (x0, y0, z0) = esquina mínima en
        // ejes de mundo (X=pos_x, Y=pos_z, Z=pos_y); (w, h, d) = ancho/alto/fondo del bin en metros.
        function pushRackParts(out, x0, y0, z0, w, h, d) {
            var t = Math.max(0.03, Math.min(0.08, w * 0.1, d * 0.1)); // grosor del perfil
            // 4 parantes en las esquinas (altura completa del bin).
            var xs = [x0 + t / 2, x0 + w - t / 2];
            var zs = [z0 + t / 2, z0 + d - t / 2];
            for (var a = 0; a < 2; a++) {
                for (var c = 0; c < 2; c++) {
                    out.push([t, h, t, xs[a], y0 + h / 2, zs[c]]);
                }
            }
            // 4 vigas a lo ancho (X): frente/fondo, a ras del piso del bin y bajo el techo del bin.
            var yb = y0 + t / 2;
            var yt = y0 + h - t / 2;
            var zf = z0 + t / 2;
            var zk = z0 + d - t / 2;
            out.push([w, t, t, x0 + w / 2, yb, zf]);
            out.push([w, t, t, x0 + w / 2, yb, zk]);
            out.push([w, t, t, x0 + w / 2, yt, zf]);
            out.push([w, t, t, x0 + w / 2, yt, zk]);
            // Baldas intermedias: una repisa fina (todo el ancho × fondo) cada ~0,45 m de alto, para que el
            // rack se lea como una ESTANTERÍA real (niveles donde apoyar producto) y no una jaula vacía. Se
            // topa a 5 niveles por rendimiento.
            var levels = Math.max(0, Math.min(5, Math.round(h / 0.45) - 1));
            for (var lv = 1; lv <= levels; lv++) {
                var ly = y0 + (h * lv) / (levels + 1);
                out.push([Math.max(t, w - t), t, Math.max(t, d - t), x0 + w / 2, ly, z0 + d / 2]);
            }
        }

        // Empaqueta las cajas de producto de un bin a partir de su `contents` (cada item: {sku, name, qty,
        // l_cm, w_cm, h_cm}). Convierte cm→m (/100). Reparte el ancho interior del bin en una "franja" por
        // SKU y, dentro de cada franja, apila las cajas izquierda→derecha, frente→fondo y hacia arriba, hasta
        // lo que entra o el tope PER_SKU_CAP. Las SKUs sin dimensiones no dibujan cajas (el bin se lee por su
        // carcasa). Agrega tuplas [sx, sy, sz, px, py, pz] a `outParts` y el color hex a `outColors`.
        function packContents(outParts, outColors, contents, x0, y0, z0, w, h, d) {
            var ix0 = x0 + BIN_INSET;
            var iy0 = y0 + BIN_INSET;
            var iz0 = z0 + BIN_INSET;
            var iw = Math.max(0.02, w - 2 * BIN_INSET);
            var ih = Math.max(0.02, h - 2 * BIN_INSET);
            var id = Math.max(0.02, d - 2 * BIN_INSET);

            // Solo SKUs con las tres dimensiones reales (> 0); si ninguna, no se dibuja nada.
            var items = [];
            for (var k = 0; k < contents.length; k++) {
                var c = contents[k];
                if (c && isPosNum(c.l_cm) && isPosNum(c.w_cm) && isPosNum(c.h_cm)) { items.push(c); }
            }
            if (items.length === 0) { return; }

            var sliceW = iw / items.length;
            for (var s = 0; s < items.length; s++) {
                var it = items[s];
                // Mapeo: ancho de caja = w_cm (X), fondo = l_cm (Z), alto = h_cm (Y). Se recorta a la franja.
                var bw = Math.min(it.w_cm / 100, sliceW);
                var bd = Math.min(it.l_cm / 100, id);
                var bh = Math.min(it.h_cm / 100, ih);
                if (bw <= 0 || bd <= 0 || bh <= 0) { continue; }

                var gap = Math.min(0.02, bw * 0.1);
                var cellW = bw + gap;
                var cellD = bd + gap;
                var cellH = bh + gap;
                var nx = Math.max(1, Math.floor(sliceW / cellW));
                var nd = Math.max(1, Math.floor(id / cellD));
                var ny = Math.max(1, Math.floor(ih / cellH));
                var qty = (typeof it.qty === 'number' && it.qty > 0) ? Math.floor(it.qty) : 1;
                var cap = Math.min(qty, nx * nd * ny, PER_SKU_CAP);
                var colorHex = productColorHex(it.sku);
                var sliceX0 = ix0 + s * sliceW;

                var done = 0;
                for (var yy = 0; yy < ny && done < cap; yy++) {
                    for (var zz = 0; zz < nd && done < cap; zz++) {
                        for (var xx = 0; xx < nx && done < cap; xx++) {
                            outParts.push([
                                bw, bh, bd,
                                sliceX0 + xx * cellW + bw / 2,
                                iy0 + yy * cellH + bh / 2,
                                iz0 + zz * cellD + bd / 2,
                            ]);
                            outColors.push(colorHex);
                            done++;
                        }
                    }
                }
            }
        }

        // Construye un InstancedMesh a partir de tuplas [sx, sy, sz, px, py, pz] (geometría unitaria
        // compartida). Si `colors` viene (hex por instancia), setea instanceColor. Null si no hay partes.
        function buildInstancedFromParts(material, parts, colors) {
            if (!parts || parts.length === 0) { return null; }
            var mesh = new THREE.InstancedMesh(unitBox, material, parts.length);
            if (colors) {
                mesh.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(parts.length * 3), 3);
            }
            for (var i = 0; i < parts.length; i++) {
                var p = parts[i];
                tmpMatrix.makeScale(p[0], p[1], p[2]);
                tmpMatrix.setPosition(p[3], p[4], p[5]);
                mesh.setMatrixAt(i, tmpMatrix);
                if (colors) {
                    tmpColor.setHex(colors[i]);
                    mesh.setColorAt(i, tmpColor);
                }
            }
            mesh.instanceMatrix.needsUpdate = true;
            if (mesh.instanceColor) { mesh.instanceColor.needsUpdate = true; }
            return mesh;
        }

        // Piso OPACO (como la base de una casa): tapa la vista por debajo para que no se vea "a través" del
        // suelo. Va un pelín por debajo de la cuadrícula (y=-0.01) para evitar z-fighting. Centrado en el
        // octante positivo (igual que la envolvente). Se libera en clearWorld (geometría/material propios).
        function addFloor(w, d) {
            var floorGeo = new THREE.PlaneGeometry(w, d);
            var floor = new THREE.Mesh(
                floorGeo,
                new THREE.MeshStandardMaterial({ color: COLOR.floor, roughness: 1, metalness: 0 })
            );
            floor.rotation.x = -Math.PI / 2;
            floor.position.set(w / 2, -0.01, d / 2);
            worldGroup.add(floor);
        }

        // Construye la escena a partir de un layout { envelope, bins }.
        function setLayout(layout) {
            clearWorld();
            layout = layout || {};
            var env = layout.envelope || null;
            var bins = Array.isArray(layout.bins) ? layout.bins : [];

            // Envolvente: caja wireframe + piso. Si no hay envolvente, se encuadra por los bins.
            var bounds = { w: 0, d: 0, h: 0 };
            if (env && env.width > 0 && env.depth > 0 && env.height > 0) {
                bounds = { w: env.width, d: env.depth, h: env.height };
                var envBox = new THREE.BoxGeometry(env.width, env.height, env.depth);
                var edges = new THREE.LineSegments(
                    new THREE.EdgesGeometry(envBox),
                    new THREE.LineBasicMaterial({ color: COLOR.envelope })
                );
                edges.position.set(env.width / 2, env.height / 2, env.depth / 2);
                worldGroup.add(edges);
                envBox.dispose();

                // Piso OPACO + cuadrícula encima al nivel Y=0 (el piso tapa la vista por debajo).
                addFloor(env.width, env.depth);
                var grid = new THREE.GridHelper(Math.max(env.width, env.depth), Math.max(2, Math.round(Math.max(env.width, env.depth))), COLOR.envelope, 0x334155);
                grid.position.set(env.width / 2, 0, env.depth / 2);
                worldGroup.add(grid);

                // Punto de salida (si está definido): disco azul sobre el piso.
                if (typeof env.exit_x === 'number' && typeof env.exit_y === 'number') {
                    var exitGeo = new THREE.CircleGeometry(Math.max(0.3, Math.min(env.width, env.depth) * 0.04), 24);
                    var exit = new THREE.Mesh(exitGeo, new THREE.MeshBasicMaterial({ color: COLOR.exit }));
                    exit.rotation.x = -Math.PI / 2;
                    exit.position.set(env.exit_x, 0.02, env.exit_y);
                    worldGroup.add(exit);
                }
            }

            // Bins COLOCADOS (con coordenadas) → carcasa translúcida (InstancedMesh) + estructura de rack +
            // cajas de producto. La estructura y las cajas se juntan cada una en UN InstancedMesh para toda la
            // escena (un draw call cada uno), clave para el rendimiento con miles de bins.
            var placed = bins.filter(isPlaced);
            placedBins = placed;
            if (placed.length > 0) {
                instanced = new THREE.InstancedMesh(unitBox, binMaterial, placed.length);
                instanced.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(placed.length * 3), 3);

                // Tuplas [sx, sy, sz, px, py, pz] de cada miembro del rack y de cada caja de producto
                // (acumuladas en todo el nodo). Los colores de las cajas van aparte (hex por instancia).
                var rackParts = [];
                var boxParts = [];
                var boxColors = [];
                // Armarios (kind=cabinet): caja opaca por instancia, con su color de ocupación.
                var cabinetParts = [];
                var cabinetColors = [];

                for (var i = 0; i < placed.length; i++) {
                    var b = placed[i];
                    var dw = typeof b.dim_w === 'number' && b.dim_w > 0 ? b.dim_w : 1;
                    var dd = typeof b.dim_d === 'number' && b.dim_d > 0 ? b.dim_d : 1;
                    var dh = typeof b.dim_h === 'number' && b.dim_h > 0 ? b.dim_h : 1;
                    // pos_* = esquina mínima; centramos la carcasa sobre ella. Ejes: X=pos_x, Y=pos_z (alto), Z=pos_y.
                    tmpMatrix.makeScale(dw, dh, dd);
                    tmpMatrix.setPosition(b.pos_x + dw / 2, b.pos_z + dh / 2, b.pos_y + dd / 2);
                    instanced.setMatrixAt(i, tmpMatrix);
                    tmpColor.setHex(colorForRatio(occupancyRatio(b)));
                    instanced.setColorAt(i, tmpColor);
                    indexByLocation[b.location_id] = i;

                    // Representación según el TIPO de ubicación:
                    //  - cabinet (armario): una caja OPACA cerrada (sin estructura ni cajas visibles).
                    //  - rack/shelf (estantería/estante abierto): estructura de rack con baldas y, si hay
                    //    contenido con dimensiones reales, las cajas de producto apiladas dentro.
                    // En todos los casos la carcasa translúcida de arriba sigue siendo el blanco del clic.
                    if ((b.kind || 'rack') === 'cabinet') {
                        cabinetParts.push([
                            dw * 0.98, dh * 0.98, dd * 0.98,
                            b.pos_x + dw / 2, b.pos_z + dh / 2, b.pos_y + dd / 2,
                        ]);
                        cabinetColors.push(colorForRatio(occupancyRatio(b)));
                    } else {
                        pushRackParts(rackParts, b.pos_x, b.pos_z, b.pos_y, dw, dh, dd);
                        if (Array.isArray(b.contents) && b.contents.length > 0) {
                            packContents(boxParts, boxColors, b.contents, b.pos_x, b.pos_z, b.pos_y, dw, dh, dd);
                        }
                    }

                    // Si no hubo envolvente, acumulamos límites para encuadrar la cámara.
                    if (!env) {
                        bounds.w = Math.max(bounds.w, b.pos_x + dw);
                        bounds.d = Math.max(bounds.d, b.pos_y + dd);
                        bounds.h = Math.max(bounds.h, b.pos_z + dh);
                    }
                }
                instanced.instanceMatrix.needsUpdate = true;
                if (instanced.instanceColor) { instanced.instanceColor.needsUpdate = true; }
                worldGroup.add(instanced);

                rackMesh = buildInstancedFromParts(rackMaterial, rackParts, null);
                if (rackMesh) { worldGroup.add(rackMesh); }
                productMesh = buildInstancedFromParts(productMaterial, boxParts, boxColors);
                if (productMesh) { worldGroup.add(productMesh); }
                cabinetMesh = buildInstancedFromParts(cabinetMaterial, cabinetParts, cabinetColors);
                if (cabinetMesh) { worldGroup.add(cabinetMesh); }
            }

            // Nodo SIN layout (sin envolvente y sin bins con coordenadas): en vez de un vacío negro que
            // parece un error, se dibuja una cuadrícula base para que se vea claramente una escena 3D vacía.
            // La vista muestra además el aviso "este nodo aún no tiene layout" (overlay).
            if (!env && placed.length === 0) {
                var baseSize = 20;
                addFloor(baseSize, baseSize);
                var baseGrid = new THREE.GridHelper(baseSize, baseSize, COLOR.envelope, 0x334155);
                baseGrid.position.set(baseSize / 2, 0, baseSize / 2);
                worldGroup.add(baseGrid);
                bounds = { w: baseSize, d: baseSize, h: 6 };
            }

            frameCamera(bounds);
        }

        // Encuadra la cámara para ver toda la envolvente/bins.
        function frameCamera(bounds) {
            var w = bounds.w > 0 ? bounds.w : 10;
            var d = bounds.d > 0 ? bounds.d : 10;
            var h = bounds.h > 0 ? bounds.h : 5;
            var cx = w / 2, cy = h / 2, cz = d / 2;
            var radius = Math.max(w, d, h);
            controls.target.set(cx, cy, cz);
            // Topes de zoom relativos al tamaño del nodo: ni meterse dentro de una caja ni alejarse al vacío.
            controls.minDistance = Math.max(0.5, radius * 0.25);
            controls.maxDistance = radius * 6;
            camera.position.set(cx + radius * 1.1, cy + radius * 1.2, cz + radius * 1.4);
            camera.near = Math.max(0.1, radius / 1000);
            camera.far = radius * 50;
            camera.updateProjectionMatrix();
            controls.update();
        }

        // Resalta los bins cuyos location_id vienen en la lista (pulso celeste). Reemplaza el resaltado previo.
        function highlight(locationIds) {
            clearHighlight();
            if (!Array.isArray(locationIds) || !instanced) { return; }
            if (!highlightEdges) {
                highlightEdges = new THREE.EdgesGeometry(unitBox);
            }
            locationIds.forEach(function (id) {
                var idx = indexByLocation[id];
                if (typeof idx !== 'number') { return; }
                instanced.getMatrixAt(idx, tmpMatrix);
                var box = new THREE.LineSegments(
                    highlightEdges,
                    new THREE.LineBasicMaterial({ color: COLOR.highlight, transparent: true, opacity: 1 })
                );
                // Un pelín más grande que el bin para que el contorno no se funda con la cara.
                var m = tmpMatrix.clone();
                box.applyMatrix4(m);
                box.scale.multiplyScalar(1.06);
                highlightGroup.add(box);
            });
        }

        function clearHighlight() {
            for (var i = highlightGroup.children.length - 1; i >= 0; i--) {
                var child = highlightGroup.children[i];
                highlightGroup.remove(child);
                if (child.material && typeof child.material.dispose === 'function') { child.material.dispose(); }
                // La geometría (highlightEdges) es compartida: no se dispone por instancia.
            }
        }

        // Clic → raycast contra el InstancedMesh → bin colocado.
        function onClick(event) {
            if (!instanced) { return; }
            var rect = renderer.domElement.getBoundingClientRect();
            pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
            pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(pointer, camera);
            var hits = raycaster.intersectObject(instanced);
            if (hits.length > 0 && typeof hits[0].instanceId === 'number') {
                var bin = placedBins[hits[0].instanceId];
                if (bin) { onBinClick(bin); }
            }
        }
        renderer.domElement.addEventListener('click', onClick);

        // Bucle de render con pulso del resaltado.
        var raf = null;
        var disposed = false;
        var clock = (typeof THREE.Clock === 'function') ? new THREE.Clock() : null;
        function animate() {
            if (disposed) { return; }
            raf = window.requestAnimationFrame(animate);
            var t = clock ? clock.getElapsedTime() : (Date.now() / 1000);
            var pulse = 0.55 + 0.45 * Math.sin(t * 4); // 0.1..1
            for (var i = 0; i < highlightGroup.children.length; i++) {
                var mat = highlightGroup.children[i].material;
                if (mat) { mat.opacity = pulse; }
            }
            // El paneo nunca baja del piso (refuerza el límite de "no mirar por debajo").
            if (controls.target.y < 0) { controls.target.y = 0; }
            controls.update();
            renderer.render(scene, camera);
        }

        // Ajuste de tamaño al del contenedor.
        function resize() {
            var w = container.clientWidth || 1;
            var h = container.clientHeight || 1;
            renderer.setSize(w, h, false);
            camera.aspect = w / h;
            camera.updateProjectionMatrix();
        }
        var ro = (typeof ResizeObserver === 'function') ? new ResizeObserver(resize) : null;
        if (ro) { ro.observe(container); }
        else { window.addEventListener('resize', resize); }

        function dispose() {
            if (disposed) { return; }
            disposed = true;
            if (raf) { window.cancelAnimationFrame(raf); }
            renderer.domElement.removeEventListener('click', onClick);
            if (ro) { ro.disconnect(); } else { window.removeEventListener('resize', resize); }
            clearWorld();
            if (highlightEdges) { highlightEdges.dispose(); highlightEdges = null; }
            unitBox.dispose();
            binMaterial.dispose();
            rackMaterial.dispose();
            productMaterial.dispose();
            cabinetMaterial.dispose();
            controls.dispose();
            renderer.dispose();
            if (renderer.domElement && renderer.domElement.parentNode === container) {
                container.removeChild(renderer.domElement);
            }
        }

        // Primer layout + arranque.
        resize();
        setLayout(opts.layout || null);
        animate();

        return {
            setLayout: setLayout,
            highlight: highlight,
            clearHighlight: clearHighlight,
            dispose: dispose,
        };
    }

    window.DismacWarehouse3D = { mount: mount };
})();
