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
 *
 * Capacidades extra (frente A3 — herramienta de carga real), TODAS client-side sobre el plan ya recibido:
 *   1) SECUENCIA DE CARGA ANIMADA: reproduce la carga caja por caja en orden `order` (1→N). Cada caja
 *      "entra" desde la PUERTA del cajón (extremo +X) deslizándose a su posición mientras crece de escala
 *      0→1. API: `playLoadSequence()`, `pauseLoadSequence()`, `setLoadStep(k)`, `setPlaybackSpeed(x)`.
 *   2) AVISOS DE ESTIBA: el visor NO calcula la heurística (la hace la vista con los mismos datos), pero
 *      resalta en 3D las cajas problemáticas con un contorno rojo vía `setStowWarnings(indices)`.
 *   3) COLOR POR ORDEN DE DESCARGA: `setStopColors(on)` recolorea las cajas por su orden de descarga. El
 *      backend NO expone todavía la parada/secuencia de entrega por caja, así que se usa el ORDEN DE CARGA
 *      INVERTIDO como proxy LIFO (lo último que entra es lo primero que se baja). PENDIENTE BACKEND:
 *      exponer la parada real por caja para colorear por parada de la ruta del día.
 *
 * Índice de cajas: `setStowWarnings` y el color por descarga usan el MISMO orden que `drawnBoxes`: las
 * cajas dibujables (isDrawable) ORDENADAS por `order` ascendente. La vista replica ese filtro+orden para
 * que los índices que pasa coincidan con los de aquí.
 */
