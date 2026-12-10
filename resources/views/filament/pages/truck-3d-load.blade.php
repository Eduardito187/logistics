{{-- Página "Truck 3D load": visor Three.js CLIENTE-SIDE en el admin. A la izquierda la escena 3D (cajón --}}
{{-- del camión + bultos del plan ya ubicados, coloreados por producto); a la derecha el selector de --}}
{{-- vehículo (por PLACA, nunca UUID), la fecha del plan, el botón de cargar, las barras de ocupación --}}
{{-- (volumen/peso), el detalle de la caja clickeada, el orden de carga recomendado y la lista de bultos --}}
{{-- que NO entran. Three.js va SELF-HOST (CERO CDN) vía importmap y se le pasa a dismac-truck3d.js. --}}
{{-- SPA-safe (DismacLive). --}}
<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Escena 3D (ocupa 2/3 en escritorio). --}}
        <div class="lg:col-span-2">
            <div wire:ignore style="position: relative;">
                <div
                    id="truck-3d-canvas"
                    style="height: 72vh; width: 100%; border-radius: 0.5rem; overflow: hidden; background: #0b1220;"
                ></div>
                {{-- Aviso cuando no hay cajón dibujable o no hay plan. No bloquea el ratón (OrbitControls sigue). --}}
                <div
                    id="truck-3d-empty"
                    style="position:absolute; inset:0; display:none; align-items:center; justify-content:center; pointer-events:none; text-align:center; padding:1rem;"
                >
                    <span style="background:rgba(15,23,42,.78); color:#e5e7eb; border:1px solid rgba(148,163,184,.35); border-radius:.5rem; padding:.6rem .9rem; font-size:.85rem; max-width:24rem;"></span>
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Rotate, zoom and pan with the mouse.') }}</p>

            {{-- Leyenda. Las cajas se colorean por producto (SKU); la caja clickeada se resalta. --}}
            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                <span class="font-medium text-gray-600 dark:text-gray-300">{{ __('Legend') }}:</span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#94a3b8;"></span>
                    {{ __('Cargo box') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:linear-gradient(90deg,#ef4444,#22c55e,#3b82f6);"></span>
                    {{ __('Packages (by product)') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#38bdf8;"></span>
                    {{ __('Selected') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;border:2px solid #ef4444;"></span>
                    {{ __('Stowage warning') }}
                </span>
            </div>

            {{-- Color por orden de descarga (proxy LIFO). Al activarlo aparece la leyenda de degradado. --}}
            <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="truck-3d-stopcolors" class="rounded border-gray-300 text-primary-600 dark:border-white/10 dark:bg-gray-800" />
                    <span>{{ __('Color by delivery stop (unload order)') }}</span>
                </label>
                <span id="truck-3d-stop-legend" class="hidden items-center gap-2">
                    <span>{{ __('First to unload') }}</span>
                    <span style="display:inline-block;width:88px;height:10px;border-radius:5px;background:linear-gradient(90deg,hsl(135,60%,55%),hsl(213,60%,55%),hsl(290,60%,55%));"></span>
                    <span>{{ __('Last to unload') }}</span>
                </span>
            </div>
            <p id="truck-3d-stop-note" class="mt-1 hidden text-xs text-amber-600 dark:text-amber-400">
                {{ __('Proxy: delivery stop per package is not provided by the backend yet; using reverse load order (LIFO).') }}
            </p>
        </div>

        {{-- Panel lateral (ocupa 1/3): vehículo, fecha, cargar, ocupación, orden de carga y no-entra. --}}
        <div class="lg:col-span-1 space-y-4">
            {{-- Selector de vehículo (por PLACA) + fecha del plan + botón de cargar. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <label for="truck-3d-vehicle" class="block text-xs font-medium uppercase tracking-wide text-gray-400">
                    {{ __('Vehicle') }}
                </label>
                <select
                    id="truck-3d-vehicle"
                    aria-label="{{ __('Vehicle') }}"
                    class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                >
                    @forelse ($vehicleOptions as $id => $plate)
                        <option value="{{ $id }}" @selected($id === $vehicleId)>{{ $plate }}</option>
                    @empty
                        <option value="">{{ __('No vehicle available.') }}</option>
                    @endforelse
                </select>

                <label for="truck-3d-date" class="mt-4 block text-xs font-medium uppercase tracking-wide text-gray-400">
                    {{ __('Plan date') }}
                </label>
                <input
                    id="truck-3d-date"
                    type="date"
                    aria-label="{{ __('Plan date') }}"
                    value="{{ $planDate }}"
                    class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                />

                <button
                    type="button"
                    id="truck-3d-load"
                    class="mt-4 w-full rounded-lg bg-primary-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-primary-700"
                >
                    {{ __('Load / suggest') }}
                </button>
            </div>

            {{-- Reproducción de la secuencia de carga: Play/Pausa, velocidad y slider de paso (ver carga --}}
            {{-- hasta la caja K). Lo gobierna el JS llamando a los métodos del visor. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Load playback') }}</h3>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        id="truck-3d-play"
                        class="rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-50"
                    >
                        {{ __('Play') }}
                    </button>
                    <label for="truck-3d-speed" class="ml-auto text-xs text-gray-500 dark:text-gray-400">{{ __('Speed') }}</label>
                    <select
                        id="truck-3d-speed"
                        aria-label="{{ __('Speed') }}"
                        class="rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                    >
                        <option value="0.5">0.5×</option>
                        <option value="1" selected>1×</option>
                        <option value="2">2×</option>
                        <option value="4">4×</option>
                    </select>
                </div>

                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ __('Step') }}</span>
                        <span id="truck-3d-step-label">—</span>
                    </div>
                    <input
                        id="truck-3d-step"
                        type="range"
                        min="0"
                        max="0"
                        value="0"
                        step="1"
                        aria-label="{{ __('Step') }}"
                        class="mt-1 w-full"
                    />
                </div>
            </div>

            {{-- Ocupación: barras de volumen y peso sobre la capacidad del camión. Las rellena el JS. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Load suggestions') }}</h3>

                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ __('Volume') }}</span>
                        <span id="truck-3d-volume-label">—</span>
                    </div>
                    <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
                        <div id="truck-3d-volume-bar" class="h-full rounded-full bg-primary-600" style="width:0%"></div>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ __('Weight') }}</span>
                        <span id="truck-3d-weight-label">—</span>
                    </div>
                    <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
                        <div id="truck-3d-weight-bar" class="h-full rounded-full bg-primary-600" style="width:0%"></div>
                    </div>
                </div>

                {{-- Lista de frases de sugerencia (compuestas server-side con __()). --}}
                <ul id="truck-3d-suggestions" class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300"></ul>
            </div>

            {{-- Avisos de estiba: heurística client-side sobre el plan ya recibido (apilado pesado-sobre- --}}
            {{-- liviano, centro de gravedad descentrado, sobrepeso/sobre-volumen). Las cajas señaladas se --}}
            {{-- contornean en rojo en el 3D. Lo rellena el JS. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Stowage warnings') }}</h3>
                <ul id="truck-3d-stow" class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300"></ul>
            </div>

            {{-- Detalle de la caja clickeada. Lo rellena el JS. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Package detail') }}</h3>
                <div id="truck-3d-box-detail" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Select a package to see its detail.') }}
                </div>
            </div>

            {{-- Orden de carga recomendado: las cajas en el orden en que conviene cargarlas. Lo rellena el JS. --}}
            <div id="truck-3d-order" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
            </div>

            {{-- Bultos que NO entran (overflow o sin medidas). Lo rellena el JS. --}}
            <div id="truck-3d-unplaced" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
            </div>
        </div>
    </div>

    @assets
        {{-- CERO CDN: importmap SELF-HOST para resolver el specifier "three" que importa OrbitControls, --}}
        {{-- apuntando SOLO a asset('vendor/three/...'). Debe ir antes de cualquier import de módulos. --}}
        <script type="importmap">
            {
                "imports": {
                    "three": "{{ asset('vendor/three/three.module.min.js') }}"
                }
            }
        </script>
        {{-- Ciclo de vida SPA (libera la escena al navegar) y el motor 3D (script clásico global). --}}
        <script src="{{ asset('js/dismac-live.js') }}"></script>
        <script src="{{ asset('js/dismac-truck3d.js') }}"></script>
    @endassets

    @script
    <script>
        const container = document.getElementById('truck-3d-canvas');
        const vehicleSelect = document.getElementById('truck-3d-vehicle');
        const dateInput = document.getElementById('truck-3d-date');
        const loadBtn = document.getElementById('truck-3d-load');
        const emptyBox = document.getElementById('truck-3d-empty');
        const boxDetail = document.getElementById('truck-3d-box-detail');
        const suggestionsBox = document.getElementById('truck-3d-suggestions');
        const orderBox = document.getElementById('truck-3d-order');
        const unplacedBox = document.getElementById('truck-3d-unplaced');
        const volumeBar = document.getElementById('truck-3d-volume-bar');
        const weightBar = document.getElementById('truck-3d-weight-bar');
        const volumeLabel = document.getElementById('truck-3d-volume-label');
        const weightLabel = document.getElementById('truck-3d-weight-label');
        const stowBox = document.getElementById('truck-3d-stow');
        const playBtn = document.getElementById('truck-3d-play');
        const speedSelect = document.getElementById('truck-3d-speed');
        const stepRange = document.getElementById('truck-3d-step');
        const stepLabel = document.getElementById('truck-3d-step-label');
        const stopColorsChk = document.getElementById('truck-3d-stopcolors');
        const stopLegend = document.getElementById('truck-3d-stop-legend');
        const stopNote = document.getElementById('truck-3d-stop-note');

        // Sesión en vivo: corta el bucle de render y libera Three.js al salir con navegación SPA.
        const live = window.DismacLive.session({ el: container, component: $wire.__instance });

        // Datos iniciales (primitivos) para el primer pintado.
        let currentVehicleId = @js($vehicleId);
        let currentPlanDate = @js($planDate);
        let currentPlan = @js($initialPlan);

        // URLs SELF-HOST de los módulos ESM (asset() = mismo origen; NUNCA un CDN).
        const threeUrl = @js(asset('vendor/three/three.module.min.js'));
        const orbitUrl = @js(asset('vendor/three/OrbitControls.js'));

        // Etiquetas (inglés; traducidas por es.json). Para el HTML inyectado por JS.
        const L = {
            loadingOrder: @js(__('Recommended loading order')),
            loadingOrderHint: @js(__('Load the packages in this order (heaviest and largest first).')),
            unplacedTitle: @js(__('Packages that do not fit')),
            unplacedHint: @js(__('These packages could not be placed in the cargo box.')),
            reasonOverflow: @js(__('no room')),
            reasonNoDims: @js(__('no dimensions')),
            selectBox: @js(__('Select a package to see its detail.')),
            noLayout: @js(__('No cargo box or no plan to show for this vehicle and date.')),
            sku: @js(__('SKU')),
            order: @js(__('Order')),
            dimensions: @js(__('Dimensions (m)')),
            rotated: @js(__('rotated')),
            units: @js(__('units')),
            none: @js(__('Everything fits — nothing left out.')),
            usedOf: @js(__(':used of :cap')),
            kg: @js(__('kg')),
            m3: @js(__('m³')),
            // Reproducción de la secuencia de carga.
            play: @js(__('Play')),
            pause: @js(__('Pause')),
            stepOf: @js(__(':k of :n packages')),
            // Avisos de estiba.
            stowOk: @js(__('No stowage issues detected.')),
            stowHeavyTop: @js(__('Heavier package stacked on a smaller one: :top rests on :bottom.')),
            stowCgRear: @js(__('Center of gravity too far toward the rear — shift weight toward the cab.')),
            stowCgFront: @js(__('Center of gravity too far toward the front — shift weight toward the rear.')),
            stowCgSide: @js(__('Load is unbalanced side to side — redistribute weight left and right.')),
            stowOverweight: @js(__('Overweight: the load exceeds the vehicle weight capacity.')),
            stowOverVolume: @js(__('Over capacity: the load exceeds the vehicle volume capacity.')),
            stowMore: @js(__('+:n more')),
        };

        // Escapa texto para el HTML inyectado (los datos vienen del servidor, pero evitamos romper el markup).
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[c]);

        const fmt = (v, digits) => (typeof v === 'number' ? v.toFixed(digits == null ? 2 : digits) : '—');

        // ¿El plan no tiene nada dibujable (sin cajón o sin cajas colocadas)?
        const isEmptyPlan = (plan) => {
            const v = plan && plan.vehicle;
            const hasCargo = !!v && typeof v.cargo_l_cm === 'number' && v.cargo_l_cm > 0
                && typeof v.cargo_w_cm === 'number' && v.cargo_w_cm > 0
                && typeof v.cargo_h_cm === 'number' && v.cargo_h_cm > 0;
            const boxes = (plan && Array.isArray(plan.boxes)) ? plan.boxes : [];
            return !hasCargo || boxes.length === 0;
        };

        const updateEmptyState = (plan) => {
            if (!emptyBox) { return; }
            const span = emptyBox.querySelector('span');
            if (span && !span.textContent) { span.textContent = L.noLayout; }
            emptyBox.style.display = isEmptyPlan(plan) ? 'flex' : 'none';
        };

        // Barra de ocupación: ancho recortado a 100% (pero el label muestra el % real, que puede pasarse).
        const paintBar = (bar, label, pct, used, cap, unit) => {
            const clamped = Math.max(0, Math.min(1, pct));
            bar.style.width = (clamped * 100).toFixed(0) + '%';
            bar.classList.toggle('bg-primary-600', pct <= 1);
            bar.classList.toggle('bg-red-600', pct > 1);
            const usedTxt = fmt(used, unit === L.m3 ? 3 : 1) + ' ' + unit;
            const capTxt = fmt(cap, unit === L.m3 ? 3 : 1) + ' ' + unit;
            label.textContent = (pct * 100).toFixed(0) + '% · '
                + L.usedOf.replace(':used', usedTxt).replace(':cap', capTxt);
        };

        // Lista de sugerencias (strings ya traducidos server-side).
        const renderSuggestions = (plan) => {
            const list = (plan && Array.isArray(plan.suggestions)) ? plan.suggestions : [];
            suggestionsBox.innerHTML = list.map((s) =>
                '<li class="flex gap-2"><span class="text-primary-600 dark:text-primary-400">•</span><span>' + esc(s) + '</span></li>'
            ).join('');
        };

        // Orden de carga recomendado: las cajas colocadas por su campo `order`.
        const renderOrder = (plan) => {
            const boxes = ((plan && Array.isArray(plan.boxes)) ? plan.boxes : []).slice()
                .sort((a, b) => (a.order || 0) - (b.order || 0));
            if (!boxes.length) { orderBox.innerHTML = ''; return; }
            let html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">'
                + esc(L.loadingOrder) + '</h3>'
                + '<p class="mt-1 text-xs text-gray-400">' + esc(L.loadingOrderHint) + '</p>'
                + '<ol class="mt-2 max-h-56 space-y-1 overflow-y-auto text-sm">';
            boxes.forEach((b) => {
                html += '<li class="flex gap-2 text-gray-700 dark:text-gray-200">'
                    + '<span class="font-mono text-gray-400">' + esc(b.order) + '.</span>'
                    + '<span>' + esc(b.label) + ' <span class="text-gray-400">· ' + esc(b.sku) + '</span></span></li>';
            });
            html += '</ol>';
            orderBox.innerHTML = html;
        };

        // Bultos que no entran, agrupados por motivo (ya vienen agrupados por SKU + motivo del servidor).
        const renderUnplaced = (plan) => {
            const list = (plan && Array.isArray(plan.unplaced)) ? plan.unplaced : [];
            if (!list.length) {
                unplacedBox.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">' + esc(L.none) + '</p>';
                return;
            }
            let html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">'
                + esc(L.unplacedTitle) + ' (' + list.length + ')</h3>'
                + '<p class="mt-1 text-xs text-gray-400">' + esc(L.unplacedHint) + '</p>'
                + '<ul class="mt-2 max-h-48 space-y-1 overflow-y-auto text-sm">';
            list.forEach((u) => {
                const reason = u.reason === 'no_dimensions' ? L.reasonNoDims : L.reasonOverflow;
                html += '<li class="text-gray-700 dark:text-gray-200">'
                    + esc(u.label) + ' <span class="text-gray-400">· ' + esc(u.sku) + '</span> '
                    + '<span class="text-gray-400">×' + esc(u.qty) + ' · ' + esc(reason) + '</span></li>';
            });
            html += '</ul>';
            unplacedBox.innerHTML = html;
        };

        // Detalle de una caja clickeada en el 3D.
        const showBox = (box) => {
            if (!box) { return; }
            const dims = fmt(box.l) + ' × ' + fmt(box.w) + ' × ' + fmt(box.h)
                + (box.rotated ? ' (' + esc(L.rotated) + ')' : '');
            boxDetail.innerHTML = '<dl class="space-y-1">'
                + row(L.order, esc(box.order))
                + row(box.label ? esc(box.label) : L.sku, esc(box.sku))
                + row(L.dimensions, esc(dims))
                + '</dl>';
        };
        const row = (k, v) =>
            '<div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">' + esc(k)
            + '</dt><dd class="font-medium text-gray-800 dark:text-gray-100 text-right">' + v + '</dd></div>';

        // ¿La caja es dibujable? (mismo criterio que dismac-truck3d.js, para alinear los índices.)
        const stowDrawable = (b) => b
            && typeof b.x === 'number' && typeof b.y === 'number' && typeof b.z === 'number'
            && typeof b.l === 'number' && typeof b.w === 'number' && typeof b.h === 'number'
            && b.l > 0 && b.w > 0 && b.h > 0;

        // Cajas dibujables ORDENADAS por orden de carga: el índice coincide con drawnBoxes del visor, así
        // los índices que resalta setStowWarnings apuntan a la caja correcta.
        const stowBoxes = (plan) =>
            ((plan && Array.isArray(plan.boxes)) ? plan.boxes : [])
                .filter(stowDrawable)
                .slice()
                .sort((a, b) => (a.order || 0) - (b.order || 0));

        // Nombre legible de una caja (producto + SKU; nunca "bulto").
        const boxName = (b) => esc(b.label) + ' · ' + esc(b.sku);

        /**
         * Heurística de estiba, 100% client-side sobre el plan ya recibido. Devuelve { messages, flagged }:
         * frases para el panel e índices de cajas a contornear en el 3D.
         *
         * LIMITACIÓN DE DATOS: el plan NO trae peso ni fragilidad por caja (PENDIENTE BACKEND). Se usa el
         * VOLUMEN de la caja (l·w·h) como proxy de "peso": a mayor volumen, se asume más pesada. Reglas:
         *  (a) APILADO: una caja apoyada sobre otra (su base ≈ el techo de la de abajo, tolerancia 5 cm, con
         *      solape de planta ≥ 25% de la planta de la de arriba) y con volumen > 1.25× el de la de abajo
         *      → "pesada sobre liviana". Se marca la caja de arriba.
         *  (b) CENTRO DE GRAVEDAD: centroide ponderado por volumen de los centros de las cajas vs. el centro
         *      del cajón. Desvío longitudinal (eje X, adelante/atrás) > 15% del largo → CG adelante/atrás.
         *      Desvío lateral (eje Y, izq/der) > 12% del ancho → carga desbalanceada de lado.
         *  (c) CAPACIDAD: weight_pct > 1 → sobrepeso; volume_pct > 1 → sobre-volumen (datos del servidor).
         */
        const computeStow = (plan) => {
            const boxes = stowBoxes(plan);
            const messages = [];
            const flaggedSet = {};

            // (a) Apilado pesado-sobre-liviano (volumen como proxy de peso).
            const vol = (b) => b.l * b.w * b.h;
            const overlapsXY = (a, b) => {
                const ox = Math.min(a.x + a.l, b.x + b.l) - Math.max(a.x, b.x);
                const oy = Math.min(a.y + a.w, b.y + b.w) - Math.max(a.y, b.y);
                if (ox <= 0 || oy <= 0) { return false; }
                return (ox * oy) >= 0.25 * (b.l * b.w); // solape ≥ 25% de la planta de la de arriba.
            };
            const heavyPairs = [];
            for (let i = 0; i < boxes.length; i++) {
                const top = boxes[i];
                for (let j = 0; j < boxes.length; j++) {
                    if (i === j) { continue; }
                    const below = boxes[j];
                    const restsOn = Math.abs((below.z + below.h) - top.z) <= 0.05;
                    if (restsOn && overlapsXY(below, top) && vol(top) > vol(below) * 1.25) {
                        flaggedSet[i] = true;
                        heavyPairs.push({ top: top, bottom: below });
                        break; // una advertencia por caja de arriba.
                    }
                }
            }
            const shownPairs = heavyPairs.slice(0, 4);
            shownPairs.forEach((p) => {
                messages.push({ level: 'warn', text: L.stowHeavyTop
                    .replace(':top', boxName(p.top)).replace(':bottom', boxName(p.bottom)) });
            });
            if (heavyPairs.length > shownPairs.length) {
                messages.push({ level: 'warn', text: L.stowMore.replace(':n', heavyPairs.length - shownPairs.length) });
            }

            // (b) Centro de gravedad (centroide ponderado por volumen).
            if (boxes.length > 0) {
                let totalV = 0, cx = 0, cy = 0;
                boxes.forEach((b) => {
                    const v = vol(b);
                    totalV += v;
                    cx += v * (b.x + b.l / 2);
                    cy += v * (b.y + b.w / 2);
                });
                if (totalV > 0) {
                    cx /= totalV; cy /= totalV;
                    const v = (plan && plan.vehicle) || {};
                    const toM = (cm) => (typeof cm === 'number' && cm > 0) ? cm / 100 : 0;
                    let boxL = toM(v.cargo_l_cm), boxW = toM(v.cargo_w_cm);
                    if (!(boxL > 0)) { boxes.forEach((b) => { boxL = Math.max(boxL, b.x + b.l); }); }
                    if (!(boxW > 0)) { boxes.forEach((b) => { boxW = Math.max(boxW, b.y + b.w); }); }
                    if (boxL > 0) {
                        const fwd = (cx - boxL / 2) / boxL; // >0 = hacia la puerta/atrás.
                        if (fwd > 0.15) { messages.push({ level: 'warn', text: L.stowCgRear }); }
                        else if (fwd < -0.15) { messages.push({ level: 'warn', text: L.stowCgFront }); }
                    }
                    if (boxW > 0 && Math.abs((cy - boxW / 2) / boxW) > 0.12) {
                        messages.push({ level: 'warn', text: L.stowCgSide });
                    }
                }
            }

            // (c) Capacidad (datos del servidor).
            if ((plan && plan.weight_pct || 0) > 1) { messages.push({ level: 'danger', text: L.stowOverweight }); }
            if ((plan && plan.volume_pct || 0) > 1) { messages.push({ level: 'danger', text: L.stowOverVolume }); }

            return { messages: messages, flagged: Object.keys(flaggedSet).map((k) => parseInt(k, 10)) };
        };

        // Pinta el panel de avisos de estiba y contornea en 3D las cajas problemáticas.
        const renderStow = (plan) => {
            const res = computeStow(plan);
            if (!res.messages.length) {
                stowBox.innerHTML = '<li class="text-gray-500 dark:text-gray-400">' + esc(L.stowOk) + '</li>';
            } else {
                stowBox.innerHTML = res.messages.map((m) => {
                    const dot = m.level === 'danger' ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400';
                    return '<li class="flex gap-2"><span class="' + dot + '">⚠</span><span>' + esc(m.text) + '</span></li>';
                }).join('');
            }
            if (viewer) { viewer.setStowWarnings(res.flagged); }
        };

        let viewer = null;

        // Aplica un plan nuevo a la escena y refresca todos los paneles.
        const applyPlan = (plan) => {
            currentPlan = plan || { vehicle: {}, boxes: [], unplaced: [], suggestions: [] };
            boxDetail.innerHTML = esc(L.selectBox);
            if (viewer) { viewer.setPlan(currentPlan); }
            const v = currentPlan.vehicle || {};
            paintBar(volumeBar, volumeLabel, currentPlan.volume_pct || 0, currentPlan.used_m3 || 0, v.capacity_m3 || 0, L.m3);
            paintBar(weightBar, weightLabel, currentPlan.weight_pct || 0, currentPlan.used_kg || 0, v.capacity_kg || 0, L.kg);
            renderSuggestions(currentPlan);
            renderOrder(currentPlan);
            renderUnplaced(currentPlan);
            renderStow(currentPlan);
            updateEmptyState(currentPlan);
            syncPlaybackControls();
        };

        // Sincroniza el slider de paso y el botón Play/Pausa con el estado del visor tras un plan nuevo.
        const syncPlaybackControls = () => {
            const total = viewer ? viewer.getBoxCount() : 0;
            if (stepRange) {
                stepRange.max = String(total);
                stepRange.value = String(total);
                stepRange.disabled = total === 0;
            }
            if (playBtn) { playBtn.disabled = total === 0; playBtn.textContent = L.play; }
            renderStepLabel(total, total);
        };

        const renderStepLabel = (k, n) => {
            if (stepLabel) { stepLabel.textContent = L.stepOf.replace(':k', k).replace(':n', n); }
        };

        // Callback del visor: refleja el avance de la secuencia en el slider y el botón.
        const onSequence = (s) => {
            playing = s.playing; // mantiene el toggle del botón en sincronía (p.ej. al terminar la carga).
            if (stepRange && document.activeElement !== stepRange) { stepRange.value = String(s.step); }
            renderStepLabel(s.step, s.total);
            if (playBtn) { playBtn.textContent = s.playing ? L.pause : L.play; }
        };

        // Pide el plan al servidor por el QueryBus y repinta.
        const reload = () => {
            currentVehicleId = vehicleSelect ? vehicleSelect.value : currentVehicleId;
            currentPlanDate = dateInput && dateInput.value ? dateInput.value : currentPlanDate;
            if (!currentVehicleId) { return; }
            if (loadBtn) { loadBtn.disabled = true; }
            live.call(() => $wire.loadPlan(currentVehicleId, currentPlanDate), (plan) => {
                applyPlan(plan);
                if (loadBtn) { loadBtn.disabled = false; }
            });
        };

        vehicleSelect && vehicleSelect.addEventListener('change', reload);
        dateInput && dateInput.addEventListener('change', reload);
        loadBtn && loadBtn.addEventListener('click', reload);

        // Reproducción de la secuencia de carga: Play/Pausa alterna; el slider salta a un paso; el select
        // fija la velocidad. Todo delega en los métodos públicos del visor.
        let playing = false;
        playBtn && playBtn.addEventListener('click', () => {
            if (!viewer) { return; }
            playing = !playing;
            if (playing) { viewer.playLoadSequence(); } else { viewer.pauseLoadSequence(); }
        });
        stepRange && stepRange.addEventListener('input', () => {
            if (!viewer) { return; }
            playing = false;
            viewer.setLoadStep(parseInt(stepRange.value, 10) || 0);
        });
        speedSelect && speedSelect.addEventListener('change', () => {
            if (viewer) { viewer.setPlaybackSpeed(parseFloat(speedSelect.value) || 1); }
        });

        // Color por orden de descarga (proxy LIFO): alterna el coloreado y muestra/oculta la leyenda y el
        // aviso de que la parada real aún no la expone el backend.
        stopColorsChk && stopColorsChk.addEventListener('change', () => {
            if (viewer) { viewer.setStopColors(stopColorsChk.checked); }
            if (stopLegend) { stopLegend.classList.toggle('hidden', !stopColorsChk.checked); stopLegend.classList.toggle('inline-flex', stopColorsChk.checked); }
            if (stopNote) { stopNote.classList.toggle('hidden', !stopColorsChk.checked); }
        });

        // Carga Three.js SELF-HOST como módulo ESM (import dinámico; el importmap resuelve "three") y monta
        // la escena. Si la página se cerró mientras cargaban los módulos, no se monta nada.
        (async () => {
            try {
                const THREE = await import(threeUrl);
                if (!live.alive) { return; }
                const orbit = await import(orbitUrl);
                if (!live.alive) { return; }
                viewer = window.DismacTruck3D.mount({
                    THREE,
                    OrbitControls: orbit.OrbitControls,
                    container,
                    plan: currentPlan,
                    onBoxClick: (box) => showBox(box),
                    onSequence: (s) => onSequence(s),
                });
                live.onDispose(() => { if (viewer) { viewer.dispose(); viewer = null; } });
                // Respeta el toggle de color por descarga si ya estaba activo al remontar (SPA).
                if (stopColorsChk && stopColorsChk.checked) { viewer.setStopColors(true); }
                applyPlan(currentPlan);
            } catch (e) {
                container.innerHTML = '<div style="color:#f87171;padding:1rem;font-size:0.875rem">'
                    + esc('3D viewer failed to load.') + '</div>';
            }
        })();
    </script>
    @endscript
</x-filament-panels::page>
