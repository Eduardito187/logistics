/**
 * Gemelo 3D del almacén — capa de DOMINIO sobre el NÚCLEO 3D reutilizable (Ola 1 del roadmap 3D, GW-002/005/
 * 006/012/013/017). Script CLÁSICO global (no ESM): la vista importa dinámicamente el módulo self-host
 * `js/three-core/dismac-three-core.js` (que a su vez resuelve `three` y `three/addons/controls/OrbitControls.js`
 * por el importmap SELF-HOST, CERO CDN) y le PASA el núcleo a `window.DismacWarehouse3D.mount({ core, ... })`.
 *
 * Qué aporta el núcleo (NO lo reimplementamos aquí): escena, cámara, luces, bucle de render, resize, dispose
 * ESTRICTO, GPU picking (`addPickable`/`pickAt`) y perfil adaptativo de calidad. Qué aporta ESTE archivo (el
 * dominio): la geometría del almacén (envolvente, piso, racks, cajas de producto, armarios) con `InstancedBoxes`
 * del núcleo; la CAPA DE COLOR por métrica viva (ocupación, variedad de SKU, rotación ABC, antigüedad, reservas,
 * sobre-capacidad, discrepancia, sin-barcode) con su leyenda; el BUSCADOR que vuela la cámara al match (SKU/bin,
 * FEFO); la animación de ruta de picking; el minimapa + brújula + barra de escala (metros); y el DIFF de
 * time-travel (qué entró/salió entre dos instantes). Sin WebGL cae a un FALLBACK 2D (lista de bins), nunca a una
 * pantalla en blanco (QA-001).
 *
 * Mapeo de ejes: el almacén es X = ancho (pos_x), Z = profundidad (pos_y), Y = alto (pos_z, vertical en
 * Three.js). pos_* es la esquina mínima del bin; la caja se centra sobre ella. GOTCHA de unidades: el almacén va
 * en METROS; las dimensiones del producto (contents) vienen en CENTÍMETROS y se dividen por 100.
 */