(function () {
    'use strict';

    var COLOR = {
        cargo: 0x94a3b8, // gris azulado: líneas del cajón
        grid: 0x334155, // gris oscuro: cuadrícula del piso
        highlight: 0x38bdf8, // celeste: caja seleccionada
        warning: 0xef4444, // rojo: contorno de caja con aviso de estiba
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

    // Suaviza la entrada de una caja (empieza y termina lento): 1-(1-t)^2.
    function easeOut(t) {
        var c = t < 0 ? 0 : (t > 1 ? 1 : t);
        return 1 - (1 - c) * (1 - c);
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
        // La vista escucha el avance de la secuencia para refrescar el slider y el botón Play/Pausa.
        var onSequence = typeof opts.onSequence === 'function' ? opts.onSequence : function () {};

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
        var drawnBoxes = []; // lista de cajas dibujadas, ORDENADAS por `order`, en el MISMO orden que las instancias.
        var finalMatrices = []; // Matrix4 final (posición+escala) por caja, índice = drawnBoxes.
        var finalScale = []; // {x,y,z} escala final por caja (para interpolar la entrada).
        var finalPos = []; // {x,y,z} centro final por caja (para interpolar la entrada).
        var sceneBounds = { l: 0, w: 0, h: 0 }; // dimensiones de encuadre (para ubicar la "puerta" de entrada).
        var highlightMesh = null; // wireframe sobre la caja seleccionada.
        var highlightEdges = null; // EdgesGeometry reutilizada para el resaltado y los avisos.
        var warnMeshes = []; // contornos rojos de las cajas con aviso de estiba.
        var stopColorsOn = false; // ¿colorear por orden de descarga (proxy LIFO) en vez de por SKU?

        // Estado de la secuencia de carga animada. step = cuántas cajas ya están 100% colocadas; si
        // `playing`, la caja `step` está ENTRANDO con progreso `t` (0..1). speed multiplica la velocidad.
        var seq = { playing: false, step: 0, t: 0, speed: 1, stepMs: 650 };
        var lastTs = 0;

        var raycaster = new THREE.Raycaster();
        var pointer = new THREE.Vector2();
        var tmpMatrix = new THREE.Matrix4();
        var tmpColor = new THREE.Color();

        function clearWorld() {
            clearHighlight();
            clearWarnings();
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
            finalMatrices = [];
            finalScale = [];
            finalPos = [];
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

        // Escala + posición → matriz (reutiliza `out`).
        function compose(sx, sy, sz, px, py, pz, out) {
            out.makeScale(sx, sy, sz);
            out.setPosition(px, py, pz);
            return out;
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

            // Cajas dibujables ORDENADAS por orden de carga (1→N). El índice resultante es el contrato que
            // comparten setStowWarnings y el color por descarga con la vista.
            var drawable = boxes.filter(isDrawable).slice().sort(function (a, b) {
                return (a.order || 0) - (b.order || 0);
            });
            drawnBoxes = drawable;
            if (drawable.length > 0) {
                instanced = new THREE.InstancedMesh(unitBox, boxMaterial, drawable.length);
                instanced.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(drawable.length * 3), 3);
                for (var i = 0; i < drawable.length; i++) {
                    var b = drawable[i];
                    // Esquina mínima (x largo, y ancho, z alto) → centro; escala (l, h, w). Un pelín menos
                    // (0.98) para dejar una fina separación visual entre cajas contiguas.
                    var sl = b.l * 0.98, sh = b.h * 0.98, sw = b.w * 0.98;
                    var px = b.x + b.l / 2, py = b.z + b.h / 2, pz = b.y + b.w / 2;
                    finalScale[i] = { x: sl, y: sh, z: sw };
                    finalPos[i] = { x: px, y: py, z: pz };
                    var m = new THREE.Matrix4();
                    compose(sl, sh, sw, px, py, pz, m);
                    finalMatrices[i] = m;
                    instanced.setMatrixAt(i, m);

                    if (!(cargoL > 0)) {
                        bounds.l = Math.max(bounds.l, b.x + b.l);
                        bounds.w = Math.max(bounds.w, b.y + b.w);
                        bounds.h = Math.max(bounds.h, b.z + b.h);
                    }
                }
                instanced.instanceMatrix.needsUpdate = true;
                worldGroup.add(instanced);
                applyColors(); // pinta por SKU o por descarga según el estado actual.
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

            sceneBounds = bounds;

            // Nuevo plan → la secuencia arranca "todo cargado" (comportamiento histórico: se ven todas las
            // cajas). La vista puede luego animar con play/slider.
            seq.playing = false;
            seq.step = drawnBoxes.length;
            seq.t = 0;
            applyStep();
            notifySequence();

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

        // ------------------------------------------------------------------ colores (SKU | descarga)

        // Recolorea todas las instancias: por SKU (default) o por ORDEN DE DESCARGA (proxy LIFO del orden
        // de carga invertido). Primera en bajar = extremo verde del degradado; última = extremo violeta.
        function applyColors() {
            if (!instanced || !instanced.instanceColor) { return; }
            var total = drawnBoxes.length;
            for (var i = 0; i < total; i++) {
                if (stopColorsOn) {
                    // drawnBoxes está en orden de CARGA (i=0 primero en cargar). LIFO: lo último en cargar
                    // (i mayor) es lo PRIMERO en descargar. frac 0 = primera parada de descarga.
                    var unloadRank = total > 1 ? (total - 1 - i) / (total - 1) : 0;
                    var hue = 135 + unloadRank * 155; // 135° (verde) → 290° (violeta).
                    tmpColor.setHSL(hue / 360, 0.6, 0.55);
                } else {
                    tmpColor.setHSL(hueForSku(drawnBoxes[i].sku) / 360, 0.62, 0.55);
                }
                instanced.setColorAt(i, tmpColor);
            }
            instanced.instanceColor.needsUpdate = true;
        }

        // API pública: alterna el coloreado por orden de descarga (proxy) vs por producto.
        function setStopColors(on) {
            stopColorsOn = !!on;
            applyColors();
        }

        // ------------------------------------------------------------------ secuencia de carga animada

        // Pinta el estado actual de la secuencia en el InstancedMesh: las primeras `step` cajas 100%
        // colocadas y, si está reproduciéndose, la caja `step` entrando desde la puerta con progreso `t`.
        function applyStep() {
            if (!instanced) { return; }
            var total = drawnBoxes.length;
            var entering = seq.playing && seq.step < total;
            var count = seq.step + (entering ? 1 : 0);
            if (count > total) { count = total; }
            if (count < 0) { count = 0; }
            instanced.count = count;

            for (var i = 0; i < seq.step && i < total; i++) {
                instanced.setMatrixAt(i, finalMatrices[i]);
            }
            if (entering) {
                var j = seq.step;
                var b = drawnBoxes[j];
                var fs = finalScale[j];
                var fp = finalPos[j];
                var e = easeOut(seq.t);
                // Entra desde la PUERTA (extremo +X del cajón), deslizándose a su X final y creciendo 0→1.
                var startX = sceneBounds.l + b.l * 0.5 + 0.3;
                var px = startX + (fp.x - startX) * e;
                compose(fs.x * e, fs.y * e, fs.z * e, px, fp.y, fp.z, tmpMatrix);
                instanced.setMatrixAt(j, tmpMatrix);
            }
            instanced.instanceMatrix.needsUpdate = true;
        }

        // Avisa a la vista del estado de la secuencia (para el slider y el botón Play/Pausa).
        function notifySequence() {
            onSequence({ step: seq.step, total: drawnBoxes.length, playing: seq.playing });
        }

        // API pública: reproduce la carga desde donde esté; si ya terminó, reinicia desde la primera caja.
        function playLoadSequence() {
            if (drawnBoxes.length === 0) { return; }
            if (seq.step >= drawnBoxes.length) { seq.step = 0; seq.t = 0; }
            seq.playing = true;
            lastTs = now();
            notifySequence();
        }

        // API pública: pausa la reproducción conservando el avance actual.
        function pauseLoadSequence() {
            seq.playing = false;
            applyStep();
            notifySequence();
        }

        // API pública: muestra la carga HASTA la caja k (0..N) sin animar (para el slider de pasos).
        function setLoadStep(k) {
            var total = drawnBoxes.length;
            var step = Math.round(Number(k) || 0);
            if (step < 0) { step = 0; }
            if (step > total) { step = total; }
            seq.playing = false;
            seq.step = step;
            seq.t = 0;
            applyStep();
            notifySequence();
        }

        // API pública: velocidad de reproducción (1 = normal). Acotada a un rango sensato.
        function setPlaybackSpeed(x) {
            var s = Number(x);
            if (!isFinite(s) || s <= 0) { s = 1; }
            seq.speed = Math.max(0.1, Math.min(8, s));
        }

        function getBoxCount() {
            return drawnBoxes.length;
        }

        function now() {
            return (window.performance && typeof window.performance.now === 'function')
                ? window.performance.now() : Date.now();
        }

        // ------------------------------------------------------------------ avisos de estiba (resaltado 3D)

        // API pública: contornea en rojo las cajas señaladas por la vista (índices sobre drawnBoxes). La
        // heurística la calcula la vista con los mismos datos; aquí solo se resalta en 3D.
        function setStowWarnings(indices) {
            clearWarnings();
            if (!instanced) { return; }
            var list = Array.isArray(indices) ? indices : [];
            if (list.length === 0) { return; }
            if (!highlightEdges) { highlightEdges = new THREE.EdgesGeometry(unitBox); }
            for (var n = 0; n < list.length; n++) {
                var idx = list[n];
                if (typeof idx !== 'number' || idx < 0 || idx >= drawnBoxes.length || !finalMatrices[idx]) { continue; }
                var mesh = new THREE.LineSegments(
                    highlightEdges,
                    new THREE.LineBasicMaterial({ color: COLOR.warning })
                );
                mesh.applyMatrix4(finalMatrices[idx].clone());
                mesh.scale.multiplyScalar(1.03);
                worldGroup.add(mesh);
                warnMeshes.push(mesh);
            }
        }

        function clearWarnings() {
            for (var i = 0; i < warnMeshes.length; i++) {
                var mesh = warnMeshes[i];
                worldGroup.remove(mesh);
                if (mesh.material && typeof mesh.material.dispose === 'function') { mesh.material.dispose(); }
            }
            warnMeshes = [];
        }

        // ------------------------------------------------------------------ clic / resaltado de selección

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

            // Avance de la secuencia de carga (si se está reproduciendo).
            if (seq.playing) {
                var total = drawnBoxes.length;
                var t = now();
                var dt = lastTs ? (t - lastTs) : 16;
                lastTs = t;
                seq.t += dt / (seq.stepMs / seq.speed);
                while (seq.t >= 1 && seq.step < total) { seq.step++; seq.t -= 1; }
                if (seq.step >= total) {
                    seq.step = total;
                    seq.t = 0;
                    seq.playing = false;
                    notifySequence();
                }
                applyStep();
            }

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
            seq.playing = false;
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
            // Secuencia de carga animada.
            playLoadSequence: playLoadSequence,
            pauseLoadSequence: pauseLoadSequence,
            setLoadStep: setLoadStep,
            setPlaybackSpeed: setPlaybackSpeed,
            getBoxCount: getBoxCount,
            // Color por orden de descarga (proxy LIFO) y avisos de estiba.
            setStopColors: setStopColors,
            setStowWarnings: setStowWarnings,
        };
    }

    window.DismacTruck3D = { mount: mount };
})();
