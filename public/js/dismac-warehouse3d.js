/**
 * Motor del gemelo 3D del almacén (OLA VI, F11.4) para el admin Filament. Script CLÁSICO global (no ESM):
 * el bloque @script de la página carga Three.js SELF-HOST como módulo ESM (importmap self-host, CERO CDN) y
 * le PASA `THREE` y `OrbitControls` a `window.DismacWarehouse3D.mount(...)`. Así toda la lógica pesada de la
 * escena vive aquí (como dismac-live.js / dismac-maps.js) y la vista queda delgada.
 *
 * Dibuja: la ENVOLVENTE del nodo (caja wireframe width×depth×height) con piso y el punto de SALIDA si existe;
 * y cada bin CON coordenadas como una caja posicionada y escalada por sus dimensiones, coloreada por
 * OCUPACIÓN (vacío = verde, parcial = ámbar, lleno = rojo). Los bins se dibujan con un InstancedMesh (una
 * geometría/material reutilizados) para que sea liviano con miles de ubicaciones. Clic en un bin → callback
 * con su detalle. `highlight(locationIds)` resalta (pulso) los bins de un SKU buscado. Los bins SIN
 * coordenadas no se dibujan (la página los lista aparte). `dispose()` libera todo al salir (SPA-safe).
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
    };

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

        // Luces: ambiente suave + direccional para dar volumen a las cajas.
        scene.add(new THREE.AmbientLight(0xffffff, 0.75));
        var dir = new THREE.DirectionalLight(0xffffff, 0.9);
        dir.position.set(1, 2, 1.5);
        scene.add(dir);

        // Geometría/material unitarios reutilizados por TODOS los bins (clave para que sea liviano).
        var unitBox = new THREE.BoxGeometry(1, 1, 1);
        var binMaterial = new THREE.MeshStandardMaterial({
            roughness: 0.7,
            metalness: 0.0,
            transparent: true,
            opacity: 0.92,
        });

        // Grupos que se reemplazan al recargar layout (para liberar sin tocar luces/cámara).
        var worldGroup = new THREE.Group();
        scene.add(worldGroup);

        var instanced = null; // InstancedMesh de los bins colocados.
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
        function clearWorld() {
            if (instanced) {
                worldGroup.remove(instanced);
                instanced.geometry = unitBox; // la geometría es compartida; no se dispone aquí.
                instanced.dispose();
                instanced = null;
            }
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

                // Piso cuadriculado al nivel Y=0.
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

            // Bins COLOCADOS (con coordenadas) → InstancedMesh.
            var placed = bins.filter(isPlaced);
            placedBins = placed;
            if (placed.length > 0) {
                instanced = new THREE.InstancedMesh(unitBox, binMaterial, placed.length);
                instanced.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(placed.length * 3), 3);
                for (var i = 0; i < placed.length; i++) {
                    var b = placed[i];
                    var dw = typeof b.dim_w === 'number' && b.dim_w > 0 ? b.dim_w : 1;
                    var dd = typeof b.dim_d === 'number' && b.dim_d > 0 ? b.dim_d : 1;
                    var dh = typeof b.dim_h === 'number' && b.dim_h > 0 ? b.dim_h : 1;
                    // pos_* = esquina mínima; centramos la caja sobre ella. Ejes: X=pos_x, Y=pos_z (alto), Z=pos_y.
                    tmpMatrix.makeScale(dw, dh, dd);
                    tmpMatrix.setPosition(b.pos_x + dw / 2, b.pos_z + dh / 2, b.pos_y + dd / 2);
                    instanced.setMatrixAt(i, tmpMatrix);
                    tmpColor.setHex(colorForRatio(occupancyRatio(b)));
                    instanced.setColorAt(i, tmpColor);
                    indexByLocation[b.location_id] = i;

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
            }

            // Nodo SIN layout (sin envolvente y sin bins con coordenadas): en vez de un vacío negro que
            // parece un error, se dibuja una cuadrícula base para que se vea claramente una escena 3D vacía.
            // La vista muestra además el aviso "este nodo aún no tiene layout" (overlay).
            if (!env && placed.length === 0) {
                var baseSize = 20;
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
