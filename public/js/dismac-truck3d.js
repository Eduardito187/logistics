/**
 * Motor del visor "Truck 3D load" para el admin Filament. Script CLÁSICO global (no ESM): el bloque
 * @script de la página importa el NÚCLEO 3D self-host (dismac-three-core.js, CERO CDN) como módulo ESM y le
 * PASA el módulo a `window.DismacTruck3D.mount({ core, ... })`. Toda la lógica de dominio (cajón, bultos,
 * secuencia de carga, avisos de estiba, color por destino) vive aquí; el núcleo aporta la escena, las luces,
 * el picking por GPU, el perfil de calidad adaptativo y la liberación estricta.
 *
 * Consume del núcleo (Ola 0, NO lo modificamos): `createViewer(container, { onPick, quality })` →
 * `.world/.add/.remove/.addPickable/.pickAt/.frameBox/.controls/.THREE/.dispose`, e `InstancedBoxes({count})`
 * → `.set/.commit/.resize/.object3d/.mesh/.dispose`. Una caja por pieza en un solo draw-call.
 *
 * Dibuja: el CAJÓN de carga del camión (wireframe L×A×H con piso opaco y cuadrícula) y cada bulto YA UBICADO
 * como una caja posicionada y escalada por sus medidas, coloreada por PRODUCTO (hash del SKU) o por DESTINO
 * (parada de la ruta). Clic en una caja → callback con su detalle.
 *
 * Unidades y ejes (GOTCHA cm↔m): el plan trae las cajas en METROS (x,y,z esquina mínima; l,w,h medidas) y el
 * cajón en CENTÍMETROS (vehicle.cargo_*_cm → se divide por 100). Mapeo a Three.js: X = largo (x, l),
 * Y = alto (z, h, vertical), Z = ancho (y, w). Las coordenadas de una caja son su esquina mínima; se centra.
 *
 * Capacidades (frente TR), TODAS client-side sobre el plan ya recibido:
 *   1) SECUENCIA DE CARGA ANIMADA (TR-006): reproduce la carga caja por caja en orden `order` (1→N). Cada
 *      caja "entra" desde la PUERTA del cajón (extremo +X) deslizándose a su posición mientras crece 0→1.
 *      API: `playLoadSequence()`, `pauseLoadSequence()`, `setLoadStep(k)`, `setPlaybackSpeed(x)`.
 *   2) AVISOS DE ESTIBA (TR-002): el visor resalta en 3D con un contorno rojo las cajas problemáticas que le
 *      pasa la vista vía `setStowWarnings(indices)`.
 *   3) COLOR POR DESTINO (TR-004): `setStopColors(on)` recolorea las cajas por su PARADA de entrega real
 *      (`box.stop`). Sin paradas en el plan cae a un degradado por orden de descarga (proxy LIFO).
 *
 * Índice de cajas: `setStowWarnings` y el color usan el MISMO orden que `drawnBoxes`: las cajas dibujables
 * ORDENADAS por `order` ascendente. La vista replica ese filtro+orden para que los índices coincidan.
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

    function now() {
        return (window.performance && typeof window.performance.now === 'function')
            ? window.performance.now() : Date.now();
    }

    function toMeters(cm) {
        return typeof cm === 'number' && cm > 0 ? cm / 100 : 0;
    }

    function mount(opts) {
        opts = opts || {};
        var core = opts.core;
        var container = opts.container;
        if (!core || typeof core.createViewer !== 'function' || !container) {
            return null;
        }
        var onBoxClick = typeof opts.onBoxClick === 'function' ? opts.onBoxClick : function () {};
        // La vista escucha el avance de la secuencia para refrescar el slider y el botón Play/Pausa.
        var onSequence = typeof opts.onSequence === 'function' ? opts.onSequence : function () {};

        // Crea el visor del núcleo: él monta renderer, escena, luces, cámara, OrbitControls y el bucle.
        var viewer = core.createViewer(container, {
            quality: 'auto',
            background: 0x0b1220,
            onPick: function (hit) { onPick(hit); },
            onFrame: function (dt) { onFrame(dt); },
        });
        if (!viewer || viewer.supported === false) {
            return null; // sin WebGL: la vista cae a su aviso. El núcleo ya devolvió un stub seguro.
        }

        var THREE = viewer.THREE;
        // No mirar el cajón por debajo del piso (como la base de una casa): solo de frente y desde arriba.
        if (viewer.controls) {
            viewer.controls.maxPolarAngle = Math.PI * 0.495;
            viewer.controls.minPolarAngle = 0.05;
        }

        // Material e instancias de los bultos (una caja por pieza; un draw-call).
        var boxes = null; // core.InstancedBoxes
        var pickHandle = null; // handle de picking del InstancedMesh
        var drawnBoxes = []; // cajas dibujadas ORDENADAS por `order` (mismo orden que las instancias)
        var finalCenter = []; // [cx,cy,cz] centro final (m) por caja
        var finalSize = []; // [sl,sh,sw] escala final (m) por caja
        var sceneBounds = { l: 0, w: 0, h: 0 }; // encuadre; sitúa la "puerta" de entrada (extremo +X)
        var stopColorsOn = false; // ¿colorear por destino/orden de descarga en vez de por SKU?
        var distinctStops = []; // secuencias de parada presentes (orden asc), para el color por destino

        var extras = []; // objetos del cajón que YO agrego al mundo (edges, piso, grid): a liberar entre planes
        var highlightMesh = null; // wireframe sobre la caja seleccionada
        var highlightEdges = null; // EdgesGeometry unitaria reutilizada para resaltado y avisos
        var unitBox = new THREE.BoxGeometry(1, 1, 1); // geometría unitaria para contornos
        var warnMeshes = []; // contornos rojos de las cajas con aviso de estiba
        var palletMeshes = []; // losas de tarima (TR-007) bajo los grupos paletizados

        var tmpColor = new THREE.Color();

        // Estado de la secuencia de carga. step = cuántas cajas ya están 100% colocadas; si `playing`, la
        // caja `step` está ENTRANDO con progreso `t` (0..1). speed multiplica la velocidad.
        var seq = { playing: false, step: 0, t: 0, speed: 1, stepMs: 650 };
        var lastTs = 0;

        // ---------------------------------------------------------------- construcción de la escena

        function clearWorld() {
            clearHighlight();
            clearWarnings();
            clearPallets();
            if (pickHandle && typeof pickHandle.remove === 'function') { pickHandle.remove(); pickHandle = null; }
            if (boxes) {
                viewer.remove(boxes.object3d);
                boxes.dispose();
                boxes = null;
            }
            for (var i = 0; i < extras.length; i++) {
                viewer.remove(extras[i]);
                disposeObject(extras[i]);
            }
            extras = [];
            drawnBoxes = [];
            finalCenter = [];
            finalSize = [];
            distinctStops = [];
        }

        function disposeObject(obj) {
            obj.traverse(function (node) {
                if (node.geometry && typeof node.geometry.dispose === 'function') { node.geometry.dispose(); }
                if (node.material) {
                    var mats = Array.isArray(node.material) ? node.material : [node.material];
                    mats.forEach(function (m) { if (m && typeof m.dispose === 'function') { m.dispose(); } });
                }
            });
        }

        // Piso OPACO del cajón: plano slate un pelín bajo la cuadrícula para que no se vea "a través".
        function addFloor(l, w) {
            var floor = new THREE.Mesh(
                new THREE.PlaneGeometry(l, w),
                new THREE.MeshStandardMaterial({ color: COLOR.floor, roughness: 1, metalness: 0 })
            );
            floor.rotation.x = -Math.PI / 2;
            floor.position.set(l / 2, -0.01, w / 2);
            floor.receiveShadow = true;
            viewer.add(floor);
            extras.push(floor);
        }

        // Construye la escena a partir de un plan { vehicle, boxes }.
        function setPlan(plan) {
            clearWorld();
            plan = plan || {};
            var vehicle = plan.vehicle || {};
            var planBoxes = Array.isArray(plan.boxes) ? plan.boxes : [];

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
                edges.position.set(cargoL / 2, cargoH / 2, cargoW / 2);
                viewer.add(edges);
                extras.push(edges);
                cargoGeo.dispose();

                addFloor(cargoL, cargoW);
                var span = Math.max(cargoL, cargoW);
                var grid = new THREE.GridHelper(span, Math.max(2, Math.round(span)), COLOR.cargo, COLOR.grid);
                grid.position.set(cargoL / 2, 0, cargoW / 2);
                viewer.add(grid);
                extras.push(grid);
            }

            // Cajas dibujables ORDENADAS por orden de carga (1→N): contrato de índices con la vista.
            var drawable = planBoxes.filter(isDrawable).slice().sort(function (a, b) {
                return (a.order || 0) - (b.order || 0);
            });
            drawnBoxes = drawable;
            distinctStops = computeDistinctStops(drawable);

            if (drawable.length > 0) {
                boxes = new core.InstancedBoxes({ count: drawable.length });
                viewer.add(boxes.object3d);
                pickHandle = viewer.addPickable(boxes.mesh, { count: drawable.length });

                for (var i = 0; i < drawable.length; i++) {
                    var b = drawable[i];
                    // Esquina mínima (x largo, y ancho, z alto) → centro; escala (l, h, w). Un pelín menos
                    // (0.98) para dejar una fina separación visual entre cajas contiguas.
                    var sl = b.l * 0.98, sh = b.h * 0.98, sw = b.w * 0.98;
                    finalCenter[i] = [b.x + b.l / 2, b.z + b.h / 2, b.y + b.w / 2];
                    finalSize[i] = [sl, sh, sw];

                    if (!(cargoL > 0)) {
                        bounds.l = Math.max(bounds.l, b.x + b.l);
                        bounds.w = Math.max(bounds.w, b.y + b.w);
                        bounds.h = Math.max(bounds.h, b.z + b.h);
                    }
                }
            }

            // Ni cajón ni cajas: cuadrícula base para que no sea un vacío negro que parece un error.
            if (!(cargoL > 0) && drawable.length === 0) {
                var baseSize = 6;
                addFloor(baseSize, baseSize);
                var baseGrid = new THREE.GridHelper(baseSize, baseSize, COLOR.cargo, COLOR.grid);
                baseGrid.position.set(baseSize / 2, 0, baseSize / 2);
                viewer.add(baseGrid);
                extras.push(baseGrid);
                bounds = { l: baseSize, w: baseSize, h: 2 };
            }

            sceneBounds = bounds;

            // Nuevo plan → la secuencia arranca "todo cargado" (se ven todas las cajas).
            seq.playing = false;
            seq.step = drawnBoxes.length;
            seq.t = 0;
            writeAllInstances();
            notifySequence();

            frameCamera(bounds);
        }

        // Encuadra la cámara al cajón usando el helper del núcleo (Box3 → frameBox).
        function frameCamera(bounds) {
            var l = bounds.l > 0 ? bounds.l : 4;
            var w = bounds.w > 0 ? bounds.w : 4;
            var h = bounds.h > 0 ? bounds.h : 2;
            var box3 = new THREE.Box3(new THREE.Vector3(0, 0, 0), new THREE.Vector3(l, h, w));
            viewer.frameBox(box3);
        }

        // ---------------------------------------------------------------- colores (SKU | destino)

        // Secuencias de parada presentes (asc) para mapear parada → posición en el degradado de destino.
        function computeDistinctStops(list) {
            var seen = {};
            var out = [];
            for (var i = 0; i < list.length; i++) {
                var s = list[i].stop;
                if (typeof s === 'number' && !seen[s]) { seen[s] = true; out.push(s); }
            }
            out.sort(function (a, b) { return a - b; });
            return out;
        }

        // Color de la caja i: por SKU (default) o por DESTINO (parada real). Si no hay paradas, cae al orden
        // de descarga invertido (proxy LIFO): lo último en cargar es lo primero en bajar.
        function colorFor(i) {
            var b = drawnBoxes[i];
            if (!stopColorsOn) {
                tmpColor.setHSL(hueForSku(b.sku) / 360, 0.62, 0.55);
                return tmpColor;
            }
            if (distinctStops.length > 0 && typeof b.stop === 'number') {
                var idx = distinctStops.indexOf(b.stop);
                var frac = distinctStops.length > 1 ? idx / (distinctStops.length - 1) : 0;
                tmpColor.setHSL((135 + frac * 155) / 360, 0.6, 0.55); // parada 1 verde → última violeta
                return tmpColor;
            }
            // Proxy LIFO por orden de carga invertido.
            var total = drawnBoxes.length;
            var unloadRank = total > 1 ? (total - 1 - i) / (total - 1) : 0;
            tmpColor.setHSL((135 + unloadRank * 155) / 360, 0.6, 0.55);
            return tmpColor;
        }

        // API pública: alterna el coloreado por destino/descarga vs por producto.
        function setStopColors(on) {
            stopColorsOn = !!on;
            writeAllInstances();
        }

        // ---------------------------------------------------------------- secuencia de carga animada

        // Escribe la instancia i con un factor de escala `e` (0..1) y, opcionalmente, una posición de entrada.
        function writeInstance(i, e, enterX) {
            if (!boxes) { return; }
            var c = finalCenter[i], s = finalSize[i];
            var px = enterX == null ? c[0] : enterX;
            boxes.set(i, {
                position: [px, c[1], c[2]],
                size: [s[0] * e, s[1] * e, s[2] * e],
                color: colorFor(i),
            });
        }

        // Pinta TODO el estado actual de la secuencia y lo sube a la GPU.
        function writeAllInstances() {
            if (!boxes) { return; }
            var total = drawnBoxes.length;
            var entering = seq.playing && seq.step < total;
            var count = seq.step + (entering ? 1 : 0);
            if (count > total) { count = total; }
            if (count < 0) { count = 0; }

            for (var i = 0; i < seq.step && i < total; i++) {
                writeInstance(i, 1, null);
            }
            if (entering) {
                var j = seq.step;
                var b = drawnBoxes[j];
                var e = easeOut(seq.t);
                // Entra desde la PUERTA (extremo +X), deslizándose a su X final y creciendo 0→1.
                var startX = sceneBounds.l + b.l * 0.5 + 0.3;
                var px = startX + (finalCenter[j][0] - startX) * e;
                writeInstance(j, e, px);
            }
            boxes.resize(count);
            boxes.commit();
        }

        // Bucle del núcleo: avanza la secuencia de carga si está reproduciéndose.
        function onFrame() {
            if (!seq.playing || !boxes) { return; }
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
            writeAllInstances();
        }

        function notifySequence() {
            onSequence({ step: seq.step, total: drawnBoxes.length, playing: seq.playing });
        }

        function playLoadSequence() {
            if (drawnBoxes.length === 0) { return; }
            if (seq.step >= drawnBoxes.length) { seq.step = 0; seq.t = 0; }
            seq.playing = true;
            lastTs = now();
            notifySequence();
        }

        function pauseLoadSequence() {
            seq.playing = false;
            writeAllInstances();
            notifySequence();
        }

        function setLoadStep(k) {
            var total = drawnBoxes.length;
            var step = Math.round(Number(k) || 0);
            if (step < 0) { step = 0; }
            if (step > total) { step = total; }
            seq.playing = false;
            seq.step = step;
            seq.t = 0;
            writeAllInstances();
            notifySequence();
        }

        function setPlaybackSpeed(x) {
            var s = Number(x);
            if (!isFinite(s) || s <= 0) { s = 1; }
            seq.speed = Math.max(0.1, Math.min(8, s));
        }

        function getBoxCount() {
            return drawnBoxes.length;
        }

        // ---------------------------------------------------------------- avisos de estiba (resaltado 3D)

        function setStowWarnings(indices) {
            clearWarnings();
            if (!boxes) { return; }
            var list = Array.isArray(indices) ? indices : [];
            if (list.length === 0) { return; }
            if (!highlightEdges) { highlightEdges = new THREE.EdgesGeometry(unitBox); }
            for (var n = 0; n < list.length; n++) {
                var idx = list[n];
                if (typeof idx !== 'number' || idx < 0 || idx >= drawnBoxes.length || !finalCenter[idx]) { continue; }
                var mesh = new THREE.LineSegments(
                    highlightEdges,
                    new THREE.LineBasicMaterial({ color: COLOR.warning })
                );
                placeOutline(mesh, idx, 1.03);
                viewer.add(mesh);
                warnMeshes.push(mesh);
            }
        }

        function clearWarnings() {
            for (var i = 0; i < warnMeshes.length; i++) {
                viewer.remove(warnMeshes[i]);
                if (warnMeshes[i].material && typeof warnMeshes[i].material.dispose === 'function') {
                    warnMeshes[i].material.dispose();
                }
            }
            warnMeshes = [];
        }

        // ---------------------------------------------------------------- paletizado (TR-007): losas de tarima

        // Dibuja una losa fina (tarima) bajo cada grupo paletizado. `pallets`: lista en METROS con
        // { x, y, l, w, over_height } (esquina mínima + huella). La tarima en exceso de altura se marca ámbar.
        function setPallets(pallets) {
            clearPallets();
            if (!viewer) { return; }
            var list = Array.isArray(pallets) ? pallets : [];
            var slabH = 0.12; // alto de la tarima (m), bajo el piso de las cajas.
            for (var i = 0; i < list.length; i++) {
                var p = list[i];
                if (!p || !(p.l > 0) || !(p.w > 0)) { continue; }
                var color = p.over_height ? 0xf59e0b : 0xb5835a; // ámbar si excede altura; madera si no.
                var slab = new THREE.Mesh(
                    new THREE.BoxGeometry(p.l * 0.99, slabH, p.w * 0.99),
                    new THREE.MeshStandardMaterial({ color: color, roughness: 0.9, metalness: 0 })
                );
                // Centrada en la huella; apoyada sobre el piso (su mitad sobresale hacia arriba).
                slab.position.set(p.x + p.l / 2, slabH / 2, p.y + p.w / 2);
                viewer.add(slab);
                palletMeshes.push(slab);
            }
        }

        function clearPallets() {
            for (var i = 0; i < palletMeshes.length; i++) {
                viewer.remove(palletMeshes[i]);
                disposeObject(palletMeshes[i]);
            }
            palletMeshes = [];
        }

        // ---------------------------------------------------------------- selección (picking del núcleo)

        // Callback del núcleo al seleccionar: si pegó nuestro InstancedMesh, resalta esa caja y avisa.
        function onPick(hit) {
            if (!hit || !pickHandle || hit.objectId !== pickHandle.objectId) { return; }
            var idx = hit.instanceId;
            if (typeof idx !== 'number' || idx < 0 || idx >= drawnBoxes.length) { return; }
            highlightAt(idx);
            onBoxClick(drawnBoxes[idx]);
        }

        // Posiciona un contorno unitario sobre la caja i con un leve agrandado para que "envuelva" la caja.
        function placeOutline(mesh, i, grow) {
            var c = finalCenter[i], s = finalSize[i];
            mesh.position.set(c[0], c[1], c[2]);
            mesh.scale.set(s[0] * grow, s[1] * grow, s[2] * grow);
        }

        function highlightAt(index) {
            clearHighlight();
            if (!finalCenter[index]) { return; }
            if (!highlightEdges) { highlightEdges = new THREE.EdgesGeometry(unitBox); }
            highlightMesh = new THREE.LineSegments(
                highlightEdges,
                new THREE.LineBasicMaterial({ color: COLOR.highlight })
            );
            placeOutline(highlightMesh, index, 1.04);
            viewer.add(highlightMesh);
        }

        function clearHighlight() {
            if (highlightMesh) {
                viewer.remove(highlightMesh);
                if (highlightMesh.material && typeof highlightMesh.material.dispose === 'function') {
                    highlightMesh.material.dispose();
                }
                highlightMesh = null;
            }
        }

        // ---------------------------------------------------------------- liberación (SPA-safe)

        function dispose() {
            seq.playing = false;
            clearWorld();
            if (highlightEdges) { highlightEdges.dispose(); highlightEdges = null; }
            if (unitBox) { unitBox.dispose(); }
            if (viewer && typeof viewer.dispose === 'function') { viewer.dispose(); }
        }

        setPlan(opts.plan || null);

        return {
            setPlan: setPlan,
            dispose: dispose,
            // Secuencia de carga animada.
            playLoadSequence: playLoadSequence,
            pauseLoadSequence: pauseLoadSequence,
            setLoadStep: setLoadStep,
            setPlaybackSpeed: setPlaybackSpeed,
            getBoxCount: getBoxCount,
            // Color por destino/descarga y avisos de estiba.
            setStopColors: setStopColors,
            setStowWarnings: setStowWarnings,
            // Paletizado (TR-007): losas de tarima bajo los grupos paletizados.
            setPallets: setPallets,
        };
    }

    window.DismacTruck3D = { mount: mount };
})();