(function () {
    'use strict';

    // Paleta de ocupación (coherente con la leyenda de la vista) + estado accesible de la skill dataviz.
    var COLOR = {
        empty: 0x16a34a, // verde: disponible
        partial: 0xf59e0b, // ámbar: parcialmente ocupado
        full: 0xe2231a, // rojo (marca Dismac): lleno
        highlight: 0x38bdf8, // celeste: bin resaltado por búsqueda
        envelope: 0x94a3b8, // gris azulado: líneas de la envolvente
        exit: 0x2563eb, // azul: punto de salida
        rack: 0x5b6472, // gris acero: estructura del rack
        floor: 0x0f172a, // slate oscuro: piso OPACO
    };

    // Paleta de ESTADO fija de la skill dataviz (daltonismo-safe; nunca se tematiza; el significado va SIEMPRE
    // con etiqueta de texto, no solo por color). Se usa en los modos de color por salud (GW-002/002b).
    var STATUS = {
        good: 0x0aac23, // verde
        warning: 0xfbb315, // ámbar
        serious: 0xf18a59, // naranja
        critical: 0xdc3c3d, // rojo
        info: 0x257de0, // azul categórico (slot 1): "tiene reservas"
        neutral: 0x64748b, // gris: sin señal
    };

    // Tonos "cartón" para las cajas de producto: uno por SKU (hash) para distinguir productos sin inventar datos.
    var PRODUCT_PALETTE = [0xd4a373, 0xcd9777, 0xb5835a, 0xdbc1a4, 0xc08552, 0xe0b088, 0xbe8a5f, 0xd8b58c];

    var PER_SKU_CAP = 24; // cajas por SKU dentro de un bin (acota el render con miles de bins)
    var BIN_INSET = 0.04; // margen interno del bin (metros)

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

    function dimOf(bin, key) {
        var v = bin[key];
        return typeof v === 'number' && v > 0 ? v : 1;
    }

    // Fracción de ocupación de un bin (0..1). Usa volumen si se conoce; si no, señal binaria por unidades.
    function occupancyRatio(bin) {
        var used = bin.used_volume_m3;
        var max = bin.max_volume_m3;
        if (typeof used === 'number' && typeof max === 'number' && max > 0) {
            return Math.max(0, Math.min(1, used / max));
        }
        if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) { return 0.5; }
        return 0;
    }

    function colorForRatio(ratio) {
        if (ratio <= 0) { return COLOR.empty; }
        if (ratio >= 0.85) { return COLOR.full; }
        return COLOR.partial;
    }

    // Mezcla lineal de dos colores hex (0..1); para las escalas de calor secuenciales.
    function lerpHex(a, b, t) {
        t = Math.max(0, Math.min(1, t));
        var ar = (a >> 16) & 0xff, ag = (a >> 8) & 0xff, ab = a & 0xff;
        var br = (b >> 16) & 0xff, bg = (b >> 8) & 0xff, bb = b & 0xff;
        var r = Math.round(ar + (br - ar) * t);
        var g = Math.round(ag + (bg - ag) * t);
        var bl = Math.round(ab + (bb - ab) * t);
        return (r << 16) | (g << 8) | bl;
    }

    // Rampa azul secuencial de la skill dataviz (claro=pocos → oscuro=muchos) para el modo "skus".
    function colorForSkus(ratio) {
        return lerpHex(0xcce3fd, 0x0e3d7e, ratio);
    }

    function baseColorForKind(kind) {
        if (kind === 'cabinet') { return 0x64748b; }
        if (kind === 'shelf') { return 0x475569; }
        return 0x3f4a5a;
    }

    // Clase ABC de rotación: A alta (crítico), B media (ámbar), C baja (verde), sin clasificar = gris.
    function colorForRotation(cls) {
        if (cls === 'A') { return STATUS.critical; }
        if (cls === 'B') { return STATUS.warning; }
        if (cls === 'C') { return STATUS.good; }
        return STATUS.neutral;
    }

    function binAgeDays(bin, nowMs) {
        var s = bin.oldest_stock_at;
        if (!s) { return -1; }
        var t = Date.parse(s);
        if (isNaN(t)) { return -1; }
        return Math.max(0, (nowMs - t) / 86400000);
    }

    function isPlaced(bin) {
        return typeof bin.pos_x === 'number' && typeof bin.pos_y === 'number' && typeof bin.pos_z === 'number';
    }

    function hexToCss(h) {
        return '#' + ('000000' + (h >>> 0).toString(16)).slice(-6);
    }

    function escapeHtml(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // ───────────────────────────────────────────────────────────────────────────────────────────────────────
    // FALLBACK 2D universal (QA-001): sin WebGL dibujamos un PLANO CENITAL con Canvas 2D (soportado por TODOS los
    // navegadores, incl. antiguos). Colorea cada bin por ocupación, es clickeable y resalta por SKU, igual que el
    // 3D. Si ni Canvas 2D existe (navegador prehistórico), cae a una lista de texto. API idéntica a la del visor
    // 3D para que la vista llame los mismos métodos sin romperse.
    // ───────────────────────────────────────────────────────────────────────────────────────────────────────
    var FALLBACK_COLORS = { empty: '#334155', partial: '#f59e0b', full: '#22c55e', stroke: '#0b1220', highlight: '#38bdf8' };

    function mountFallback(container, opts) {
        opts = opts || {};
        var onBinClick = typeof opts.onBinClick === 'function' ? opts.onBinClick : function () {};
        var currentLayout = null;
        var highlighted = {}; // location_id -> true
        var box = document.createElement('div');
        box.style.cssText = 'position:absolute;inset:0;display:flex;flex-direction:column;background:#0b1220;'
            + 'color:#e5e7eb;font:12px/1.4 ui-sans-serif,system-ui,sans-serif;';
        container.appendChild(box);

        // Aviso (no bloquea: el plano 2D es plenamente usable).
        var banner = document.createElement('div');
        banner.style.cssText = 'flex:0 0 auto;padding:.45rem .75rem;color:#fbbf24;border-bottom:1px solid rgba(148,163,184,.15)';
        banner.textContent = opts.noWebglText || '3D is not available on this device. Showing a 2D top-down plan.';
        box.appendChild(banner);

        var canvas = document.createElement('canvas');
        var ctx = (canvas.getContext) ? canvas.getContext('2d') : null;

        // Camino sin Canvas 2D (navegador prehistórico): lista de texto.
        if (!ctx) {
            var list = document.createElement('div');
            list.style.cssText = 'flex:1 1 auto;overflow:auto;padding:.5rem .75rem';
            box.appendChild(list);
            renderList(opts.layout || null, list);
            return fallbackApi(box, container, function (layout) { currentLayout = layout; renderList(layout, list); });
        }

        canvas.style.cssText = 'flex:1 1 auto;display:block;width:100%;height:100%;cursor:pointer';
        box.appendChild(canvas);

        // Leyenda de ocupación.
        var legend = document.createElement('div');
        legend.style.cssText = 'flex:0 0 auto;display:flex;gap:1rem;padding:.4rem .75rem;border-top:1px solid rgba(148,163,184,.15);color:#94a3b8';
        legend.innerHTML = swatch(FALLBACK_COLORS.empty, 'empty') + swatch(FALLBACK_COLORS.partial, 'partial') + swatch(FALLBACK_COLORS.full, 'full');
        box.appendChild(legend);

        var tf = null; // transform mundo->canvas de la última pintura (para el hit-test del click)

        function worldBounds(layout) {
            var env = layout && layout.envelope;
            if (env && env.width > 0 && env.depth > 0) { return { w: env.width, d: env.depth, exitX: env.exit_x, exitY: env.exit_y }; }
            // Sin envolvente: encuadre por la extensión de los bins.
            var bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            var maxX = 1, maxY = 1;
            for (var i = 0; i < bins.length; i++) {
                var b = bins[i];
                if (typeof b.pos_x === 'number') { maxX = Math.max(maxX, b.pos_x + dimOf(b, 'dim_w')); }
                if (typeof b.pos_y === 'number') { maxY = Math.max(maxY, b.pos_y + dimOf(b, 'dim_d')); }
            }
            return { w: maxX, d: maxY, exitX: null, exitY: null };
        }

        function fillFor(bin) {
            var r = occupancyRatio(bin);
            if (r <= 0) { return FALLBACK_COLORS.empty; }
            if (r >= 0.85) { return FALLBACK_COLORS.full; }
            return FALLBACK_COLORS.partial;
        }

        function draw() {
            var dpr = window.devicePixelRatio || 1;
            var cw = canvas.clientWidth || container.clientWidth || 300;
            var ch = canvas.clientHeight || 200;
            canvas.width = Math.max(1, Math.floor(cw * dpr));
            canvas.height = Math.max(1, Math.floor(ch * dpr));
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, cw, ch);
            ctx.fillStyle = '#0b1220';
            ctx.fillRect(0, 0, cw, ch);

            var wb = worldBounds(currentLayout);
            var pad = 16;
            var scale = Math.min((cw - 2 * pad) / wb.w, (ch - 2 * pad) / wb.d);
            if (!isFinite(scale) || scale <= 0) { scale = 1; }
            var offX = (cw - wb.w * scale) / 2;
            var offY = (ch - wb.d * scale) / 2;
            tf = { scale: scale, offX: offX, offY: offY };

            // Envolvente.
            ctx.strokeStyle = '#475569';
            ctx.lineWidth = 1;
            ctx.strokeRect(offX, offY, wb.w * scale, wb.d * scale);

            var bins = (currentLayout && Array.isArray(currentLayout.bins)) ? currentLayout.bins : [];
            for (var i = 0; i < bins.length; i++) {
                var b = bins[i];
                if (typeof b.pos_x !== 'number' || typeof b.pos_y !== 'number') { continue; }
                var x = offX + b.pos_x * scale;
                var y = offY + b.pos_y * scale;
                var w = Math.max(1, dimOf(b, 'dim_w') * scale);
                var h = Math.max(1, dimOf(b, 'dim_d') * scale);
                ctx.fillStyle = fillFor(b);
                ctx.fillRect(x, y, w, h);
                var isHi = b.location_id && highlighted[b.location_id];
                ctx.strokeStyle = isHi ? FALLBACK_COLORS.highlight : FALLBACK_COLORS.stroke;
                ctx.lineWidth = isHi ? 2 : 0.5;
                ctx.strokeRect(x, y, w, h);
            }

            // Punto de salida.
            if (typeof wb.exitX === 'number' && typeof wb.exitY === 'number') {
                ctx.fillStyle = '#ef4444';
                ctx.beginPath();
                ctx.arc(offX + wb.exitX * scale, offY + wb.exitY * scale, 4, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        function render(layout) { currentLayout = layout; draw(); }

        function binAt(cx, cy) {
            if (!tf || !currentLayout) { return null; }
            var wx = (cx - tf.offX) / tf.scale;
            var wy = (cy - tf.offY) / tf.scale;
            var bins = Array.isArray(currentLayout.bins) ? currentLayout.bins : [];
            for (var i = 0; i < bins.length; i++) {
                var b = bins[i];
                if (typeof b.pos_x !== 'number' || typeof b.pos_y !== 'number') { continue; }
                if (wx >= b.pos_x && wx <= b.pos_x + dimOf(b, 'dim_w') && wy >= b.pos_y && wy <= b.pos_y + dimOf(b, 'dim_d')) { return b; }
            }
            return null;
        }

        function onClick(ev) {
            var rect = canvas.getBoundingClientRect();
            var b = binAt(ev.clientX - rect.left, ev.clientY - rect.top);
            if (b) { onBinClick(b); }
        }
        canvas.addEventListener('click', onClick);

        var onResize = function () { draw(); };
        var ro = null;
        if (typeof ResizeObserver !== 'undefined') { ro = new ResizeObserver(onResize); ro.observe(container); }
        else { window.addEventListener('resize', onResize); }

        render(opts.layout || null);

        function highlight(ids) {
            highlighted = {};
            var arr = Array.isArray(ids) ? ids : (ids != null ? [ids] : []);
            for (var i = 0; i < arr.length; i++) {
                var v = arr[i];
                var id = (v && typeof v === 'object') ? (v.location_id || v.id) : v;
                if (id) { highlighted[id] = true; }
            }
            draw();
        }
        function clearHighlight() { highlighted = {}; draw(); }

        var api = fallbackApi(box, container, render);
        api.highlight = highlight;
        api.clearHighlight = clearHighlight;
        api.setColorMode = function () { draw(); }; // en 2D solo hay ocupación; re-pinta sin romper
        api.dispose = function () {
            canvas.removeEventListener('click', onClick);
            if (ro) { ro.disconnect(); } else { window.removeEventListener('resize', onResize); }
            if (box.parentNode === container) { container.removeChild(box); }
        };
        return api;
    }

    // Lista de texto (camino sin Canvas 2D) — contenido legible de los bins.
    function renderList(layout, el) {
        var bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
        var rows = bins.map(function (b) {
            var occ = typeof b.occupied_qty === 'number' ? (b.occupied_qty + ' u') : '0';
            return '<li style="padding:2px 0;border-bottom:1px solid rgba(148,163,184,.15)">'
                + escapeHtml(b.code) + ' <span style="color:#94a3b8">· ' + escapeHtml(b.path_label || '') + '</span>'
                + ' <span style="color:#cbd5e1">· ' + occ + '</span></li>';
        }).join('');
        el.innerHTML = '<ul style="list-style:none;margin:0;padding:0">' + rows + '</ul>';
    }

    // Swatch de la leyenda de ocupación.
    function swatch(color, label) {
        return '<span style="display:inline-flex;align-items:center;gap:.35rem">'
            + '<span style="width:12px;height:12px;border-radius:2px;background:' + color + '"></span>' + escapeHtml(label) + '</span>';
    }

    // API común del fallback (métodos no-op + los que el renderer sobrescribe). Idéntica a la del visor 3D.
    function fallbackApi(box, container, setLayout) {
        var noop = function () {};
        return {
            setLayout: setLayout, highlight: noop, clearHighlight: noop, flyTo: noop, showDiff: noop,
            clearDiff: noop, applyMetrics: noop, setLabels: noop, setMinimap: noop, setColorMode: noop,
            setPickingRoute: noop, snapshot: noop,
            getLevelCount: function () { return 1; }, setVisibleLevels: noop, setExplode: noop,
            applyView: noop, startTour: noop, stopTour: noop, getCameraState: function () { return null; },
            setCameraState: noop, setMeasureMode: noop, clearMeasure: noop, setClip: noop, setAnnotations: noop,
            // Sin contexto 3D los submódulos del visor (ops/avatares/1ª persona/glTF) no se montan.
            getContext: function () { return null; },
            dispose: function () { if (box.parentNode === container) { container.removeChild(box); } },
        };
    }

    // ───────────────────────────────────────────────────────────────────────────────────────────────────────
    function mount(opts) {
        opts = opts || {};
        var core = opts.core;
        var container = opts.container;
        // Sin contenedor no hay dónde pintar: único caso que devuelve null (la vista lo maneja sin romper).
        if (!container) { return null; }
        // DEFENSIVO (nunca bloquear): si el núcleo 3D no está disponible (módulo no cargó, sin createViewer),
        // caemos a la vista 2D de datos en vez de null. Así el consumidor nunca llama métodos sobre null.
        if (!core || typeof core.createViewer !== 'function') {
            if (typeof console !== 'undefined' && console.warn) { console.warn('[dismac][gemelo-3d] núcleo 3D no disponible; vista 2D.'); }
            return mountFallback(container, opts);
        }
        var onBinClick = typeof opts.onBinClick === 'function' ? opts.onBinClick : function () {};

        if (typeof core.supportsWebGL === 'function' && !core.supportsWebGL()) {
            return mountFallback(container, opts);
        }

        var viewer = core.createViewer(container, {
            background: 0x0b1220,
            quality: 'auto',
            onPick: handlePick,
            onFrame: handleFrame,
        });
        if (!viewer.supported) {
            if (typeof viewer.dispose === 'function') { viewer.dispose(); }
            return mountFallback(container, opts);
        }

        var THREE = viewer.THREE;
        var InstancedBoxes = core.InstancedBoxes;

        // Cámara acotada: NO mirar el almacén desde abajo (como la base de una casa). Solo de frente y desde
        // arriba. El núcleo no fija estos límites; los pone cada visor. (Se perdía al faltar aquí.)
        if (viewer.controls) {
            viewer.controls.maxPolarAngle = Math.PI * 0.495; // casi 90°: nunca por debajo del piso
            viewer.controls.minPolarAngle = 0.05;            // casi cenital, sin llegar al polo exacto
            viewer.controls.screenSpacePanning = false;
        }

        // Geometría unitaria (para los wireframes de resaltado) y materiales del dominio (compartidos; se liberan
        // una vez en dispose). El material del bin es una CARCASA translúcida que deja ver el rack/las cajas.
        var unitBox = new THREE.BoxGeometry(1, 1, 1);
        var binMaterial = new THREE.MeshStandardMaterial({ roughness: 0.7, metalness: 0, transparent: true, opacity: 0.2, depthWrite: false });
        var rackMaterial = new THREE.MeshStandardMaterial({ roughness: 0.5, metalness: 0.6 });
        var productMaterial = new THREE.MeshStandardMaterial({ roughness: 0.85, metalness: 0 });
        var cabinetMaterial = new THREE.MeshStandardMaterial({ roughness: 0.6, metalness: 0.1 });

        // GW-010 (plano de corte): habilita el clipping local del renderer; los materiales del dominio reciben el
        // plano solo cuando el corte está activo (setClip). Sin activar, clippingPlanes queda vacío (sin costo).
        viewer.renderer.localClippingEnabled = true;
        var domainMaterials = [binMaterial, rackMaterial, productMaterial, cabinetMaterial];

        // Lotes instanciados del núcleo (uno por tipo; un draw-call cada uno). Se recrean en cada setLayout.
        var binBoxes = null; // carcasas translúcidas de los bins (el blanco del picking)
        var rackBoxes = null; // estructura de rack
        var productBoxes = null; // cajas de producto
        var cabinetBoxes = null; // armarios opacos
        var binPickHandle = null;
        var binPickBase = -1;

        var placedBins = [];
        var indexByLocation = {};
        var cabinetBinIndices = [];
        var metricsByLocation = {}; // GW-002: flags de salud por location_id (fusionados desde el servidor)

        var colorMode = 'occupancy';
        var maxDistinctSkus = 0;
        var agingNowMs = Date.now();
        var agingMaxDays = 0;

        // Grupos reutilizables dentro del mundo del visor.
        var staticGroup = new THREE.Group(); // envolvente, piso, grilla, salida
        var markGroup = new THREE.Group(); // wireframes de resaltado/diff (pulso)
        var routeGroup = new THREE.Group(); // ruta de picking
        var measureGroup = new THREE.Group(); // GW-010: regla (línea + puntos de medición)
        var pinGroup = new THREE.Group(); // GW-011: pins de anotaciones sobre los bins
        viewer.world.add(staticGroup);
        viewer.world.add(markGroup);
        viewer.world.add(routeGroup);
        viewer.world.add(measureGroup);
        viewer.world.add(pinGroup);
        var highlightEdges = null;

        // GW-003 (multi-piso): nivel (índice entero) por bin colocado, paralelo a placedBins; valores Z de cada
        // nivel ordenados; conjunto de niveles visibles (null = todos) y separación "explotada" en metros por
        // nivel (0 = sin explotar). Las partes (rack/producto/armario) guardan su nivel y su Y base para poder
        // recomponer las matrices al mostrar/ocultar/explotar sin reconstruir la escena.
        var binLevels = [];
        var levelZs = [];
        var visibleLevels = null;
        var explodeFactor = 0;
        var rackPartsSaved = [];
        var boxPartsSaved = [];
        var cabinetPartsSaved = [];

        // GW-010: estado de la regla (puntos elegidos) y plano de corte (clipping).
        var measurePoints = [];
        var clipPlane = new THREE.Plane(new THREE.Vector3(0, -1, 0), 1e6); // normal hacia abajo: muestra y < d
        var clipEnabled = false;

        // GW-008: tour de cámara (secuencia de vistas interpoladas) y su estado.
        var tourActive = false;
        var tourSeq = [];
        var tourIndex = 0;
        var tourT = 0;
        var _tourPos = new THREE.Vector3();
        var _tourTarget = new THREE.Vector3();

        // GW-011: anotaciones vigentes (para redibujar los pins al explotar/ocultar niveles).
        var annotations = [];

        // Encuadre/escala.
        var bounds = { w: 10, d: 10, h: 5 };
        var sceneRadius = 10;

        // Ruta de picking (GW-006: ayuda visual client-side; no es el ruteo real del WMS).
        var pickingRouteEnabled = false;
        var routeLine = null;
        var routeMarker = null;
        var routePoints = [];
        var routeCumLen = [];
        var routeTotalLen = 0;
        var routeExit = { x: 0, z: 0 };

        // LOD por distancia: lejos se ocultan cajas y rack (lo más pesado).
        var lodEnabled = true;

        // Etiquetas flotantes (overlay DOM).
        var labelsEnabled = true;
        var labelLayer = null;
        var labelPool = [];
        var labelData = [];
        var LABEL_POOL_SIZE = 48;
        var LABEL_MAX_DIST = 30;
        var _proj = new THREE.Vector3();
        var _lblV = new THREE.Vector3(); // temp para proyectar etiquetas con la separación por nivel

        // Minimapa 2D (canvas top-down) + brújula + barra de escala (GW-017). Reemplaza la 2ª pasada WebGL por un
        // dibujo 2D barato, que no pelea con el bucle de render del núcleo (onFrame corre ANTES del render).
        var minimapEnabled = true;
        var minimapWrap = null;
        var minimapCanvas = null;
        var minimapCtx = null;
        var MM_SIZE = 150;
        var scaleBar = null;

        var tmpColor = new THREE.Color();
        var frameTick = 0;

        // Modo regla (GW-010): cuando está activo, el clic en un bin agrega un punto de medición en vez de abrir
        // su detalle.
        var measureMode = false;

        // ── GW-006/007/009/016 — EXTENSIONES PARA SUBMÓDULOS DEL VISOR (adición acotada y autocontenida) ───────
        // Los submódulos self-host de public/js/warehouse3d/** (animaciones de operación, avatares, recorrido en
        // primera persona, import glTF) necesitan (a) un tick por frame y (b) acceso al núcleo 3D y a la posición
        // de mundo de cada bin. El núcleo expone UN solo onFrame (el de este dominio), así que mantenemos una
        // lista propia de callbacks y la recorremos al final de handleFrame; getContext() entrega lo mínimo para
        // que los submódulos trabajen SIN reimplementar geometría ni tocar el estado interno. Todo en METROS.
        var frameCallbacks = [];
        function addFrameCallback(cb) { if (typeof cb === 'function' && frameCallbacks.indexOf(cb) === -1) { frameCallbacks.push(cb); } }
        function removeFrameCallback(cb) { var i = frameCallbacks.indexOf(cb); if (i !== -1) { frameCallbacks.splice(i, 1); } }

        // Centro de un bin en coordenadas de mundo (con la separación por nivel aplicada); null si no existe.
        function binWorldCenter(locationId) {
            var idx = indexByLocation[locationId];
            if (typeof idx !== 'number') { return null; }
            var bin = placedBins[idx];
            return new THREE.Vector3(
                bin.pos_x + dimOf(bin, 'dim_w') / 2,
                bin.pos_z + dimOf(bin, 'dim_h') / 2 + explodeOffsetForIndex(idx),
                bin.pos_y + dimOf(bin, 'dim_d') / 2
            );
        }

        // Contexto para los submódulos del visor: núcleo 3D, grupo de mundo, registro de frame y resolución de
        // posiciones de bin. Los submódulos crean su propio Group dentro de `world` y se liberan por sí mismos.
        function getContext() {
            return {
                THREE: THREE,
                viewer: viewer,
                world: viewer.world,
                addFrameCallback: addFrameCallback,
                removeFrameCallback: removeFrameCallback,
                getBounds: function () { return { w: bounds.w, d: bounds.d, h: bounds.h }; },
                getRouteExit: function () { return { x: routeExit.x, z: routeExit.z }; },
                getPlacedBins: function () { return placedBins.slice(); },
                binWorldCenter: binWorldCenter,
                binWorldTop: function (locationId) {
                    var idx = indexByLocation[locationId];
                    return typeof idx === 'number' ? binMeasurePoint(idx) : null;
                },
            };
        }

        // ── Picking (GPU, del núcleo): solo las carcasas de los bins son el blanco del clic ───────────────────
        function handlePick(hit) {
            if (!hit || hit.instanceId === null || typeof hit.instanceId !== 'number') { return; }
            if (hit.objectId !== binPickBase) { return; }
            var bin = placedBins[hit.instanceId];
            if (!bin) { return; }
            if (measureMode) { addMeasurePoint(bin.location_id); return; }
            onBinClick(bin);
        }

        // ── Color por métrica (GW-002) ────────────────────────────────────────────────────────────────────────
        function binColorHex(bin) {
            if (colorMode === 'none') { return baseColorForKind(bin.kind); }
            if (colorMode === 'skus') {
                var n = typeof bin.distinct_skus === 'number' ? bin.distinct_skus : 0;
                return colorForSkus(maxDistinctSkus > 0 ? n / maxDistinctSkus : 0);
            }
            if (colorMode === 'rotation') { return colorForRotation(bin.rotation_class); }
            if (colorMode === 'aging') {
                var age = binAgeDays(bin, agingNowMs);
                if (age < 0) { return STATUS.neutral; }
                var t = agingMaxDays > 0 ? age / agingMaxDays : 0;
                return lerpHex(0xfee2e2, 0x7f1d1d, t);
            }
            var m = metricsByLocation[bin.location_id];
            if (colorMode === 'reserved') { return (m && m.reserved > 0) ? (m.dangling ? STATUS.critical : STATUS.info) : STATUS.neutral; }
            if (colorMode === 'overcapacity') { return (m && m.over_capacity) ? STATUS.critical : STATUS.neutral; }
            if (colorMode === 'discrepancy') { return (m && m.discrepancy) ? STATUS.serious : STATUS.neutral; }
            if (colorMode === 'barcode') { return (m && m.missing_barcode) ? STATUS.warning : STATUS.neutral; }
            return colorForRatio(occupancyRatio(bin)); // 'occupancy' por defecto
        }

        // Repinta las carcasas (y los armarios) con el modo vigente, SIN recomponer matrices (setColorAt directo).
        function applyColors() {
            if (binBoxes && binBoxes.mesh && binBoxes.mesh.instanceColor) {
                for (var i = 0; i < placedBins.length; i++) {
                    tmpColor.set(binColorHex(placedBins[i]));
                    binBoxes.mesh.setColorAt(i, tmpColor);
                }
                binBoxes.mesh.instanceColor.needsUpdate = true;
            }
            if (cabinetBoxes && cabinetBoxes.mesh && cabinetBoxes.mesh.instanceColor) {
                for (var j = 0; j < cabinetBinIndices.length; j++) {
                    tmpColor.set(binColorHex(placedBins[cabinetBinIndices[j]]));
                    cabinetBoxes.mesh.setColorAt(j, tmpColor);
                }
                cabinetBoxes.mesh.instanceColor.needsUpdate = true;
            }
        }

        // ── Construcción de geometría ─────────────────────────────────────────────────────────────────────────

        // Crea un InstancedBoxes del núcleo a partir de partes {size:[w,h,d], position:[x,y,z], color?}. El color
        // por defecto cubre las instancias sin color propio (el instanceColor arranca en negro: hay que fijarlo).
        function buildBoxes(material, parts, castShadow, defaultColor) {
            if (!parts || parts.length === 0) { return null; }
            var boxes = new InstancedBoxes({
                count: parts.length, material: material, castShadow: castShadow, receiveShadow: castShadow,
            });
            for (var i = 0; i < parts.length; i++) {
                var p = parts[i];
                boxes.set(i, {
                    position: p.position, size: p.size,
                    color: (p.color !== undefined && p.color !== null) ? p.color : defaultColor,
                });
            }
            boxes.commit();
            viewer.add(boxes.object3d);
            return boxes;
        }

        // 4 parantes + vigas (frente/fondo, arriba/abajo) + baldas intermedias de un bin. (x0,y0,z0) = esquina
        // mínima en ejes de mundo (X=pos_x, Y=pos_z, Z=pos_y); (w,h,d) = ancho/alto/fondo en metros.
        function pushRackParts(out, x0, y0, z0, w, h, d) {
            var t = Math.max(0.03, Math.min(0.08, w * 0.1, d * 0.1));
            var xs = [x0 + t / 2, x0 + w - t / 2];
            var zs = [z0 + t / 2, z0 + d - t / 2];
            for (var a = 0; a < 2; a++) {
                for (var c = 0; c < 2; c++) {
                    out.push({ size: [t, h, t], position: [xs[a], y0 + h / 2, zs[c]] });
                }
            }
            var yb = y0 + t / 2;
            var yt = y0 + h - t / 2;
            var zf = z0 + t / 2;
            var zk = z0 + d - t / 2;
            out.push({ size: [w, t, t], position: [x0 + w / 2, yb, zf] });
            out.push({ size: [w, t, t], position: [x0 + w / 2, yb, zk] });
            out.push({ size: [w, t, t], position: [x0 + w / 2, yt, zf] });
            out.push({ size: [w, t, t], position: [x0 + w / 2, yt, zk] });
            var levels = Math.max(0, Math.min(5, Math.round(h / 0.45) - 1));
            for (var lv = 1; lv <= levels; lv++) {
                var ly = y0 + (h * lv) / (levels + 1);
                out.push({ size: [Math.max(t, w - t), t, Math.max(t, d - t)], position: [x0 + w / 2, ly, z0 + d / 2] });
            }
        }

        // GW-004 — panel trasero de un estante bajo ('shelf'): una placa fina al fondo (Z = z0) que lo distingue
        // visualmente del rack selectivo abierto. (x0,y0,z0) = esquina mínima; (w,h,d) en metros.
        function pushShelfBackPanel(out, x0, y0, z0, w, h, d) {
            var t = Math.max(0.02, Math.min(0.05, w * 0.05));
            out.push({ size: [w, h, t], position: [x0 + w / 2, y0 + h / 2, z0 + t / 2] });
        }

        // Empaqueta las cajas de producto de un bin desde su `contents` (cm→m). Reparte el ancho en una franja por
        // SKU y apila dentro. Las SKU sin dimensiones no dibujan cajas (el bin se lee por su carcasa).
        function packContents(outParts, contents, x0, y0, z0, w, h, d) {
            var ix0 = x0 + BIN_INSET;
            var iy0 = y0 + BIN_INSET;
            var iz0 = z0 + BIN_INSET;
            var iw = Math.max(0.02, w - 2 * BIN_INSET);
            var ih = Math.max(0.02, h - 2 * BIN_INSET);
            var id = Math.max(0.02, d - 2 * BIN_INSET);

            var items = [];
            for (var k = 0; k < contents.length; k++) {
                var cc = contents[k];
                if (cc && isPosNum(cc.l_cm) && isPosNum(cc.w_cm) && isPosNum(cc.h_cm)) { items.push(cc); }
            }
            if (items.length === 0) { return; }

            var sliceW = iw / items.length;
            for (var s = 0; s < items.length; s++) {
                var it = items[s];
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
                            outParts.push({
                                size: [bw, bh, bd],
                                position: [sliceX0 + xx * cellW + bw / 2, iy0 + yy * cellH + bh / 2, iz0 + zz * cellD + bd / 2],
                                color: colorHex,
                            });
                            done++;
                        }
                    }
                }
            }
        }

        // Envolvente (wireframe) + piso opaco + grilla + punto de salida, dentro de staticGroup.
        function addEnvelope(env) {
            var envBox = new THREE.BoxGeometry(env.width, env.height, env.depth);
            var edges = new THREE.LineSegments(new THREE.EdgesGeometry(envBox), new THREE.LineBasicMaterial({ color: COLOR.envelope }));
            edges.position.set(env.width / 2, env.height / 2, env.depth / 2);
            staticGroup.add(edges);
            envBox.dispose();

            addFloor(env.width, env.depth);
            var grid = new THREE.GridHelper(Math.max(env.width, env.depth), Math.max(2, Math.round(Math.max(env.width, env.depth))), COLOR.envelope, 0x334155);
            grid.position.set(env.width / 2, 0, env.depth / 2);
            staticGroup.add(grid);
            addAisleMarkings(env.width, env.depth);

            if (typeof env.exit_x === 'number' && typeof env.exit_y === 'number') {
                var exitGeo = new THREE.CircleGeometry(Math.max(0.3, Math.min(env.width, env.depth) * 0.04), 24);
                var exit = new THREE.Mesh(exitGeo, new THREE.MeshBasicMaterial({ color: COLOR.exit }));
                exit.rotation.x = -Math.PI / 2;
                exit.position.set(env.exit_x, 0.02, env.exit_y);
                staticGroup.add(exit);
            }
        }

        function addFloor(w, d) {
            var floor = new THREE.Mesh(new THREE.PlaneGeometry(w, d), new THREE.MeshStandardMaterial({ color: COLOR.floor, roughness: 1, metalness: 0 }));
            floor.rotation.x = -Math.PI / 2;
            floor.position.set(w / 2, -0.01, d / 2);
            floor.receiveShadow = true;
            staticGroup.add(floor);
        }

        function addBaseGrid(size) {
            addFloor(size, size);
            var g = new THREE.GridHelper(size, size, COLOR.envelope, 0x334155);
            g.position.set(size / 2, 0, size / 2);
            staticGroup.add(g);
        }

        // GW-001 — marcas de pasillo pintadas en el piso (realismo procedural, sin glTF): un borde perimetral y
        // líneas de carril amarillas tenues. Son LineSegments baratas (un draw-call), apenas sobre el piso.
        function addAisleMarkings(w, d) {
            var y = 0.015;
            var pts = [];
            var inset = Math.min(0.6, Math.min(w, d) * 0.04);
            // Borde perimetral de seguridad.
            pts.push(inset, y, inset, w - inset, y, inset);
            pts.push(w - inset, y, inset, w - inset, y, d - inset);
            pts.push(w - inset, y, d - inset, inset, y, d - inset);
            pts.push(inset, y, d - inset, inset, y, inset);
            // Líneas de carril longitudinales cada ~4 m (guía de pasillos).
            var step = Math.max(2, Math.round(w / Math.max(1, Math.round(w / 4))));
            for (var x = step; x < w - inset; x += step) {
                pts.push(x, y, inset, x, y, d - inset);
            }
            var geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.Float32BufferAttribute(pts, 3));
            var line = new THREE.LineSegments(geo, new THREE.LineBasicMaterial({ color: 0xca8a04, transparent: true, opacity: 0.35 }));
            staticGroup.add(line);
        }

        // Libera un InstancedBoxes (quita del mundo + libera la malla; geometría/material propios del lote).
        function disposeBoxes(b) {
            if (!b) { return; }
            viewer.remove(b.object3d);
            b.dispose();
        }

        // Vacía staticGroup liberando geometría/material propios de sus hijos (no toca unitBox ni los materiales
        // compartidos del dominio, que se liberan en dispose()).
        function clearStatic() {
            for (var i = staticGroup.children.length - 1; i >= 0; i--) {
                var child = staticGroup.children[i];
                staticGroup.remove(child);
                child.traverse(function (node) {
                    if (node.geometry && typeof node.geometry.dispose === 'function') { node.geometry.dispose(); }
                    if (node.material) {
                        var mats = Array.isArray(node.material) ? node.material : [node.material];
                        mats.forEach(function (mm) { if (mm && typeof mm.dispose === 'function') { mm.dispose(); } });
                    }
                });
            }
        }

        function clearWorld() {
            if (binPickHandle && typeof binPickHandle.remove === 'function') { binPickHandle.remove(); }
            binPickHandle = null;
            binPickBase = -1;
            disposeBoxes(binBoxes); binBoxes = null;
            disposeBoxes(rackBoxes); rackBoxes = null;
            disposeBoxes(productBoxes); productBoxes = null;
            disposeBoxes(cabinetBoxes); cabinetBoxes = null;
            clearStatic();
            clearMarks();
            clearPickingRoute();
            clearMeasure();
            clearPins();
            placedBins = [];
            indexByLocation = {};
            cabinetBinIndices = [];
            labelData = [];
            // GW-003: el reparto por niveles se recalcula en cada layout; la visibilidad vuelve a "todos".
            binLevels = [];
            levelZs = [];
            visibleLevels = null;
            rackPartsSaved = [];
            boxPartsSaved = [];
            cabinetPartsSaved = [];
            hideAllLabels();
        }

        // Construye la escena a partir de un layout { envelope, bins }.
        function setLayout(layout) {
            clearWorld();
            layout = layout || {};
            var env = layout.envelope || null;
            var bins = Array.isArray(layout.bins) ? layout.bins : [];

            var b = { w: 0, d: 0, h: 0 };

            var placed = bins.filter(isPlaced);
            placedBins = placed;
            maxDistinctSkus = 0;
            agingNowMs = Date.now();
            agingMaxDays = 0;
            // Extensión REAL ocupada por los bins (esquina máxima = pos + dim). Sirve para que la envolvente
            // SIEMPRE los contenga y la cámara encuadre todo (nada "se sale del gráfico").
            var ext = { w: 0, d: 0, h: 0 };
            for (var mi = 0; mi < placed.length; mi++) {
                var ds = placed[mi].distinct_skus;
                if (typeof ds === 'number' && ds > maxDistinctSkus) { maxDistinctSkus = ds; }
                var ag = binAgeDays(placed[mi], agingNowMs);
                if (ag > agingMaxDays) { agingMaxDays = ag; }
                var pb = placed[mi];
                if (typeof pb.pos_x === 'number') { ext.w = Math.max(ext.w, pb.pos_x + dimOf(pb, 'dim_w')); }
                if (typeof pb.pos_y === 'number') { ext.d = Math.max(ext.d, pb.pos_y + dimOf(pb, 'dim_d')); }
                if (typeof pb.pos_z === 'number') { ext.h = Math.max(ext.h, pb.pos_z + dimOf(pb, 'dim_h')); }
            }

            // Dibuja la envolvente UNA vez, englobando lo guardado Y lo ocupado: si los bins exceden el
            // envelope configurado, el wireframe CRECE para contenerlos (no quedan cajas fuera del gráfico).
            if (env && env.width > 0 && env.depth > 0 && env.height > 0) {
                b = { w: Math.max(env.width, ext.w), d: Math.max(env.depth, ext.d), h: Math.max(env.height, ext.h) };
                addEnvelope({ width: b.w, depth: b.d, height: b.h, exit_x: env.exit_x, exit_y: env.exit_y });
            } else if (placed.length > 0) {
                // Sin envelope guardado pero con bins: dibuja una envolvente que los envuelve.
                b = { w: ext.w || 10, d: ext.d || 10, h: ext.h || 4 };
                addEnvelope({ width: b.w, depth: b.d, height: b.h, exit_x: null, exit_y: null });
            }
            routeExit = (env && typeof env.exit_x === 'number' && typeof env.exit_y === 'number')
                ? { x: env.exit_x, z: env.exit_y } : { x: 0, z: 0 };

            // GW-003 — reparto por niveles: cada valor Z (altura de base, redondeado a cm) distinto es un nivel,
            // ordenados de abajo hacia arriba. El dato `level` del backend no se expone hoy, así que el nivel se
            // DERIVA de pos_z (tolerante: un solo nivel si todos comparten altura).
            levelZs = computeLevelZs(placed);

            if (placed.length > 0) {
                binBoxes = new InstancedBoxes({ count: placed.length, material: binMaterial, castShadow: false, receiveShadow: false });
                var rackParts = [];
                var boxParts = [];
                var cabinetParts = [];

                for (var i = 0; i < placed.length; i++) {
                    var bin = placed[i];
                    var dw = dimOf(bin, 'dim_w');
                    var dd = dimOf(bin, 'dim_d');
                    var dh = dimOf(bin, 'dim_h');
                    var lvl = levelOf(bin);
                    binLevels.push(lvl);
                    binBoxes.set(i, {
                        position: [bin.pos_x + dw / 2, bin.pos_z + dh / 2, bin.pos_y + dd / 2],
                        size: [dw, dh, dd],
                        color: binColorHex(bin),
                    });
                    indexByLocation[bin.location_id] = i;

                    if ((bin.kind || 'rack') === 'cabinet') {
                        cabinetParts.push(tagPart({
                            size: [dw * 0.98, dh * 0.98, dd * 0.98],
                            position: [bin.pos_x + dw / 2, bin.pos_z + dh / 2, bin.pos_y + dd / 2],
                            color: binColorHex(bin),
                        }, lvl));
                        cabinetBinIndices.push(i);
                    } else {
                        var rackStart = rackParts.length;
                        pushRackParts(rackParts, bin.pos_x, bin.pos_z, bin.pos_y, dw, dh, dd);
                        // GW-004 — tipo de rack: 'shelf' (estante bajo) suma un panel trasero para distinguirse de
                        // la estantería selectiva abierta ('rack'). El tipo sale del dato existente `kind`.
                        if ((bin.kind || 'rack') === 'shelf') {
                            pushShelfBackPanel(rackParts, bin.pos_x, bin.pos_z, bin.pos_y, dw, dh, dd);
                        }
                        tagPartRange(rackParts, rackStart, lvl);
                        if (Array.isArray(bin.contents) && bin.contents.length > 0) {
                            var boxStart = boxParts.length;
                            packContents(boxParts, bin.contents, bin.pos_x, bin.pos_z, bin.pos_y, dw, dh, dd);
                            tagPartRange(boxParts, boxStart, lvl);
                        }
                    }

                    if (!env) {
                        b.w = Math.max(b.w, bin.pos_x + dw);
                        b.d = Math.max(b.d, bin.pos_y + dd);
                        b.h = Math.max(b.h, bin.pos_z + dh);
                    }
                }
                binBoxes.commit();
                viewer.add(binBoxes.object3d);
                binPickHandle = viewer.addPickable(binBoxes.mesh, { count: placed.length });
                binPickBase = binPickHandle.objectId;

                rackBoxes = buildBoxes(rackMaterial, rackParts, true, COLOR.rack);
                productBoxes = buildBoxes(productMaterial, boxParts, true, 0xcfcfcf);
                cabinetBoxes = buildBoxes(cabinetMaterial, cabinetParts, true, STATUS.neutral);
                rackPartsSaved = rackParts;
                boxPartsSaved = boxParts;
                cabinetPartsSaved = cabinetParts;
            }

            // Si hay separación "explotada" activa (persiste entre nodos), recompone las matrices por nivel.
            if (explodeFactor > 0 && placed.length > 0) { applyLevelTransforms(); }

            buildLabelData();
            hideAllLabels();

            if (!env && placed.length === 0) { b = { w: 20, d: 20, h: 6 }; addBaseGrid(20); }

            bounds = b;
            frameToBounds(b);
            buildPickingRoute();

            // Sombras congeladas: escena estática + luz fija → recalcular el shadow map UNA vez y apagar el auto.
            viewer.renderer.shadowMap.needsUpdate = true;
            viewer.renderer.shadowMap.autoUpdate = false;

            drawMinimap();
            updateScaleBar();
        }

        // Encuadra a los límites y guarda el radio para LOD/escala/minimapa.
        function frameToBounds(bb) {
            var w = bb.w > 0 ? bb.w : 10;
            var d = bb.d > 0 ? bb.d : 10;
            var h = bb.h > 0 ? bb.h : 5;
            sceneRadius = Math.max(w, d, h);
            LABEL_MAX_DIST = Math.max(15, sceneRadius * 2.5);
            viewer.frameSphere(new THREE.Vector3(w / 2, h / 2, d / 2), sceneRadius);
        }

        // ── GW-003: niveles (pisos) derivados de pos_z ──────────────────────────────────────────────────────
        // Valores Z de base distintos (redondeados a cm) de los bins colocados, ordenados de abajo a arriba.
        function computeLevelZs(placed) {
            var set = {};
            for (var i = 0; i < placed.length; i++) {
                if (typeof placed[i].pos_z === 'number') { set[Math.round(placed[i].pos_z * 100)] = true; }
            }
            var zs = Object.keys(set).map(function (k) { return Number(k) / 100; });
            zs.sort(function (a, b) { return a - b; });
            return zs;
        }

        // Índice de nivel de un bin (0 = piso): posición de su pos_z en levelZs (0 si no se encuentra).
        function levelOf(bin) {
            if (typeof bin.pos_z !== 'number' || levelZs.length === 0) { return 0; }
            var key = Math.round(bin.pos_z * 100);
            for (var i = 0; i < levelZs.length; i++) {
                if (Math.round(levelZs[i] * 100) === key) { return i; }
            }
            return 0;
        }

        // Marca una parte con su nivel y su Y base (para recomponer su matriz al explotar/ocultar).
        function tagPart(part, level) {
            part.level = level;
            part.baseY = part.position[1];
            return part;
        }

        // Marca con nivel+Y base todas las partes agregadas desde `start` hasta el final del arreglo.
        function tagPartRange(parts, start, level) {
            for (var i = start; i < parts.length; i++) { tagPart(parts[i], level); }
        }

        // Separación vertical aplicada al bin del índice `idx` (nivel × factor de explosión).
        function explodeOffsetForIndex(idx) {
            var lvl = binLevels[idx];
            return (typeof lvl === 'number' ? lvl : 0) * explodeFactor;
        }

        // ¿El nivel `lvl` está visible? (null = todos visibles).
        function levelVisible(lvl) {
            return !visibleLevels || visibleLevels[lvl] === true;
        }

        // Recompone las matrices de bins y partes aplicando la visibilidad y la separación por nivel. Un nivel
        // oculto colapsa sus cajas a un tamaño degenerado (invisible y no seleccionable) sin reconstruir la escena.
        function applyLevelTransforms() {
            var TINY = [1e-4, 1e-4, 1e-4];
            if (binBoxes) {
                for (var i = 0; i < placedBins.length; i++) {
                    var bin = placedBins[i];
                    var dw = dimOf(bin, 'dim_w');
                    var dd = dimOf(bin, 'dim_d');
                    var dh = dimOf(bin, 'dim_h');
                    var lvl = binLevels[i] || 0;
                    var oy = lvl * explodeFactor;
                    var vis = levelVisible(lvl);
                    binBoxes.set(i, {
                        position: [bin.pos_x + dw / 2, bin.pos_z + dh / 2 + oy, bin.pos_y + dd / 2],
                        size: vis ? [dw, dh, dd] : TINY,
                    });
                }
                binBoxes.commit();
            }
            applyPartTransforms(rackBoxes, rackPartsSaved, TINY);
            applyPartTransforms(productBoxes, boxPartsSaved, TINY);
            applyPartTransforms(cabinetBoxes, cabinetPartsSaved, TINY);
            drawPins();
        }

        // Reaplica posición (Y base + separación) y visibilidad a las instancias de un lote de partes.
        function applyPartTransforms(boxes, parts, tiny) {
            if (!boxes) { return; }
            for (var i = 0; i < parts.length; i++) {
                var p = parts[i];
                var lvl = typeof p.level === 'number' ? p.level : 0;
                var oy = lvl * explodeFactor;
                var vis = levelVisible(lvl);
                boxes.set(i, {
                    position: [p.position[0], (typeof p.baseY === 'number' ? p.baseY : p.position[1]) + oy, p.position[2]],
                    size: vis ? p.size : tiny,
                });
            }
            boxes.commit();
        }

        // ── Resaltado / diff (wireframes con pulso) ──────────────────────────────────────────────────────────
        function clearMarks() {
            for (var i = markGroup.children.length - 1; i >= 0; i--) {
                var child = markGroup.children[i];
                markGroup.remove(child);
                if (child.material && typeof child.material.dispose === 'function') { child.material.dispose(); }
            }
        }

        // Dibuja contornos sobre bins dados: items = [{ id, color }].
        function outline(items) {
            clearMarks();
            if (!binBoxes || !Array.isArray(items)) { return; }
            if (!highlightEdges) { highlightEdges = new THREE.EdgesGeometry(unitBox); }
            items.forEach(function (it) {
                var idx = indexByLocation[it.id];
                if (typeof idx !== 'number') { return; }
                var bin = placedBins[idx];
                var dw = dimOf(bin, 'dim_w');
                var dd = dimOf(bin, 'dim_d');
                var dh = dimOf(bin, 'dim_h');
                var seg = new THREE.LineSegments(highlightEdges, new THREE.LineBasicMaterial({ color: it.color, transparent: true, opacity: 1 }));
                seg.scale.set(dw * 1.06, dh * 1.06, dd * 1.06);
                seg.position.set(bin.pos_x + dw / 2, bin.pos_z + dh / 2 + explodeOffsetForIndex(idx), bin.pos_y + dd / 2);
                markGroup.add(seg);
            });
        }

        function highlight(locationIds) {
            if (!Array.isArray(locationIds)) { return; }
            outline(locationIds.map(function (id) { return { id: id, color: COLOR.highlight }; }));
        }

        function clearHighlight() { clearMarks(); }

        // GW-012 — vuela la cámara al conjunto de bins (centro + radio del match).
        function flyTo(locationIds) {
            if (!Array.isArray(locationIds) || !placedBins.length) { return; }
            var box = new THREE.Box3();
            var any = false;
            locationIds.forEach(function (id) {
                var idx = indexByLocation[id];
                if (typeof idx !== 'number') { return; }
                var bin = placedBins[idx];
                var dw = dimOf(bin, 'dim_w');
                var dd = dimOf(bin, 'dim_d');
                var dh = dimOf(bin, 'dim_h');
                var oy = explodeOffsetForIndex(idx);
                box.expandByPoint(new THREE.Vector3(bin.pos_x, bin.pos_z + oy, bin.pos_y));
                box.expandByPoint(new THREE.Vector3(bin.pos_x + dw, bin.pos_z + dh + oy, bin.pos_y + dd));
                any = true;
            });
            if (!any) { return; }
            var center = box.getCenter(new THREE.Vector3());
            var radius = Math.max(2, box.getSize(new THREE.Vector3()).length() / 2);
            viewer.frameSphere(center, radius * 1.6);
        }

        // GW-013 — diff de time-travel: entró (verde), salió (rojo), cambió (azul). changes = [{ location_id, state }].
        function showDiff(changes) {
            if (!Array.isArray(changes)) { return; }
            outline(changes.map(function (c) {
                var color = c.state === 'left' ? STATUS.critical : (c.state === 'entered' ? STATUS.good : STATUS.info);
                return { id: c.location_id, color: color };
            }));
        }

        function clearDiff() { clearMarks(); }

        // GW-002 — fusiona el mapa de flags de salud por bin y repinta si el modo activo los usa.
        function applyMetrics(map) {
            metricsByLocation = map && typeof map === 'object' ? map : {};
            if (colorMode === 'reserved' || colorMode === 'overcapacity' || colorMode === 'discrepancy' || colorMode === 'barcode') {
                applyColors();
            }
        }

        // ── GW-003: control de niveles (pisos) ───────────────────────────────────────────────────────────────
        // Nº de niveles detectados en el nodo actual (1 si todos los bins comparten altura).
        function getLevelCount() { return Math.max(1, levelZs.length); }

        // Fija qué niveles se ven. `indices` = lista de índices visibles; null/true-todos = todos visibles.
        function setVisibleLevels(indices) {
            if (!indices || !Array.isArray(indices)) {
                visibleLevels = null;
            } else {
                visibleLevels = {};
                for (var i = 0; i < indices.length; i++) { visibleLevels[indices[i] | 0] = true; }
            }
            applyLevelTransforms();
            drawMinimap();
        }

        // Separación "explotada" por nivel en metros (0 = pisos pegados). Recompone matrices sin mover la cámara
        // (para no pelear con el arrastre del slider); el usuario reencuadra con las vistas guardadas si quiere.
        function setExplode(meters) {
            explodeFactor = Math.max(0, Number(meters) || 0);
            applyLevelTransforms();
        }

        // ── GW-008: cámaras guardadas + tour + deep-link ─────────────────────────────────────────────────────
        // Centro y radio actuales de la escena (incluye la altura extra por explosión).
        function sceneCenterRadius() {
            var extra = explodeFactor * Math.max(0, getLevelCount() - 1);
            var w = bounds.w > 0 ? bounds.w : 10;
            var d = bounds.d > 0 ? bounds.d : 10;
            var h = (bounds.h > 0 ? bounds.h : 5) + extra;
            return { center: new THREE.Vector3(w / 2, h / 2, d / 2), radius: Math.max(w, d, h), w: w, d: d, h: h };
        }

        // Aplica una vista guardada moviendo la cámara y el objetivo. Vistas: plan (cenital), iso (isométrica),
        // front (desde el frente), aisle (desde la salida, mirando al centro). Respeta el tour en curso (lo corta).
        function applyView(name) {
            stopTour();
            var s = sceneCenterRadius();
            var c = s.center;
            var r = s.radius;
            var pos;
            if (name === 'plan') {
                pos = new THREE.Vector3(c.x, c.y + r * 2.2, c.z + 0.001);
            } else if (name === 'front') {
                pos = new THREE.Vector3(c.x, c.y + r * 0.4, c.z + r * 2.2);
            } else if (name === 'aisle') {
                var ex = (routeExit && typeof routeExit.x === 'number') ? routeExit.x : c.x;
                var ez = (routeExit && typeof routeExit.z === 'number') ? routeExit.z : 0;
                pos = new THREE.Vector3(ex, c.y * 0.6 + 1.5, ez);
            } else { // iso (por defecto)
                pos = new THREE.Vector3(c.x + r * 1.5, c.y + r * 1.3, c.z + r * 1.7);
            }
            viewer.controls.target.copy(c);
            viewer.camera.position.copy(pos);
            viewer.controls.update();
        }

        // Estado de cámara (posición + objetivo) para deep-link por querystring; valores redondeados a cm.
        function getCameraState() {
            var p = viewer.camera.position;
            var t = viewer.controls.target;
            var r2 = function (v) { return Math.round(v * 100) / 100; };
            return { px: r2(p.x), py: r2(p.y), pz: r2(p.z), tx: r2(t.x), ty: r2(t.y), tz: r2(t.z) };
        }

        // Restaura un estado de cámara (deep-link). Ignora valores no numéricos.
        function setCameraState(s) {
            if (!s) { return; }
            stopTour();
            if (isFinite(s.px) && isFinite(s.py) && isFinite(s.pz)) { viewer.camera.position.set(s.px, s.py, s.pz); }
            if (isFinite(s.tx) && isFinite(s.ty) && isFinite(s.tz)) { viewer.controls.target.set(s.tx, s.ty, s.tz); }
            viewer.controls.update();
        }

        // Tour animado: recorre plan → iso → aisle → front interpolando la cámara. Lo avanza handleFrame.
        function startTour() {
            var s = sceneCenterRadius();
            var c = s.center;
            var r = s.radius;
            var ex = (routeExit && typeof routeExit.x === 'number') ? routeExit.x : c.x;
            var ez = (routeExit && typeof routeExit.z === 'number') ? routeExit.z : 0;
            tourSeq = [
                { pos: new THREE.Vector3(c.x, c.y + r * 2.2, c.z + 0.001), target: c.clone() },
                { pos: new THREE.Vector3(c.x + r * 1.5, c.y + r * 1.3, c.z + r * 1.7), target: c.clone() },
                { pos: new THREE.Vector3(ex, c.y * 0.6 + 1.5, ez), target: c.clone() },
                { pos: new THREE.Vector3(c.x, c.y + r * 0.4, c.z + r * 2.2), target: c.clone() },
            ];
            tourIndex = 0;
            tourT = 0;
            tourActive = true;
            // Arranca desde la posición actual hacia el primer waypoint.
            _tourPos.copy(viewer.camera.position);
            _tourTarget.copy(viewer.controls.target);
        }

        function stopTour() {
            tourActive = false;
            tourSeq = [];
        }

        // Avance del tour (llamado en cada frame): interpola hacia el waypoint actual y pasa al siguiente.
        function advanceTour(dt) {
            if (!tourActive || tourSeq.length === 0) { return; }
            tourT += dt / 2.2; // ~2.2 s por tramo
            var wp = tourSeq[tourIndex];
            var t = Math.min(1, tourT);
            var e = t * t * (3 - 2 * t); // smoothstep
            viewer.camera.position.lerpVectors(_tourPos, wp.pos, e);
            viewer.controls.target.lerpVectors(_tourTarget, wp.target, e);
            viewer.controls.update();
            if (t >= 1) {
                _tourPos.copy(wp.pos);
                _tourTarget.copy(wp.target);
                tourT = 0;
                tourIndex++;
                if (tourIndex >= tourSeq.length) { stopTour(); }
            }
        }

        // ── GW-010: regla (medición) + plano de corte (clipping) ─────────────────────────────────────────────
        // Punto de medición de un bin: centro superior, con la separación por nivel aplicada.
        function binMeasurePoint(idx) {
            var bin = placedBins[idx];
            var dw = dimOf(bin, 'dim_w');
            var dd = dimOf(bin, 'dim_d');
            var dh = dimOf(bin, 'dim_h');
            return new THREE.Vector3(bin.pos_x + dw / 2, bin.pos_z + dh + explodeOffsetForIndex(idx), bin.pos_y + dd / 2);
        }

        // Registra un bin para la medición; al segundo punto dibuja la línea y reporta la distancia (metros).
        function addMeasurePoint(locationId) {
            var idx = indexByLocation[locationId];
            if (typeof idx !== 'number') { return; }
            if (measurePoints.length >= 2) { clearMeasure(); }
            measurePoints.push(binMeasurePoint(idx));
            drawMeasure();
            if (measurePoints.length === 2) {
                var dist = measurePoints[0].distanceTo(measurePoints[1]);
                if (typeof opts.onMeasure === 'function') { opts.onMeasure(dist); }
            }
        }

        function drawMeasure() {
            clearMeasureGeometry();
            for (var i = 0; i < measurePoints.length; i++) {
                var dot = new THREE.Mesh(new THREE.SphereGeometry(0.12, 12, 12), new THREE.MeshBasicMaterial({ color: 0x38bdf8 }));
                dot.position.copy(measurePoints[i]);
                measureGroup.add(dot);
            }
            if (measurePoints.length === 2) {
                var line = new THREE.Line(new THREE.BufferGeometry().setFromPoints(measurePoints), new THREE.LineBasicMaterial({ color: 0x38bdf8 }));
                measureGroup.add(line);
            }
        }

        function clearMeasureGeometry() {
            for (var i = measureGroup.children.length - 1; i >= 0; i--) {
                var child = measureGroup.children[i];
                measureGroup.remove(child);
                if (child.geometry && typeof child.geometry.dispose === 'function') { child.geometry.dispose(); }
                if (child.material && typeof child.material.dispose === 'function') { child.material.dispose(); }
            }
        }

        function clearMeasure() {
            measurePoints = [];
            clearMeasureGeometry();
        }

        // Activa/desactiva el modo regla (en ese modo, el clic en un bin agrega un punto en vez de mostrar detalle).
        function setMeasureMode(on) {
            measureMode = !!on;
            if (!measureMode) { clearMeasure(); }
        }

        // Plano de corte: muestra solo lo que está por DEBAJO de `height` metros (normal hacia abajo). Al activar,
        // engancha el plano a los materiales del dominio; al desactivar, los deja sin planos (sin costo).
        function setClip(on, height) {
            clipEnabled = !!on;
            clipPlane.constant = (typeof height === 'number' && isFinite(height)) ? height : 1e6;
            for (var i = 0; i < domainMaterials.length; i++) {
                domainMaterials[i].clippingPlanes = clipEnabled ? [clipPlane] : null;
                domainMaterials[i].needsUpdate = true;
            }
        }

        // ── GW-011: pins de anotaciones ──────────────────────────────────────────────────────────────────────
        function clearPins() {
            for (var i = pinGroup.children.length - 1; i >= 0; i--) {
                var child = pinGroup.children[i];
                pinGroup.remove(child);
                if (child.geometry && typeof child.geometry.dispose === 'function') { child.geometry.dispose(); }
                if (child.material && typeof child.material.dispose === 'function') { child.material.dispose(); }
            }
        }

        // Dibuja un pin (cono invertido) sobre cada bin anotado; color por estado (abierta=ámbar, resuelta=verde).
        function drawPins() {
            clearPins();
            for (var i = 0; i < annotations.length; i++) {
                var a = annotations[i];
                var idx = indexByLocation[a.location_id];
                if (typeof idx !== 'number') { continue; }
                var bin = placedBins[idx];
                var dw = dimOf(bin, 'dim_w');
                var dd = dimOf(bin, 'dim_d');
                var dh = dimOf(bin, 'dim_h');
                var color = a.status === 'done' ? STATUS.good : STATUS.warning;
                var cone = new THREE.Mesh(
                    new THREE.ConeGeometry(0.18, 0.5, 10),
                    new THREE.MeshStandardMaterial({ color: color, emissive: color, emissiveIntensity: 0.35, roughness: 0.5 })
                );
                cone.rotation.x = Math.PI; // punta hacia abajo (apunta al bin)
                cone.position.set(bin.pos_x + dw / 2, bin.pos_z + dh + 0.5 + explodeOffsetForIndex(idx), bin.pos_y + dd / 2);
                pinGroup.add(cone);
            }
        }

        // Fija la lista de anotaciones y redibuja los pins.
        function setAnnotations(list) {
            annotations = Array.isArray(list) ? list : [];
            drawPins();
        }

        // ── Ruta de picking (GW-006) ─────────────────────────────────────────────────────────────────────────
        function binHasStock(bin) {
            if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) { return true; }
            return Array.isArray(bin.contents) && bin.contents.length > 0;
        }

        function binRoutePoint(bin) {
            var dw = dimOf(bin, 'dim_w');
            var dd = dimOf(bin, 'dim_d');
            return new THREE.Vector3(bin.pos_x + dw / 2, 0.3, bin.pos_y + dd / 2);
        }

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

        function buildPickingRoute() {
            clearPickingRoute();
            if (!pickingRouteEnabled) { return; }

            var pts = [];
            for (var i = 0; i < placedBins.length; i++) {
                if (binHasStock(placedBins[i])) { pts.push(binRoutePoint(placedBins[i])); }
            }
            if (pts.length === 0) { return; }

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

            routeCumLen = [0];
            routeTotalLen = 0;
            for (var p = 1; p < ordered.length; p++) {
                routeTotalLen += ordered[p].distanceTo(ordered[p - 1]);
                routeCumLen.push(routeTotalLen);
            }

            routeLine = new THREE.Line(new THREE.BufferGeometry().setFromPoints(ordered), new THREE.LineBasicMaterial({ color: COLOR.highlight }));
            routeGroup.add(routeLine);

            routeMarker = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.4, 0.4), new THREE.MeshStandardMaterial({
                color: 0xfacc15, emissive: 0xca8a04, emissiveIntensity: 0.5, roughness: 0.4, metalness: 0.1,
            }));
            routeMarker.position.copy(ordered[0]);
            routeGroup.add(routeMarker);
        }

        function advanceRouteMarker(elapsed) {
            if (!routeMarker || routeTotalLen <= 0 || routePoints.length < 2) { return; }
            var speed = Math.max(1.5, routeTotalLen / 12);
            var dist = (elapsed * speed) % routeTotalLen;
            var seg = 1;
            while (seg < routeCumLen.length && routeCumLen[seg] < dist) { seg++; }
            if (seg >= routePoints.length) { seg = routePoints.length - 1; }
            var segStart = routeCumLen[seg - 1];
            var segLen = routeCumLen[seg] - segStart;
            var t = segLen > 0 ? (dist - segStart) / segLen : 0;
            routeMarker.position.lerpVectors(routePoints[seg - 1], routePoints[seg], t);
        }

        // ── Etiquetas flotantes (overlay DOM) ───────────────────────────────────────────────────────────────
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

        function labelOccText(bin) {
            if (typeof bin.used_volume_m3 === 'number' && typeof bin.max_volume_m3 === 'number' && bin.max_volume_m3 > 0) {
                return Math.round(occupancyRatio(bin) * 100) + '%';
            }
            if (typeof bin.occupied_qty === 'number' && bin.occupied_qty > 0) { return String(bin.occupied_qty) + ' u'; }
            return '0%';
        }

        // SKU "top" del bin (mayor qty) como "nombre · SKU" (REGLA DURA: nunca "bulto", siempre nombre + SKU).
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

        function buildLabelData() {
            labelData = [];
            for (var i = 0; i < placedBins.length; i++) {
                var b = placedBins[i];
                var dw = dimOf(b, 'dim_w');
                var dd = dimOf(b, 'dim_d');
                var dh = dimOf(b, 'dim_h');
                labelData.push({
                    anchor: new THREE.Vector3(b.pos_x + dw / 2, b.pos_z + dh, b.pos_y + dd / 2),
                    level: binLevels[i] || 0,
                    head: escapeHtml(b.code),
                    occ: labelOccText(b),
                    sku: topSkuText(b),
                });
            }
        }

        function hideAllLabels() {
            for (var i = 0; i < labelPool.length; i++) {
                if (labelPool[i].style.display !== 'none') { labelPool[i].style.display = 'none'; }
                labelPool[i].dataset.bi = '';
            }
        }

        function updateLabels() {
            if (!labelsEnabled || !labelLayer || labelData.length === 0) { return; }
            var W = container.clientWidth || 1;
            var H = container.clientHeight || 1;
            var cam = viewer.camera;
            var cands = [];
            for (var i = 0; i < labelData.length; i++) {
                _lblV.copy(labelData[i].anchor);
                _lblV.y += labelData[i].level * explodeFactor;
                var dist = cam.position.distanceTo(_lblV);
                if (dist > LABEL_MAX_DIST) { continue; }
                cands.push({ i: i, dist: dist });
            }
            cands.sort(function (a, b) { return a.dist - b.dist; });
            var shown = 0;
            for (var k = 0; k < cands.length && shown < LABEL_POOL_SIZE; k++) {
                var d = labelData[cands[k].i];
                _proj.copy(d.anchor);
                _proj.y += d.level * explodeFactor;
                _proj.project(cam);
                if (_proj.z > 1 || _proj.z < -1) { continue; }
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

        // ── Minimapa 2D + brújula + barra de escala (GW-017) ─────────────────────────────────────────────────
        function initMinimap() {
            minimapWrap = document.createElement('div');
            minimapWrap.style.cssText = 'position:absolute;right:10px;bottom:10px;width:' + MM_SIZE + 'px;height:' + MM_SIZE + 'px;'
                + 'z-index:3;border:1px solid rgba(148,163,184,.5);border-radius:6px;overflow:hidden;'
                + 'background:rgba(11,18,32,.85);cursor:crosshair;';
            minimapCanvas = document.createElement('canvas');
            minimapCanvas.width = MM_SIZE;
            minimapCanvas.height = MM_SIZE;
            minimapCanvas.style.cssText = 'display:block;width:100%;height:100%;';
            minimapCanvas.setAttribute('role', 'img');
            minimapCanvas.setAttribute('aria-label', opts.minimapAria || 'Warehouse minimap');
            minimapWrap.appendChild(minimapCanvas);
            var compass = document.createElement('div');
            compass.textContent = 'N';
            compass.style.cssText = 'position:absolute;top:2px;left:50%;transform:translateX(-50%);color:#93c5fd;'
                + 'font:700 10px/1 ui-sans-serif,system-ui,sans-serif;pointer-events:none;';
            minimapWrap.appendChild(compass);
            container.appendChild(minimapWrap);
            minimapCtx = minimapCanvas.getContext('2d');
            minimapWrap.addEventListener('click', onMinimapClick);

            scaleBar = document.createElement('div');
            scaleBar.style.cssText = 'position:absolute;left:10px;bottom:10px;z-index:3;pointer-events:none;'
                + 'color:#cbd5e1;font:600 10px/1.4 ui-sans-serif,system-ui,sans-serif;text-align:center;';
            container.appendChild(scaleBar);
        }

        // Clic en el minimapa → reubica el objetivo de la órbita (X,Z de mundo) manteniendo ángulo y distancia.
        function onMinimapClick(ev) {
            if (!minimapEnabled || !minimapCanvas) { return; }
            var rect = minimapCanvas.getBoundingClientRect();
            var fx = (ev.clientX - rect.left) / rect.width;
            var fy = (ev.clientY - rect.top) / rect.height;
            var wx = fx * (bounds.w || 1);
            var wz = fy * (bounds.d || 1);
            var off = new THREE.Vector3().copy(viewer.camera.position).sub(viewer.controls.target);
            viewer.controls.target.set(wx, viewer.controls.target.y, wz);
            viewer.camera.position.copy(viewer.controls.target).add(off);
            viewer.controls.update();
        }

        function drawMinimap() {
            if (!minimapEnabled || !minimapCtx) { return; }
            var W = bounds.w || 1;
            var D = bounds.d || 1;
            var sx = MM_SIZE / W;
            var sy = MM_SIZE / D;
            minimapCtx.clearRect(0, 0, MM_SIZE, MM_SIZE);
            minimapCtx.fillStyle = 'rgba(11,18,32,.9)';
            minimapCtx.fillRect(0, 0, MM_SIZE, MM_SIZE);
            // Bins top-down, coloreados por el modo activo.
            for (var i = 0; i < placedBins.length; i++) {
                var b = placedBins[i];
                var dw = dimOf(b, 'dim_w');
                var dd = dimOf(b, 'dim_d');
                minimapCtx.fillStyle = hexToCss(binColorHex(b));
                minimapCtx.fillRect(b.pos_x * sx, b.pos_y * sy, Math.max(1, dw * sx), Math.max(1, dd * sy));
            }
            // Marcador de cámara (posición + rumbo hacia el objetivo).
            var cam = viewer.camera;
            var tgt = viewer.controls.target;
            var mx = (cam.position.x / W) * MM_SIZE;
            var my = (cam.position.z / D) * MM_SIZE;
            var ang = Math.atan2((tgt.z - cam.position.z), (tgt.x - cam.position.x));
            minimapCtx.save();
            minimapCtx.translate(Math.max(0, Math.min(MM_SIZE, mx)), Math.max(0, Math.min(MM_SIZE, my)));
            minimapCtx.rotate(ang);
            minimapCtx.fillStyle = '#e2231a';
            minimapCtx.beginPath();
            minimapCtx.moveTo(6, 0);
            minimapCtx.lineTo(-4, -4);
            minimapCtx.lineTo(-4, 4);
            minimapCtx.closePath();
            minimapCtx.fill();
            minimapCtx.restore();
        }

        // Barra de escala del visor principal: metros ↔ píxeles aproximados a la distancia actual (perspectiva).
        function updateScaleBar() {
            if (!scaleBar) { return; }
            var cam = viewer.camera;
            if (!cam.isPerspectiveCamera) { scaleBar.innerHTML = ''; return; }
            var H = container.clientHeight || 1;
            var dist = cam.position.distanceTo(viewer.controls.target);
            var worldPerPixel = (2 * dist * Math.tan((cam.fov * Math.PI / 180) / 2)) / H;
            if (!isFinite(worldPerPixel) || worldPerPixel <= 0) { scaleBar.innerHTML = ''; return; }
            // Metros "redondos" para ~90 px.
            var rawMeters = 90 * worldPerPixel;
            var pow = Math.pow(10, Math.floor(Math.log(rawMeters) / Math.LN10));
            var mult = rawMeters / pow;
            var nice = (mult >= 5 ? 5 : (mult >= 2 ? 2 : 1)) * pow;
            var px = Math.round(nice / worldPerPixel);
            var label = nice >= 1 ? (nice + ' m') : (Math.round(nice * 100) + ' cm');
            scaleBar.innerHTML = '<div style="width:' + px + 'px;height:0;border-top:2px solid #cbd5e1;'
                + 'border-left:2px solid #cbd5e1;border-right:2px solid #cbd5e1;height:5px;box-sizing:border-box"></div>'
                + '<div>' + escapeHtml(label) + '</div>';
        }

        // ── Bucle (onFrame del núcleo): pulso de marcas, ruta, LOD, etiquetas/minimapa/escala ────────────────
        function handleFrame(dt, elapsed) {
            if (markGroup.children.length > 0) {
                var pulse = 0.55 + 0.45 * Math.sin(elapsed * 4);
                for (var i = 0; i < markGroup.children.length; i++) {
                    var mat = markGroup.children[i].material;
                    if (mat) { mat.opacity = pulse; }
                }
            }
            if (tourActive) { advanceTour(dt); }
            if (viewer.controls.target.y < 0) { viewer.controls.target.y = 0; }

            if (lodEnabled) {
                var camDist = viewer.camera.position.distanceTo(viewer.controls.target);
                if (productBoxes && productBoxes.object3d) { productBoxes.object3d.visible = camDist < sceneRadius * 1.8; }
                if (rackBoxes && rackBoxes.object3d) { rackBoxes.object3d.visible = camDist < sceneRadius * 3.0; }
            }

            if (pickingRouteEnabled) { advanceRouteMarker(elapsed); }

            frameTick = (frameTick + 1) % 6;
            if (frameTick === 0) {
                if (labelsEnabled) { updateLabels(); }
                if (minimapEnabled) { drawMinimap(); }
                updateScaleBar();
            }

            // GW-006/007/009 — tick de los submódulos del visor. Un fallo de uno NO debe tumbar el bucle de render.
            for (var fc = 0; fc < frameCallbacks.length; fc++) {
                try { frameCallbacks[fc](dt, elapsed); } catch (e) { /* submódulo aislado */ }
            }
        }

        // ── API pública ─────────────────────────────────────────────────────────────────────────────────────
        function setLabels(on) {
            labelsEnabled = !!on;
            if (!labelsEnabled) { hideAllLabels(); } else { updateLabels(); }
        }

        function setMinimap(on) {
            minimapEnabled = !!on;
            if (minimapWrap) { minimapWrap.style.display = minimapEnabled ? 'block' : 'none'; }
            if (scaleBar) { scaleBar.style.display = minimapEnabled ? 'block' : 'none'; }
            if (minimapEnabled) { drawMinimap(); }
        }

        function setColorMode(mode) {
            var valid = ['occupancy', 'skus', 'none', 'rotation', 'aging', 'reserved', 'overcapacity', 'discrepancy', 'barcode'];
            if (valid.indexOf(mode) === -1) { return; }
            colorMode = mode;
            applyColors();
            drawMinimap();
        }

        function setPickingRoute(on) {
            pickingRouteEnabled = !!on;
            buildPickingRoute();
        }

        function snapshot() {
            try {
                viewer.renderOnce();
                var url = viewer.renderer.domElement.toDataURL('image/png');
                var a = document.createElement('a');
                a.href = url;
                a.download = 'warehouse-3d-' + new Date().toISOString().replace(/[:.]/g, '-') + '.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            } catch (e) {
                // Un fallo de exportación (lienzo "tainted" o sin buffer) no debe romper el visor.
            }
        }

        function dispose() {
            if (minimapWrap) {
                minimapWrap.removeEventListener('click', onMinimapClick);
                if (minimapWrap.parentNode === container) { container.removeChild(minimapWrap); }
                minimapWrap = null; minimapCanvas = null; minimapCtx = null;
            }
            if (scaleBar && scaleBar.parentNode === container) { container.removeChild(scaleBar); }
            scaleBar = null;
            if (labelLayer) {
                if (labelLayer.parentNode === container) { container.removeChild(labelLayer); }
                labelLayer = null; labelPool = [];
            }
            clearWorld();
            if (highlightEdges) { highlightEdges.dispose(); highlightEdges = null; }
            unitBox.dispose();
            binMaterial.dispose();
            rackMaterial.dispose();
            productMaterial.dispose();
            cabinetMaterial.dispose();
            viewer.dispose(); // libera renderer/escena/controles/picking del núcleo (SPA-safe).
        }

        // Overlays DOM antes del primer layout.
        initLabelLayer();
        initMinimap();

        // Primer layout.
        setLayout(opts.layout || null);

        return {
            setLayout: setLayout,
            highlight: highlight,
            clearHighlight: clearHighlight,
            flyTo: flyTo,
            showDiff: showDiff,
            clearDiff: clearDiff,
            applyMetrics: applyMetrics,
            setLabels: setLabels,
            setMinimap: setMinimap,
            setColorMode: setColorMode,
            setPickingRoute: setPickingRoute,
            snapshot: snapshot,
            // Ola 2 — profundidad del gemelo.
            getLevelCount: getLevelCount,      // GW-003
            setVisibleLevels: setVisibleLevels, // GW-003
            setExplode: setExplode,            // GW-003
            applyView: applyView,              // GW-008
            startTour: startTour,              // GW-008
            stopTour: stopTour,                // GW-008
            getCameraState: getCameraState,    // GW-008 (deep-link)
            setCameraState: setCameraState,    // GW-008 (deep-link)
            setMeasureMode: setMeasureMode,    // GW-010
            clearMeasure: clearMeasure,        // GW-010
            setClip: setClip,                  // GW-010
            setAnnotations: setAnnotations,    // GW-011
            getContext: getContext,            // GW-006/007/009/016 (submódulos del visor)
            dispose: dispose,
        };
    }

    window.DismacWarehouse3D = { mount: mount };
})();
