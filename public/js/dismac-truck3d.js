/**
 * Motor del visor "Truck 3D load" para el admin Filament. Script CLÁSICO global (no ESM): el bloque
 * @script de la página carga Three.js SELF-HOST como módulo ESM (importmap self-host, CERO CDN) y le PASA
 * `THREE` y `OrbitControls` a `window.DismacTruck3D.mount(...)`. Toda la lógica pesada de la escena vive
 * aquí (como dismac-warehouse3d.js) y la vista queda delgada.
 *
 * Dibuja: el CAJÓN de carga del camión (caja wireframe L×A×H con piso cuadriculado) y cada bulto YA
 * UBICADO como una caja posicionada y escalada por sus medidas, coloreada por PRODUCTO (hash del SKU) para
 * distinguir los bultos de un mismo pedido. Los bultos se dibujan con un InstancedMesh (una geometría y un
 * material reutilizados) para que sea liviano con cientos de cajas. Clic en una caja → callback con su
 * detalle. `setPlan(plan)` reemplaza el contenido; `dispose()` libera todo al salir (SPA-safe).
 *
 * Unidades y ejes: el plan trae las cajas en METROS (x,y,z esquina mínima; l,w,h medidas) y el cajón en
 * CENTÍMETROS (vehicle.cargo_*_cm → se divide por 100). Mapeo a Three.js: X = largo (x, l), Y = alto
 * (z, h, vertical), Z = ancho (y, w). Las coordenadas de una caja son su esquina mínima; se centra sobre ella.
 */
