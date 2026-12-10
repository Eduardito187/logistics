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

    // --- A2: modos de color (heatmaps) ---
    // Mezcla lineal de dos colores hex (0..1) sin depender de THREE; devuelve hex. Para las escalas de calor.
    function lerpHex(a, b, t) {
        t = Math.max(0, Math.min(1, t));
        var ar = (a >> 16) & 0xff, ag = (a >> 8) & 0xff, ab = a & 0xff;
        var br = (b >> 16) & 0xff, bg = (b >> 8) & 0xff, bb = b & 0xff;
        var r = Math.round(ar + (br - ar) * t);
        var g = Math.round(ag + (bg - ag) * t);
        var bl = Math.round(ab + (bb - ab) * t);
        return (r << 16) | (g << 8) | bl;
    }

    // Escala para el modo "skus": pocos SKUs distintos = azul claro, muchos = azul intenso.
    function colorForSkus(ratio) {
        return lerpHex(0xdbeafe, 0x1d4ed8, ratio);
    }

    // Color base por tipo de ubicación (modo "none", sin dato de ocupación): tonos slate neutros.
    function baseColorForKind(kind) {
        if (kind === 'cabinet') { return 0x64748b; }
        if (kind === 'shelf') { return 0x475569; }
        return 0x3f4a5a; // rack/estantería
    }

    // A4 — modo "rotation": clase ABC del picking (rotation_class). A = alta rotación (rojo marca), B = media
    // (ámbar), C = baja (verde). Sin clasificar (null) = gris neutro.
    function colorForRotation(cls) {
        if (cls === 'A') { return 0xe2231a; }
        if (cls === 'B') { return 0xf59e0b; }
        if (cls === 'C') { return 0x16a34a; }
        return 0x64748b;
    }

    // A4 — antigüedad del stock (oldest_stock_at, ISO8601) a días respecto de `nowMs`. -1 si no hay fecha válida.
    function binAgeDays(bin, nowMs) {
        var s = bin.oldest_stock_at;
        if (!s) { return -1; }
        var t = Date.parse(s);
        if (isNaN(t)) { return -1; }
        return Math.max(0, (nowMs - t) / 86400000);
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
        // A1 — realismo: tono-mapeo ACES Filmic + exposición para un render menos "plano", y sombras suaves
        // (PCFSoft). Las sombras se congelan tras construir el layout (ver setLayout): la escena es estática y
        // la luz es fija, así que recalcularlas cada frame sería desperdicio. CERO CDN: nada de esto baja assets.
        if (THREE.ACESFilmicToneMapping) { renderer.toneMapping = THREE.ACESFilmicToneMapping; }
        renderer.toneMappingExposure = 1.05;
        renderer.shadowMap.enabled = true;
        if (THREE.PCFSoftShadowMap) { renderer.shadowMap.type = THREE.PCFSoftShadowMap; }
        container.appendChild(renderer.domElement);
        renderer.domElement.style.display = 'block';
        renderer.domElement.style.width = '100%';
        renderer.domElement.style.height = '100%';
        // El contenedor ancla los overlays DOM self-host (etiquetas flotantes y minimapa) en coordenadas
        // absolutas; aseguramos que sea el bloque de referencia sin pisar otro position ya puesto por la vista.
        if (!container.style.position) { container.style.position = 'relative'; }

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

        // Luces (A1): ambiente tenue + luz de hemisferio (gradiente cielo→piso, hace de "environment" PROCEDURAL
        // sin descargar ningún HDRI/textura, respetando CERO CDN) + direccional con sombras suaves. La direccional
        // se reubica y su cámara de sombra se dimensiona al nodo en frameCamera().
        scene.add(new THREE.AmbientLight(0xffffff, 0.35));
        var hemi = new THREE.HemisphereLight(0x9db2d0, 0x0b1220, 0.6);
        scene.add(hemi);
        var dir = new THREE.DirectionalLight(0xffffff, 1.15);
        dir.position.set(1, 2, 1.5);
        dir.castShadow = true;
        dir.shadow.mapSize.set(2048, 2048);
        dir.shadow.bias = -0.0005;
        scene.add(dir);
        scene.add(dir.target); // el target se mueve al centro del nodo en frameCamera().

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
        var cabinetBinIndices = []; // índice en placedBins de cada instancia del cabinetMesh (para recolorear).
        var maxDistinctSkus = 0; // máximo de SKUs distintos entre los bins (normaliza el modo "skus").
        var colorMode = 'occupancy'; // modo de color activo: 'occupancy' | 'skus' | 'none' | 'rotation' | 'aging'.
        var agingNowMs = Date.now(); // "ahora" de referencia para el modo 'aging' (se refija en cada setLayout).
        var agingMaxDays = 0; // antigüedad máxima entre los bins (normaliza la rampa del modo 'aging').

        // A2 — Ruta de picking: polilínea heurística (nearest-neighbor desde la salida del envelope) que recorre
        // los bins CON stock, con un marcador animado que la recorre. Es una AYUDA VISUAL client-side (no es el
        // ruteo real del WMS). routeGroup se preserva en clearWorld (como highlightGroup) y se reconstruye al
        // recargar layout si el toggle está activo.
        var pickingRouteEnabled = false;
        var routeGroup = new THREE.Group();
        worldGroup.add(routeGroup);
        var routeLine = null; // THREE.Line de la polilínea.
        var routeMarker = null; // marcador (cubo) que recorre la ruta.
        var routePoints = []; // vértices de la ruta en orden (Vector3, a baja altura sobre el piso).
        var routeCumLen = []; // longitud acumulada por vértice (para interpolar el marcador por distancia).
        var routeTotalLen = 0; // longitud total de la ruta.
        var routeExit = { x: 0, z: 0 }; // punto de salida (origen del recorrido); se fija en setLayout.

        // A4 — LOD por distancia de cámara: con la vista alejada (todo el CD) se ocultan las cajas de producto y
        // la estructura de rack (lo más pesado), dejando solo las carcasas y los armarios; al acercarse vuelve el
        // detalle. Así un CD con miles de bins se ve fluido. Umbrales relativos al tamaño del nodo (lodRadius).
        var lodEnabled = true;
        var lodRadius = 10;

        // A1 — Etiquetas flotantes (overlay DOM, sin CSS2DRenderer): un POOL fijo de elementos que se reasignan
        // a los bins más cercanos cada pocos frames (LOD por distancia + cupo), proyectando con camera.project().
        var labelsEnabled = true;
        var labelLayer = null; // capa DOM que contiene el pool de etiquetas.
        var labelPool = []; // elementos <div> reutilizables.
        var labelData = []; // por bin dibujado: { anchor: Vector3, head, occ, sku } (texto pre-escapado).
        var LABEL_POOL_SIZE = 48; // tope de etiquetas simultáneas (pocos nodos DOM aunque haya miles de bins).
        var LABEL_MAX_DIST = 30; // distancia de cámara a partir de la cual una etiqueta se oculta (se fija al encuadrar).
        var labelFrame = 0; // contador para refrescar las etiquetas cada N frames (no en cada uno).
        var _proj = new THREE.Vector3();

        // A1 — Minimapa (segunda pasada ortográfica top-down por scissor sobre el MISMO renderer) + overlay DOM
        // con marcador de cámara y brújula; clic en el minimapa reubica la órbita.
        var minimapEnabled = true;
        var orthoCam = null; // cámara ortográfica cenital del minimapa.
        var MM_SIZE = 150; // lado del minimapa en píxeles CSS.
        var MM_MARGIN = 10; // separación al borde del lienzo.
        var minimapHit = null; // overlay DOM (capta clics, dibuja borde + marcador + brújula).
        var camMarkerEl = null; // marcador triangular de la posición/rumbo de la cámara en el minimapa.
        var _mmA = new THREE.Vector3();
        var _mmB = new THREE.Vector3();

        var raycaster = new THREE.Raycaster();
        var pointer = new THREE.Vector2();
        var tmpMatrix = new THREE.Matrix4();
        var tmpColor = new THREE.Color();

        // Escapa texto para el HTML de las etiquetas (los datos vienen del servidor; evitamos romper el markup).
        function escapeHtml(v) {
            return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        // --- A2: color de un bin según el modo activo (reutilizado al construir y al cambiar de modo) ---
        function binColorHex(bin) {
            if (colorMode === 'none') { return baseColorForKind(bin.kind); }
            if (colorMode === 'skus') {
                var n = typeof bin.distinct_skus === 'number' ? bin.distinct_skus : 0;
                return colorForSkus(maxDistinctSkus > 0 ? n / maxDistinctSkus : 0);
            }
            if (colorMode === 'rotation') { return colorForRotation(bin.rotation_class); }
            if (colorMode === 'aging') {
                var age = binAgeDays(bin, agingNowMs);
                if (age < 0) { return 0x64748b; } // sin fecha de stock: gris neutro.
                var t = agingMaxDays > 0 ? age / agingMaxDays : 0;
                return lerpHex(0xfee2e2, 0x7f1d1d, t); // reciente = rojo claro, viejo = rojo oscuro.
            }
            return colorForRatio(occupancyRatio(bin)); // 'occupancy' (por defecto)
        }

        // Repinta las carcasas de los bins (y los armarios, que SON su propio bin) con el modo de color vigente.
        // Reutiliza setColorAt sobre los InstancedMesh existentes: NO crea geometría ni mallas nuevas.
        function applyColors() {
            if (instanced) {
                for (var i = 0; i < placedBins.length; i++) {
                    tmpColor.setHex(binColorHex(placedBins[i]));
                    instanced.setColorAt(i, tmpColor);
                }
                if (instanced.instanceColor) { instanced.instanceColor.needsUpdate = true; }
            }
            if (cabinetMesh && cabinetMesh.instanceColor) {
                for (var j = 0; j < cabinetBinIndices.length; j++) {
                    tmpColor.setHex(binColorHex(placedBins[cabinetBinIndices[j]]));
                    cabinetMesh.setColorAt(j, tmpColor);
                }
                cabinetMesh.instanceColor.needsUpdate = true;
            }
        }

        // --- A1: etiquetas flotantes (overlay DOM) ---

        // Crea la capa DOM y el pool fijo de etiquetas (una sola vez por montaje).
        function initLabelLayer() {
            labelLayer = document.createElement('div');
            labelLayer.style.cssText = 'position:absolute;inset:0;overflow:hidden;pointer-events:none;z-index:2;';
            container.appendChild(labelLayer);
            for (var i = 0; i < LABEL_POOL_SIZE; i++) {
                var el = document.createElement('div');
                el.style.cssText = 'position:absolute;left:0;top:0;transform:translate(-50%,-110%);display:none;'
                    + 'white-space:nowrap;pointer-events:none;background:rgba(15,23,42,.82);color:#e5e7eb;'
                    + 'border:1px solid rgba(148,163,184,.35);border-radius:.35rem;padding:2px 6px;'
                    + 'font:500 11px/1.25 ui-sans-serif,system-ui,-apple-system,sans-serif;'
                    + 'box-shadow:0 1px 3px rgba(0,0,0,.45);';
                labelLayer.appendChild(el);
                labelPool.push(el);
            }
        }

        // Texto de ocupación de la etiqueta: % si se conoce volumen; si no, unidades ocupadas; si no, "0%".
        function labelOccText(bin) {
            if (typeof bin.used_volume_m3 === 'number' && typeof bin.max_volume_m3 === 'number' && bin.max_volume_m3 > 0) {
                return Math.round(occupancyRatio(bin) * 100) + '%';
            }
            if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) {
                return String(bin.occupied_qty) + ' u';
            }
            return '0%';
        }

        // SKU "top" del bin (mayor qty) como "nombre · SKU" (REGLA DURA: nunca "bulto", siempre nombre+SKU).
        function topSkuText(bin) {
            if (!Array.isArray(bin.contents) || bin.contents.length === 0) { return ''; }
            var best = null;
            for (var i = 0; i < bin.contents.length; i++) {
                var c = bin.contents[i];
                if (!c) { continue; }
                if (!best || (typeof c.qty === 'number' ? c.qty : 0) > (typeof best.qty === 'number' ? best.qty : 0)) { best = c; }
            }
            if (!best) { return ''; }
            var name = best.name || best.sku || '';
            var sku = best.sku || '';
            if (!name && !sku) { return ''; }
            return escapeHtml(name || sku) + (sku ? ' · ' + escapeHtml(sku) : '');
        }

        // Precomputa el ancla (centro superior del bin) y el texto de cada etiqueta a partir de los bins dibujados.
        function buildLabelData() {
            labelData = [];
            for (var i = 0; i < placedBins.length; i++) {
                var b = placedBins[i];
                var dw = typeof b.dim_w === 'number' && b.dim_w > 0 ? b.dim_w : 1;
                var dd = typeof b.dim_d === 'number' && b.dim_d > 0 ? b.dim_d : 1;
                var dh = typeof b.dim_h === 'number' && b.dim_h > 0 ? b.dim_h : 1;
                labelData.push({
                    anchor: new THREE.Vector3(b.pos_x + dw / 2, b.pos_z + dh, b.pos_y + dd / 2),
                    head: escapeHtml(b.code),
                    occ: labelOccText(b),
                    sku: topSkuText(b),
                });
            }
        }

        // Oculta todo el pool (al apagar etiquetas o recargar layout).
        function hideAllLabels() {
            for (var i = 0; i < labelPool.length; i++) {
                if (labelPool[i].style.display !== 'none') { labelPool[i].style.display = 'none'; }
                labelPool[i].dataset.bi = '';
            }
        }

        // Reasigna el pool a los bins visibles más cercanos (LOD por distancia + cupo). Se llama cada N frames.
        function updateLabels() {
            if (!labelsEnabled || !labelLayer || labelData.length === 0) { return; }
            var W = container.clientWidth || 1;
            var H = container.clientHeight || 1;
            var cands = [];
            for (var i = 0; i < labelData.length; i++) {
                var dist = camera.position.distanceTo(labelData[i].anchor);
                if (dist > LABEL_MAX_DIST) { continue; }
                cands.push({ i: i, dist: dist });
            }
            cands.sort(function (a, b) { return a.dist - b.dist; });
            var shown = 0;
            for (var k = 0; k < cands.length && shown < LABEL_POOL_SIZE; k++) {
                var d = labelData[cands[k].i];
                _proj.copy(d.anchor).project(camera);
                if (_proj.z > 1 || _proj.z < -1) { continue; } // detrás de la cámara o fuera del rango de clip
                var sx = (_proj.x * 0.5 + 0.5) * W;
                var sy = (-_proj.y * 0.5 + 0.5) * H;
                if (sx < -40 || sx > W + 40 || sy < -20 || sy > H + 20) { continue; }
                var el = labelPool[shown];
                if (el.dataset.bi !== String(cands[k].i)) {
                    el.dataset.bi = String(cands[k].i);
                    el.innerHTML = '<span style="color:#93c5fd;font-weight:600">' + d.head + '</span> ' + d.occ
                        + (d.sku ? '<br><span style="color:#cbd5e1">' + d.sku + '</span>' : '');
                }
                el.style.left = sx + 'px';
                el.style.top = sy + 'px';
                el.style.display = 'block';
                shown++;
            }
            for (var m = shown; m < LABEL_POOL_SIZE; m++) {
                if (labelPool[m].style.display !== 'none') { labelPool[m].style.display = 'none'; labelPool[m].dataset.bi = ''; }
            }
        }

        // --- A1: minimapa top-down + brújula ---

        // Crea la cámara ortográfica cenital y el overlay DOM (borde, marcador de cámara, brújula "N").
        function initMinimap() {
            orthoCam = new THREE.OrthographicCamera(-1, 1, 1, -1, 0.1, 10000);
            orthoCam.up.set(0, 0, -1); // "arriba" en el minimapa = Norte (−Z); el encuadre lo fija frameCamera().

            minimapHit = document.createElement('div');
            minimapHit.style.cssText = 'position:absolute;right:' + MM_MARGIN + 'px;bottom:' + MM_MARGIN + 'px;'
                + 'width:' + MM_SIZE + 'px;height:' + MM_SIZE + 'px;z-index:3;cursor:crosshair;overflow:hidden;'
                + 'border:1px solid rgba(148,163,184,.5);border-radius:6px;pointer-events:auto;';
            // Brújula estática: el minimapa siempre tiene el Norte arriba (cámara cenital fija).
            var compass = document.createElement('div');
            compass.textContent = 'N';
            compass.style.cssText = 'position:absolute;top:2px;left:50%;transform:translateX(-50%);'
                + 'color:#93c5fd;font:700 10px/1 ui-sans-serif,system-ui,sans-serif;pointer-events:none;';
            minimapHit.appendChild(compass);
            // Marcador de la cámara: triángulo que apunta en el rumbo actual de la vista.
            camMarkerEl = document.createElement('div');
            camMarkerEl.style.cssText = 'position:absolute;left:0;top:0;width:0;height:0;'
                + 'border-left:5px solid transparent;border-right:5px solid transparent;'
                + 'border-bottom:10px solid #e2231a;transform:translate(-50%,-50%);pointer-events:none;';
            minimapHit.appendChild(camMarkerEl);
            container.appendChild(minimapHit);
            minimapHit.addEventListener('click', onMinimapClick);
        }

        // Clic en el minimapa → desproyecta a coordenadas de mundo (X,Z) y reubica la órbita manteniendo el ángulo
        // y la distancia actuales (reencuadra el centro, no teletransporta el ángulo).
        function onMinimapClick(event) {
            if (!minimapEnabled || !orthoCam || !minimapHit) { return; }
            var rect = minimapHit.getBoundingClientRect();
            var nx = ((event.clientX - rect.left) / rect.width) * 2 - 1;
            var ny = -(((event.clientY - rect.top) / rect.height) * 2 - 1);
            _mmA.set(nx, ny, 0).unproject(orthoCam); // en ortho cenital, X/Z del resultado no dependen de la profundidad
            var off = _mmB.copy(camera.position).sub(controls.target);
            controls.target.set(_mmA.x, controls.target.y, _mmA.z);
            camera.position.copy(controls.target).add(off);
            controls.update();
        }

        // Segunda pasada: dibuja la escena desde arriba en una esquina usando scissor sobre el mismo renderer.
        function renderMinimap() {
            if (!minimapEnabled || !orthoCam) { return; }
            var W = container.clientWidth || 1;
            var H = container.clientHeight || 1;
            var x = W - MM_SIZE - MM_MARGIN; // esquina inferior derecha (origen GL = abajo-izquierda).
            var y = MM_MARGIN;
            renderer.setScissorTest(true);
            renderer.setViewport(x, y, MM_SIZE, MM_SIZE);
            renderer.setScissor(x, y, MM_SIZE, MM_SIZE);
            renderer.render(scene, orthoCam); // autoClear (true) limpia solo la región del scissor.
            renderer.setScissorTest(false);
            renderer.setViewport(0, 0, W, H);
            // Marcador DOM: proyecta la posición y el objetivo de la cámara con la MISMA ortho para ubicar y orientar.
            if (camMarkerEl) {
                _mmA.set(camera.position.x, 0, camera.position.z).project(orthoCam);
                _mmB.set(controls.target.x, 0, controls.target.z).project(orthoCam);
                var mx = (_mmA.x * 0.5 + 0.5) * MM_SIZE;
                var my = (-_mmA.y * 0.5 + 0.5) * MM_SIZE;
                var tx = (_mmB.x * 0.5 + 0.5) * MM_SIZE;
                var ty = (-_mmB.y * 0.5 + 0.5) * MM_SIZE;
                var ang = Math.atan2(ty - my, tx - mx) * 180 / Math.PI + 90; // el triángulo apunta "arriba" (−90°).
                camMarkerEl.style.left = mx + 'px';
                camMarkerEl.style.top = my + 'px';
                camMarkerEl.style.transform = 'translate(-50%,-50%) rotate(' + ang + 'deg)';
            }
        }

        // --- A2: ruta de picking (heurística visual client-side) ---

        // ¿El bin tiene stock? (unidades ocupadas o contenido listado). Base para elegir los puntos de la ruta.
        function binHasStock(bin) {
            if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) { return true; }
            return Array.isArray(bin.contents) && bin.contents.length > 0;
        }

        // Centro del bin a baja altura (punto de "paso" del preparador sobre el piso).
        function binRoutePoint(bin) {
            var dw = typeof bin.dim_w === 'number' && bin.dim_w > 0 ? bin.dim_w : 1;
            var dd = typeof bin.dim_d === 'number' && bin.dim_d > 0 ? bin.dim_d : 1;
            return new THREE.Vector3(bin.pos_x + dw / 2, 0.3, bin.pos_y + dd / 2);
        }

        // Libera la polilínea y el marcador de la ruta (geometría/material propios). routeGroup se preserva.
        function clearPickingRoute() {
            for (var i = routeGroup.children.length - 1; i >= 0; i--) {
                var child = routeGroup.children[i];
                routeGroup.remove(child);
                if (child.geometry && typeof child.geometry.dispose === 'function') { child.geometry.dispose(); }
                if (child.material && typeof child.material.dispose === 'function') { child.material.dispose(); }
            }
            routeLine = null;
            routeMarker = null;
            routePoints = [];
            routeCumLen = [];
            routeTotalLen = 0;
        }

        // Construye la ruta: ordena los bins CON stock por cercanía (nearest-neighbor) partiendo de la salida del
        // envelope, dibuja la polilínea y crea el marcador que la recorre. Heurística de ORDEN, no ruteo óptimo.
        function buildPickingRoute() {
            clearPickingRoute();
            if (!pickingRouteEnabled) { return; }

            // Candidatos: bins colocados con stock.
            var pts = [];
            for (var i = 0; i < placedBins.length; i++) {
                if (binHasStock(placedBins[i])) { pts.push(binRoutePoint(placedBins[i])); }
            }
            if (pts.length === 0) { return; }

            // Nearest-neighbor desde la salida (exit_x/exit_y) o, si no hay, desde el primer punto.
            var start = new THREE.Vector3(routeExit.x, 0.3, routeExit.z);
            var remaining = pts.slice();
            var ordered = [start];
            var cursor = start;
            while (remaining.length > 0) {
                var bestIdx = 0;
                var bestD = Infinity;
                for (var r = 0; r < remaining.length; r++) {
                    var dd2 = cursor.distanceToSquared(remaining[r]);
                    if (dd2 < bestD) { bestD = dd2; bestIdx = r; }
                }
                cursor = remaining.splice(bestIdx, 1)[0];
                ordered.push(cursor);
            }
            routePoints = ordered;

            // Longitudes acumuladas (para mover el marcador a velocidad constante por distancia).
            routeCumLen = [0];
            routeTotalLen = 0;
            for (var p = 1; p < ordered.length; p++) {
                routeTotalLen += ordered[p].distanceTo(ordered[p - 1]);
                routeCumLen.push(routeTotalLen);
            }

            // Polilínea (línea celeste brillante, coherente con el color de resaltado).
            var geo = new THREE.BufferGeometry().setFromPoints(ordered);
            routeLine = new THREE.Line(geo, new THREE.LineBasicMaterial({ color: COLOR.highlight }));
            routeGroup.add(routeLine);

            // Marcador: cubo pequeño que recorre la ruta (geometría propia; se libera en clearPickingRoute).
            var markerGeo = new THREE.BoxGeometry(0.4, 0.4, 0.4);
            routeMarker = new THREE.Mesh(markerGeo, new THREE.MeshStandardMaterial({
                color: 0xfacc15, emissive: 0xca8a04, emissiveIntensity: 0.5, roughness: 0.4, metalness: 0.1,
            }));
            routeMarker.position.copy(ordered[0]);
            routeGroup.add(routeMarker);
        }

        // Avanza el marcador a lo largo de la polilínea (llamado por frame con el tiempo transcurrido).
        function advanceRouteMarker(elapsed) {
            if (!routeMarker || routeTotalLen <= 0 || routePoints.length < 2) { return; }
            var speed = Math.max(1.5, routeTotalLen / 12); // recorrido completo en ~12 s (acotado para rutas cortas).
            var dist = (elapsed * speed) % routeTotalLen;
            // Segmento que contiene `dist` (búsqueda lineal; pocas decenas de puntos).
            var seg = 1;
            while (seg < routeCumLen.length && routeCumLen[seg] < dist) { seg++; }
            if (seg >= routePoints.length) { seg = routePoints.length - 1; }
            var segStart = routeCumLen[seg - 1];
            var segLen = routeCumLen[seg] - segStart;
            var t = segLen > 0 ? (dist - segStart) / segLen : 0;
            routeMarker.position.lerpVectors(routePoints[seg - 1], routePoints[seg], t);
        }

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
            clearPickingRoute(); // libera la polilínea/marcador; routeGroup queda vacío y se preserva abajo.
            // Quita y libera todo salvo los grupos reutilizables (resaltado y ruta de picking), que quedan vacíos.
            for (var i = worldGroup.children.length - 1; i >= 0; i--) {
                var child = worldGroup.children[i];
                if (child === highlightGroup || child === routeGroup) { continue; }
                worldGroup.remove(child);
                disposeObject(child);
            }
            placedBins = [];
            indexByLocation = {};
            cabinetBinIndices = [];
            labelData = [];
            hideAllLabels();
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
            floor.receiveShadow = true; // A1: el piso recibe las sombras de racks/cajas/armarios.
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
            // Máximo de SKUs distintos y antigüedad máxima entre los bins colocados: normalizan los heatmaps de
            // los modos "skus" y "aging". `agingNowMs` se refija a "ahora" en cada recarga de layout.
            maxDistinctSkus = 0;
            agingNowMs = Date.now();
            agingMaxDays = 0;
            for (var mi = 0; mi < placed.length; mi++) {
                var ds = placed[mi].distinct_skus;
                if (typeof ds === 'number' && ds > maxDistinctSkus) { maxDistinctSkus = ds; }
                var ag = binAgeDays(placed[mi], agingNowMs);
                if (ag > agingMaxDays) { agingMaxDays = ag; }
            }
            // Punto de salida (origen de la ruta de picking): la salida del envelope si está; si no, la esquina (0,0).
            routeExit = (env && typeof env.exit_x === 'number' && typeof env.exit_y === 'number')
                ? { x: env.exit_x, z: env.exit_y }
                : { x: 0, z: 0 };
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
                    tmpColor.setHex(binColorHex(b)); // A2: color según el modo activo (ocupación/skus/base).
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
                        cabinetColors.push(binColorHex(b)); // A2: mismo criterio de color que las carcasas.
                        cabinetBinIndices.push(i); // mapea esta instancia de armario a su bin para recolorear.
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

                // A1 — sombras: la estructura, las cajas y los armarios proyectan y reciben sombra (la carcasa
                // translúcida NO proyecta: haría una sombra "sólida" falsa del bin vacío).
                rackMesh = buildInstancedFromParts(rackMaterial, rackParts, null);
                if (rackMesh) { rackMesh.castShadow = true; rackMesh.receiveShadow = true; worldGroup.add(rackMesh); }
                productMesh = buildInstancedFromParts(productMaterial, boxParts, boxColors);
                if (productMesh) { productMesh.castShadow = true; productMesh.receiveShadow = true; worldGroup.add(productMesh); }
                cabinetMesh = buildInstancedFromParts(cabinetMaterial, cabinetParts, cabinetColors);
                if (cabinetMesh) { cabinetMesh.castShadow = true; cabinetMesh.receiveShadow = true; worldGroup.add(cabinetMesh); }
            }

            // A1 — etiquetas: precomputa anclas/texto y oculta el pool (se reasigna en el bucle de render).
            buildLabelData();
            hideAllLabels();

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
            // A2 — reconstruye la ruta de picking con el layout nuevo si el toggle está activo (routeExit ya fijo).
            buildPickingRoute();
            // A1 — sombras congeladas: la escena es estática y la luz fija, así que se recalcula el shadow map UNA
            // vez tras construir (frameCamera ya reubicó la luz) y se apaga el auto-update (ahorro por frame).
            renderer.shadowMap.needsUpdate = true;
            renderer.shadowMap.autoUpdate = false;
        }

        // Encuadra la cámara para ver toda la envolvente/bins.
        function frameCamera(bounds) {
            var w = bounds.w > 0 ? bounds.w : 10;
            var d = bounds.d > 0 ? bounds.d : 10;
            var h = bounds.h > 0 ? bounds.h : 5;
            var cx = w / 2, cy = h / 2, cz = d / 2;
            var radius = Math.max(w, d, h);
            lodRadius = radius; // A4: base para los umbrales de LOD por distancia de cámara.
            controls.target.set(cx, cy, cz);
            // Topes de zoom relativos al tamaño del nodo: ni meterse dentro de una caja ni alejarse al vacío.
            controls.minDistance = Math.max(0.5, radius * 0.25);
            controls.maxDistance = radius * 6;
            camera.position.set(cx + radius * 1.1, cy + radius * 1.2, cz + radius * 1.4);
            camera.near = Math.max(0.1, radius / 1000);
            camera.far = radius * 50;
            camera.updateProjectionMatrix();

            // A1 — luz direccional: se reubica relativa al nodo y su cámara de sombra se dimensiona para cubrirlo.
            dir.position.set(cx + radius * 0.6, cy + radius * 1.6, cz + radius * 0.4);
            dir.target.position.set(cx, 0, cz);
            dir.target.updateMatrixWorld();
            if (dir.shadow && dir.shadow.camera) {
                var s = radius * 1.25;
                var sc = dir.shadow.camera;
                sc.left = -s; sc.right = s; sc.top = s; sc.bottom = -s;
                sc.near = 0.5; sc.far = radius * 5;
                sc.updateProjectionMatrix();
            }

            // A1 — minimapa: cámara ortográfica cenital centrada en el nodo, encuadrada a su mayor lado.
            if (orthoCam) {
                var halfMM = Math.max(w, d) / 2 * 1.08;
                orthoCam.left = -halfMM; orthoCam.right = halfMM;
                orthoCam.top = halfMM; orthoCam.bottom = -halfMM;
                orthoCam.near = 0.1; orthoCam.far = h + radius * 4;
                orthoCam.position.set(cx, h + radius * 1.5, cz);
                orthoCam.lookAt(cx, 0, cz);
                orthoCam.updateProjectionMatrix();
            }

            // A1 — etiquetas: la distancia de ocultado escala con el tamaño del nodo (cerca se ven, lejos no).
            LABEL_MAX_DIST = Math.max(15, radius * 2.5);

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

            // A4 — LOD por distancia: con la cámara lejos se ocultan las cajas de producto y la estructura de
            // rack (los InstancedMesh más pesados), dejando carcasas y armarios; al acercarse vuelve el detalle.
            // Presupuesto de draw calls: lejos ≈ carcasas(1) + armarios(1) ≈ 2 para miles de bins; cerca suma
            // rack(1) + cajas(1). El resto (envolvente, piso, grilla, salida, ruta, resaltados) son pocos fijos.
            if (lodEnabled) {
                var camDist = camera.position.distanceTo(controls.target);
                if (productMesh) { productMesh.visible = camDist < lodRadius * 1.8; }
                if (rackMesh) { rackMesh.visible = camDist < lodRadius * 3.0; }
            }

            // A2 — marcador de la ruta de picking recorriéndola.
            if (pickingRouteEnabled) { advanceRouteMarker(t); }

            renderer.render(scene, camera);
            // A1 — minimapa: segunda pasada en la esquina (tras la principal, antes de refrescar overlays DOM).
            renderMinimap();
            // A1 — etiquetas: se reasignan cada ~6 frames (no en cada uno) para no gastar en proyección+DOM.
            if (labelsEnabled) {
                labelFrame = (labelFrame + 1) % 6;
                if (labelFrame === 0) { updateLabels(); }
            }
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
            // A1 — libera los overlays DOM (etiquetas y minimapa) para no dejar nodos colgando tras navegar (SPA).
            if (minimapHit) {
                minimapHit.removeEventListener('click', onMinimapClick);
                if (minimapHit.parentNode === container) { container.removeChild(minimapHit); }
                minimapHit = null;
                camMarkerEl = null;
            }
            if (labelLayer) {
                if (labelLayer.parentNode === container) { container.removeChild(labelLayer); }
                labelLayer = null;
                labelPool = [];
            }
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

        // --- API pública nueva (A1/A2): aditiva, no altera las firmas existentes ---

        // Enciende/apaga las etiquetas flotantes. Al apagar, oculta el pool; al encender, el bucle las repinta.
        function setLabels(on) {
            labelsEnabled = !!on;
            if (!labelsEnabled) { hideAllLabels(); }
            else { updateLabels(); }
        }

        // Enciende/apaga el minimapa (pasada de render + overlay DOM).
        function setMinimap(on) {
            minimapEnabled = !!on;
            if (minimapHit) { minimapHit.style.display = minimapEnabled ? 'block' : 'none'; }
            if (!minimapEnabled) { renderer.setViewport(0, 0, container.clientWidth || 1, container.clientHeight || 1); }
        }

        // Cambia el modo de color del heatmap ('occupancy' | 'skus' | 'none' | 'rotation' | 'aging') y recolorea
        // in situ reutilizando setColorAt sobre los InstancedMesh existentes (NO crea geometría ni mallas nuevas).
        function setColorMode(mode) {
            if (['occupancy', 'skus', 'none', 'rotation', 'aging'].indexOf(mode) === -1) { return; }
            colorMode = mode;
            applyColors();
        }

        // A2 — enciende/apaga la ruta de picking (polilínea + marcador animado). La (re)construye desde el layout
        // vigente; al apagar, la libera.
        function setPickingRoute(on) {
            pickingRouteEnabled = !!on;
            buildPickingRoute();
        }

        // A4 — exporta la vista 3D a PNG y dispara la descarga. Renderiza una vez justo antes de leer el lienzo
        // (así toDataURL devuelve la imagen sin necesitar preserveDrawingBuffer, que penaliza cada frame).
        function snapshot() {
            try {
                var w = container.clientWidth || 1;
                var h = container.clientHeight || 1;
                renderer.setViewport(0, 0, w, h);
                renderer.render(scene, camera);
                var url = renderer.domElement.toDataURL('image/png');
                var a = document.createElement('a');
                a.href = url;
                a.download = 'warehouse-3d-' + new Date().toISOString().replace(/[:.]/g, '-') + '.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            } catch (e) {
                // Un fallo de exportación (p. ej. lienzo "tainted") no debe romper el visor.
            }
        }

        // Overlays DOM self-host (antes del primer layout, para que clearWorld pueda ocultar etiquetas).
        initLabelLayer();
        initMinimap();

        // Primer layout + arranque.
        resize();
        setLayout(opts.layout || null);
        animate();

        return {
            setLayout: setLayout,
            highlight: highlight,
            clearHighlight: clearHighlight,
            dispose: dispose,
            setLabels: setLabels,
            setMinimap: setMinimap,
            setColorMode: setColorMode,
            setPickingRoute: setPickingRoute,
            snapshot: snapshot,
        };
    }

    window.DismacWarehouse3D = { mount: mount };
})();