(function () {
    'use strict';

    var COLOR = {
        cargo: 0x94a3b8, // gris azulado: líneas del cajón
        grid: 0x334155, // gris oscuro: cuadrícula del piso
        highlight: 0x38bdf8, // celeste: caja seleccionada
        floor: 0x0f172a, // slate oscuro: piso OPACO del cajón (tapa la vista por debajo)
    };

    // Color estable por SKU: hash de la cadena → tono HSL. Mismo producto, mismo color en cada corrida.
    function hueForSku(sku) {
        var str = String(sku == null ? '' : sku);
        var hash = 0;
        for (var i = 0; i < str.length; i++) {
            hash = (hash * 31 + str.charCodeAt(i)) % 360;
        }
        return (hash + 360) % 360;
    }

    // ¿La caja tiene posición y medidas completas para dibujarse?
    function isDrawable(box) {
        return box
            && typeof box.x === 'number' && typeof box.y === 'number' && typeof box.z === 'number'
            && typeof box.l === 'number' && typeof box.w === 'number' && typeof box.h === 'number'
            && box.l > 0 && box.w > 0 && box.h > 0;
    }

    function mount(opts) {
        opts = opts || {};
        var THREE = opts.THREE;
        var OrbitControls = opts.OrbitControls;
        var container = opts.container;
        if (!THREE || !OrbitControls || !container) {
            return null;
        }
        var onBoxClick = typeof opts.onBoxClick === 'function' ? opts.onBoxClick : function () {};

        var scene = new THREE.Scene();
        scene.background = new THREE.Color(0x0b1220); // fondo "noche" para contraste de las cajas.

        var camera = new THREE.PerspectiveCamera(55, 1, 0.01, 5000);

        var renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        container.appendChild(renderer.domElement);
        renderer.domElement.style.display = 'block';
        renderer.domElement.style.width = '100%';
        renderer.domElement.style.height = '100%';

        var controls = new OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.dampingFactor = 0.08;
        // Límites de cámara: como la base de una casa, NO se puede mirar el cajón por debajo del piso (solo
        // de frente y desde arriba). El azimut (giro horizontal) queda libre para rodear el camión;
        // minDistance/maxDistance se fijan al encuadrar.
        controls.maxPolarAngle = Math.PI * 0.495;
        controls.minPolarAngle = 0.08;
        controls.screenSpacePanning = false;

        scene.add(new THREE.AmbientLight(0xffffff, 0.8));
        var dir = new THREE.DirectionalLight(0xffffff, 0.9);
        dir.position.set(1, 2, 1.5);
        scene.add(dir);

        // Geometría/material unitarios reutilizados por TODAS las cajas (clave para que sea liviano).
        var unitBox = new THREE.BoxGeometry(1, 1, 1);
        var boxMaterial = new THREE.MeshStandardMaterial({
            roughness: 0.65,
            metalness: 0.0,
            transparent: true,
            opacity: 0.95,
        });

        var worldGroup = new THREE.Group();
        scene.add(worldGroup);

        var instanced = null; // InstancedMesh de los bultos.
        var drawnBoxes = []; // lista de cajas dibujadas, en el MISMO orden que las instancias.
        var highlightMesh = null; // wireframe sobre la caja seleccionada.
        var highlightEdges = null; // EdgesGeometry reutilizada para el resaltado.

        var raycaster = new THREE.Raycaster();
        var pointer = new THREE.Vector2();
        var tmpMatrix = new THREE.Matrix4();
        var tmpColor = new THREE.Color();

        function clearWorld() {
            clearHighlight();
            if (instanced) {
                worldGroup.remove(instanced);
                instanced.dispose();
                instanced = null;
            }
            for (var i = worldGroup.children.length - 1; i >= 0; i--) {
                var child = worldGroup.children[i];
                worldGroup.remove(child);
                disposeObject(child);
            }
            drawnBoxes = [];
        }

        function disposeObject(obj) {
            obj.traverse(function (node) {
                if (node.geometry && node.geometry !== unitBox && node.geometry !== highlightEdges) {
                    node.geometry.dispose();
                }
                if (node.material && node.material !== boxMaterial) {
                    var mats = Array.isArray(node.material) ? node.material : [node.material];
                    mats.forEach(function (m) { if (m && typeof m.dispose === 'function') { m.dispose(); } });
                }
            });
        }

        // Construye la escena a partir de un plan { vehicle, boxes }.
        function setPlan(plan) {
            clearWorld();
            plan = plan || {};
            var vehicle = plan.vehicle || {};
            var boxes = Array.isArray(plan.boxes) ? plan.boxes : [];

            // Cajón del camión (cm → m). Si falta alguna medida, se encuadra por las cajas.
            var cargoL = toMeters(vehicle.cargo_l_cm);
            var cargoW = toMeters(vehicle.cargo_w_cm);
            var cargoH = toMeters(vehicle.cargo_h_cm);
            var bounds = { l: 0, w: 0, h: 0 };

            if (cargoL > 0 && cargoW > 0 && cargoH > 0) {
                bounds = { l: cargoL, w: cargoW, h: cargoH };
                var cargoGeo = new THREE.BoxGeometry(cargoL, cargoH, cargoW);
                var edges = new THREE.LineSegments(
                    new THREE.EdgesGeometry(cargoGeo),
                    new THREE.LineBasicMaterial({ color: COLOR.cargo })
                );
                // Ejes: X = largo, Y = alto, Z = ancho. La caja se centra en el octante positivo.
                edges.position.set(cargoL / 2, cargoH / 2, cargoW / 2);
                worldGroup.add(edges);
                cargoGeo.dispose();

                // Piso OPACO del cajón (tapa la vista por debajo) + cuadrícula encima.
                addFloor(cargoL, cargoW);
                var span = Math.max(cargoL, cargoW);
                var grid = new THREE.GridHelper(span, Math.max(2, Math.round(span)), COLOR.cargo, COLOR.grid);
                grid.position.set(cargoL / 2, 0, cargoW / 2);
                worldGroup.add(grid);
            }

            var drawable = boxes.filter(isDrawable);
            drawnBoxes = drawable;
            if (drawable.length > 0) {
                instanced = new THREE.InstancedMesh(unitBox, boxMaterial, drawable.length);
                instanced.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(drawable.length * 3), 3);
                for (var i = 0; i < drawable.length; i++) {
                    var b = drawable[i];
                    // Esquina mínima (x largo, y ancho, z alto) → centro; escala (l, h, w). Un pelín menos
                    // (0.98) para dejar una fina separación visual entre cajas contiguas.
                    tmpMatrix.makeScale(b.l * 0.98, b.h * 0.98, b.w * 0.98);
                    tmpMatrix.setPosition(b.x + b.l / 2, b.z + b.h / 2, b.y + b.w / 2);
                    instanced.setMatrixAt(i, tmpMatrix);
                    tmpColor.setHSL(hueForSku(b.sku) / 360, 0.62, 0.55);
                    instanced.setColorAt(i, tmpColor);

                    if (!(cargoL > 0)) {
                        bounds.l = Math.max(bounds.l, b.x + b.l);
                        bounds.w = Math.max(bounds.w, b.y + b.w);
                        bounds.h = Math.max(bounds.h, b.z + b.h);
                    }
                }
                instanced.instanceMatrix.needsUpdate = true;
                if (instanced.instanceColor) { instanced.instanceColor.needsUpdate = true; }
                worldGroup.add(instanced);
            }

            // Ni cajón ni cajas: cuadrícula base para que no sea un vacío negro que parece un error.
            if (!(cargoL > 0) && drawable.length === 0) {
                var baseSize = 6;
                addFloor(baseSize, baseSize);
                var baseGrid = new THREE.GridHelper(baseSize, baseSize, COLOR.cargo, COLOR.grid);
                baseGrid.position.set(baseSize / 2, 0, baseSize / 2);
                worldGroup.add(baseGrid);
                bounds = { l: baseSize, w: baseSize, h: 2 };
            }

            frameCamera(bounds);
        }

        function toMeters(cm) {
            return typeof cm === 'number' && cm > 0 ? cm / 100 : 0;
        }

        // Piso OPACO del cajón: plano slate un pelín bajo la cuadrícula para que no se vea "a través".
        function addFloor(l, w) {
            var floorGeo = new THREE.PlaneGeometry(l, w);
            var floor = new THREE.Mesh(
                floorGeo,
                new THREE.MeshStandardMaterial({ color: COLOR.floor, roughness: 1, metalness: 0 })
            );
            floor.rotation.x = -Math.PI / 2;
            floor.position.set(l / 2, -0.01, w / 2);
            worldGroup.add(floor);
        }

        function frameCamera(bounds) {
            var l = bounds.l > 0 ? bounds.l : 4;
            var w = bounds.w > 0 ? bounds.w : 4;
            var h = bounds.h > 0 ? bounds.h : 2;
            var cx = l / 2, cy = h / 2, cz = w / 2;
            var radius = Math.max(l, w, h);
            controls.target.set(cx, cy, cz);
            controls.minDistance = Math.max(0.3, radius * 0.25);
            controls.maxDistance = radius * 6;
            camera.position.set(cx + radius * 1.2, cy + radius * 1.1, cz + radius * 1.5);
            camera.near = Math.max(0.01, radius / 1000);
            camera.far = radius * 50;
            camera.updateProjectionMatrix();
            controls.update();
        }

        // Clic → raycast contra el InstancedMesh → caja dibujada → resalta y avisa su detalle.
        function onClick(event) {
            if (!instanced) { return; }
            var rect = renderer.domElement.getBoundingClientRect();
            pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1;
            pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(pointer, camera);
            var hits = raycaster.intersectObject(instanced);
            if (hits.length > 0 && typeof hits[0].instanceId === 'number') {
                var box = drawnBoxes[hits[0].instanceId];
                if (box) {
                    highlightAt(hits[0].instanceId);
                    onBoxClick(box);
                }
            }
        }
        renderer.domElement.addEventListener('click', onClick);

        // Resalta la caja de un índice con un wireframe celeste (reemplaza el resaltado previo).
        function highlightAt(index) {
            clearHighlight();
            if (!instanced) { return; }
            if (!highlightEdges) { highlightEdges = new THREE.EdgesGeometry(unitBox); }
            instanced.getMatrixAt(index, tmpMatrix);
            highlightMesh = new THREE.LineSegments(
                highlightEdges,
                new THREE.LineBasicMaterial({ color: COLOR.highlight })
            );
            highlightMesh.applyMatrix4(tmpMatrix.clone());
            highlightMesh.scale.multiplyScalar(1.04);
            worldGroup.add(highlightMesh);
        }

        function clearHighlight() {
            if (highlightMesh) {
                worldGroup.remove(highlightMesh);
                if (highlightMesh.material && typeof highlightMesh.material.dispose === 'function') {
                    highlightMesh.material.dispose();
                }
                highlightMesh = null;
            }
        }

        var raf = null;
        var disposed = false;
        function animate() {
            if (disposed) { return; }
            raf = window.requestAnimationFrame(animate);
            // El paneo nunca baja del piso (refuerza el límite de "no mirar por debajo").
            if (controls.target.y < 0) { controls.target.y = 0; }
            controls.update();
            renderer.render(scene, camera);
        }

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
            boxMaterial.dispose();
            controls.dispose();
            renderer.dispose();
            if (renderer.domElement && renderer.domElement.parentNode === container) {
                container.removeChild(renderer.domElement);
            }
        }

        resize();
        setPlan(opts.plan || null);
        animate();

        return {
            setPlan: setPlan,
            dispose: dispose,
        };
    }

    window.DismacTruck3D = { mount: mount };
})();
