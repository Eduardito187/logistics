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
                {{ __('No delivery stops in this plan; coloring by reverse load order (LIFO) instead.') }}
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

                {{-- Catálogo de clases de vehículo (TR-005): medidas de referencia en cm por tipo estándar. --}}
                {{-- Informativo: el visor usa el cajón real del vehículo; esto muestra la clase a la que se --}}
                {{-- parece y las medidas típicas de la clase elegida (para vehículos sin cajón cargado). --}}
                <label for="truck-3d-class" class="mt-4 block text-xs font-medium uppercase tracking-wide text-gray-400">
                    {{ __('Reference vehicle class') }}
                </label>
                <select
                    id="truck-3d-class"
                    aria-label="{{ __('Reference vehicle class') }}"
                    class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                ></select>
                <p id="truck-3d-class-note" class="mt-1 text-xs text-gray-400"></p>

                {{-- Hoja de estiba imprimible (TR-010): orden de carga por pieza + instantánea del 3D. --}}
                <button
                    type="button"
                    id="truck-3d-sheet"
                    class="mt-4 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5"
                >
                    {{ __('Export stowage sheet') }}
                </button>
            </div>

            {{-- Indicadores de la estiba (TR-008): tira de KPIs (volumen, peso, ocupación, piezas fuera). --}}
            <div id="truck-3d-indicators" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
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

            {{-- Guía de carga/descarga paso a paso (TR-006): lista numerada que se tilda al completar cada --}}
            {{-- pieza; clic en un paso mueve la secuencia del visor. La rellena el JS. --}}
            <div id="truck-3d-guide" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
            </div>

            {{-- Paletizado (TR-007): agrupa cajas en tarimas; el toggle dibuja las losas de tarima en el 3D. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="truck-3d-pallets-toggle" class="rounded border-gray-300 text-primary-600 dark:border-white/10 dark:bg-gray-800" />
                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('Show pallets') }}</span>
                </label>
                <div id="truck-3d-pallets-summary" class="mt-2">
                    {{-- Contenido inyectado por JS. --}}
                </div>
            </div>

            {{-- Comparar planes de carga (TR-009): guarda el plan actual como A o B y los enfrenta por métricas. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Compare load plans') }}</h3>
                <p class="text-xs text-gray-400">{{ __('Load a plan and save it as A or B, then compare the two side by side.') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="truck-3d-save-a" class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5">{{ __('Save as A') }}</button>
                    <button type="button" id="truck-3d-save-b" class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:text-gray-200 dark:hover:bg-white/5">{{ __('Save as B') }}</button>
                    <button type="button" id="truck-3d-compare" class="ml-auto rounded-lg bg-primary-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-primary-700 disabled:opacity-50" disabled>{{ __('Compare') }}</button>
                </div>
                <div id="truck-3d-compare-out">
                    {{-- Contenido inyectado por JS. --}}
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

            {{-- Indicadores de la estiba (TR-008): centro de gravedad (3 ejes) y reparto por eje. Vienen del --}}
            {{-- servidor con el peso real de cada caja. Los rellena el JS. --}}
            <div id="truck-3d-metrics" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
            </div>

            {{-- Destinos (TR-004): unidades cargadas por parada y si el destino sale completo. Lo rellena el JS. --}}
            <div id="truck-3d-destinations" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Contenido inyectado por JS. --}}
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
        {{-- Cache-busting self-host (CERO CDN: mismo origen, solo ?v=<mtime>): fuerza al navegador a rebajar el --}}
        {{-- JS cuando el archivo cambia. asset() por sí solo NO versiona → el navegador servía JS viejo. --}}
        @php($assetV = fn (string $p): string => asset($p).'?v='.(@filemtime(public_path($p)) ?: 0))
        {{-- CERO CDN: importmap SELF-HOST para que el núcleo 3D resuelva "three" y el addon OrbitControls --}}
        {{-- SOLO desde asset('vendor/three/...'). Debe ir antes de cualquier import de módulos. --}}
        <script type="importmap">
            {
                "imports": {
                    "three": "{{ $assetV('vendor/three/three.module.min.js') }}",
                    "three/addons/controls/OrbitControls.js": "{{ $assetV('vendor/three/OrbitControls.js') }}"
                }
            }
        </script>
        {{-- Ciclo de vida SPA (libera la escena al navegar) y el motor 3D (script clásico global). --}}
        <script src="{{ $assetV('js/dismac-live.js') }}"></script>
        <script src="{{ $assetV('js/dismac-truck3d.js') }}"></script>
        {{-- Submódulos del frente TR (self-host, CERO CDN): catálogo de vehículos (TR-005), guía paso a paso --}}
        {{-- (TR-006), paletizado (TR-007), indicadores (TR-008), comparar planes (TR-009) y hoja de estiba --}}
        {{-- (TR-010). Todos scripts clásicos globales que cuelgan de window.DismacTruck3D*. --}}
        <script src="{{ $assetV('js/truck3d/vehicle-catalog.js') }}"></script>
        <script src="{{ $assetV('js/truck3d/load-guide.js') }}"></script>
        <script src="{{ $assetV('js/truck3d/palletizing.js') }}"></script>
        <script src="{{ $assetV('js/truck3d/stowage-indicators.js') }}"></script>
        <script src="{{ $assetV('js/truck3d/compare-plans.js') }}"></script>
        <script src="{{ $assetV('js/truck3d/stowage-sheet.js') }}"></script>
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
        // Frente TR: catálogo (TR-005), guía (TR-006), paletizado (TR-007), indicadores (TR-008),
        // comparar (TR-009) y hoja (TR-010).
        const classSelect = document.getElementById('truck-3d-class');
        const classNote = document.getElementById('truck-3d-class-note');
        const sheetBtn = document.getElementById('truck-3d-sheet');
        const indicatorsBox = document.getElementById('truck-3d-indicators');
        const guideBox = document.getElementById('truck-3d-guide');
        const palletsToggle = document.getElementById('truck-3d-pallets-toggle');
        const palletsSummary = document.getElementById('truck-3d-pallets-summary');
        const saveABtn = document.getElementById('truck-3d-save-a');
        const saveBBtn = document.getElementById('truck-3d-save-b');
        const compareBtn = document.getElementById('truck-3d-compare');
        const compareOut = document.getElementById('truck-3d-compare-out');

        // Sesión en vivo: corta el bucle de render y libera Three.js al salir con navegación SPA.
        const live = window.DismacLive.session({ el: container, component: $wire.__instance });

        // Datos iniciales (primitivos) para el primer pintado.
        let currentVehicleId = @js($vehicleId);
        let currentPlanDate = @js($planDate);
        let currentPlan = @js($initialPlan);

        // URL SELF-HOST del núcleo 3D (ESM). El núcleo resuelve "three" y OrbitControls por el importmap.
        // Con ?v=<mtime> para que el navegador no sirva una versión vieja cacheada del núcleo.
        const coreUrl = @js(asset('js/three-core/dismac-three-core.js').'?v='.(@filemtime(public_path('js/three-core/dismac-three-core.js')) ?: 0));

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
            // Visor 3D / WebGL.
            noWebgl: @js(__('Your browser does not support 3D graphics (WebGL). The load plan is still available in the side panels.')),
            // Banner del plano 2D (sin WebGL): positivo, deja claro que el plan SÍ se ve (en 2D cenital).
            twoDMode: @js(__('3D is unavailable on this browser — showing a 2D top-down load plan.')),
            // Indicadores de la estiba (centro de gravedad y ejes).
            metricsTitle: @js(__('Stowage metrics')),
            cgLength: @js(__('Center of gravity — front/rear')),
            cgWidth: @js(__('Center of gravity — left/right')),
            cgHeight: @js(__('Center of gravity — height')),
            axleTitle: @js(__('Estimated axle load share')),
            frontAxle: @js(__('Front axle')),
            rearAxle: @js(__('Rear axle')),
            cgCentered: @js(__('centered')),
            cgTowardFront: @js(__('toward front')),
            cgTowardRear: @js(__('toward rear')),
            cgTowardLeft: @js(__('toward left')),
            cgTowardRight: @js(__('toward right')),
            cgLow: @js(__('low')),
            cgHigh: @js(__('high')),
            cgNa: @js(__('No center of gravity yet.')),
            // Destinos (paradas) de la carga.
            destinationsTitle: @js(__('Destinations')),
            destinationsHint: @js(__('Units loaded per delivery stop. A destination is complete when all its units fit.')),
            destComplete: @js(__('complete')),
            destIncomplete: @js(__('incomplete')),
            destNone: @js(__('No delivery stops in this plan.')),
            stop: @js(__('Stop')),
            weight: @js(__('Weight')),
            destination: @js(__('Destination')),
            // TR-005 catálogo de clases de vehículo.
            classReference: @js(__('Reference vehicle class')),
            classNearest: @js(__('Closest class to this vehicle: :name (:l × :w × :h cm).')),
            classDims: @js(__(':name reference: :l × :w × :h cm · up to :kg kg.')),
            classNone: @js(__('No cargo dimensions on this vehicle to match a class.')),
            // TR-006 guía de carga/descarga.
            guideLoadTitle: @js(__('Loading guide')),
            guideUnloadTitle: @js(__('Unloading guide')),
            guideLoadHint: @js(__('Load in this order; place the first ones at the back.')),
            guideUnloadHint: @js(__('Unload in this order; the last loaded comes out first (LIFO).')),
            guideLoad: @js(__('Load')),
            guideUnload: @js(__('Unload')),
            guideEmpty: @js(__('No packages to load.')),
            guideProgress: @js(__(':done of :total done')),
            guideDepth: @js(__('depth')),
            guideLeft: @js(__('left')),
            guideRight: @js(__('right')),
            guideCenter: @js(__('center')),
            guideFloor: @js(__('floor')),
            guideStacked: @js(__('stacked')),
            // TR-007 paletizado.
            palletsTitle: @js(__('Palletizing')),
            palletsEmpty: @js(__('No packages to palletize.')),
            palletsSummary: @js(__(':pallets pallet(s), :loose loose package(s).')),
            palletsLine: @js(__(':boxes box(es) · :h m · :kg kg')),
            palletsOverHeight: @js(__('over height')),
            // TR-008 indicadores.
            indTitle: @js(__('Stowage indicators')),
            indVolume: @js(__('Volume')),
            indWeight: @js(__('Weight')),
            indGeometric: @js(__('Box fill')),
            indPiecesOut: @js(__('Pieces out')),
            indBalance: @js(__('Balance')),
            indCentered: @js(__('centered')),
            indTowardFront: @js(__('toward front')),
            indTowardRear: @js(__('toward rear')),
            indTowardLeft: @js(__('toward left')),
            indTowardRight: @js(__('toward right')),
            // TR-009 comparar planes.
            cmpTitle: @js(__('Compare load plans')),
            cmpVolume: @js(__('Volume used')),
            cmpGeometric: @js(__('Box fill')),
            cmpLifo: @js(__('LIFO score')),
            cmpPiecesOut: @js(__('Pieces out')),
            cmpDestinations: @js(__('Destinations complete')),
            cmpNeedTwo: @js(__('Save a plan as A and a plan as B to compare them.')),
            // TR-010 hoja de estiba.
            sheetTitle: @js(__('Stowage sheet')),
            sheetVehicle: @js(__('Vehicle')),
            sheetCargoBox: @js(__('Cargo box')),
            sheetDate: @js(__('Date')),
            sheetPieces: @js(__('Pieces')),
            sheetLoadingOrder: @js(__('Loading order')),
            sheetProduct: @js(__('Product')),
            sheetNotFitting: @js(__('Packages that do not fit')),
            sheetPrint: @js(__('Print')),
            sheetBlocked: @js(__('Could not open the print window. Allow pop-ups for this site.')),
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
                const dest = b.destination
                    ? ' <span class="text-gray-400">→ ' + esc(b.destination) + '</span>'
                    : '';
                html += '<li class="flex gap-2 text-gray-700 dark:text-gray-200">'
                    + '<span class="font-mono text-gray-400">' + esc(b.order) + '.</span>'
                    + '<span>' + esc(b.label) + ' <span class="text-gray-400">· ' + esc(b.sku) + '</span>' + dest + '</span></li>';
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

        // Indicadores de la estiba (TR-008): centro de gravedad (3 ejes) y reparto estimado por eje. Vienen
        // ya calculados del servidor con el peso real de cada caja (plan.metrics).
        const cgTag = (frac, lowTxt, highTxt) => {
            if (typeof frac !== 'number') { return ''; }
            if (frac < 0.4) { return lowTxt; }
            if (frac > 0.6) { return highTxt; }
            return L.cgCentered;
        };
        const cgRow = (label, frac, lowTxt, highTxt) => {
            const pct = typeof frac === 'number' ? Math.max(0, Math.min(1, frac)) * 100 : 50;
            const tag = cgTag(frac, lowTxt, highTxt);
            const off = typeof frac === 'number' && (frac < 0.4 || frac > 0.6);
            return '<div>'
                + '<div class="flex justify-between text-xs text-gray-500 dark:text-gray-400">'
                + '<span>' + esc(label) + '</span><span class="' + (off ? 'text-amber-600 dark:text-amber-400' : '') + '">' + esc(tag) + '</span></div>'
                + '<div class="mt-1 relative h-2 w-full rounded-full bg-gray-200 dark:bg-white/10">'
                + '<span style="position:absolute;top:-2px;bottom:-2px;left:50%;width:1px;background:rgba(148,163,184,.6)"></span>'
                + '<span style="position:absolute;top:-3px;height:14px;width:3px;border-radius:2px;background:' + (off ? '#f59e0b' : '#38bdf8') + ';left:calc(' + pct.toFixed(1) + '% - 1.5px)"></span>'
                + '</div></div>';
        };
        const renderMetrics = (plan) => {
            const box = document.getElementById('truck-3d-metrics');
            if (!box) { return; }
            const m = (plan && plan.metrics) || {};
            if (typeof m.cg_length_fraction !== 'number') {
                box.innerHTML = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.metricsTitle) + '</h3>'
                    + '<p class="mt-2 text-sm text-gray-500 dark:text-gray-400">' + esc(L.cgNa) + '</p>';
                return;
            }
            const front = typeof m.front_axle_share === 'number' ? m.front_axle_share : 0.5;
            const rear = typeof m.rear_axle_share === 'number' ? m.rear_axle_share : 0.5;
            box.innerHTML = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.metricsTitle) + '</h3>'
                + '<div class="mt-2 space-y-2">'
                + cgRow(L.cgLength, m.cg_length_fraction, L.cgTowardFront, L.cgTowardRear)
                + cgRow(L.cgWidth, m.cg_width_fraction, L.cgTowardLeft, L.cgTowardRight)
                + cgRow(L.cgHeight, m.cg_height_fraction, L.cgLow, L.cgHigh)
                + '</div>'
                + '<div class="mt-3 text-xs text-gray-500 dark:text-gray-400">' + esc(L.axleTitle) + '</div>'
                + '<div class="mt-1 flex h-3 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">'
                + '<span style="width:' + (front * 100).toFixed(0) + '%;background:#6366f1"></span>'
                + '<span style="width:' + (rear * 100).toFixed(0) + '%;background:#0ea5e9"></span>'
                + '</div>'
                + '<div class="mt-1 flex justify-between text-xs text-gray-500 dark:text-gray-400">'
                + '<span>' + esc(L.frontAxle) + ' ' + (front * 100).toFixed(0) + '%</span>'
                + '<span>' + esc(L.rearAxle) + ' ' + (rear * 100).toFixed(0) + '%</span></div>';
        };

        // Cobertura por destino (TR-004): unidades cargadas por parada y si el destino sale completo.
        const renderDestinations = (plan) => {
            const box = document.getElementById('truck-3d-destinations');
            if (!box) { return; }
            const list = (plan && Array.isArray(plan.destinations)) ? plan.destinations : [];
            let html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">' + esc(L.destinationsTitle) + '</h3>';
            if (!list.length) {
                box.innerHTML = html + '<p class="mt-2 text-sm text-gray-500 dark:text-gray-400">' + esc(L.destNone) + '</p>';
                return;
            }
            html += '<p class="mt-1 text-xs text-gray-400">' + esc(L.destinationsHint) + '</p>'
                + '<ul class="mt-2 max-h-56 space-y-1 overflow-y-auto text-sm">';
            list.forEach((d) => {
                const ok = !!d.complete;
                const badge = ok
                    ? '<span class="text-green-600 dark:text-green-400">✓ ' + esc(L.destComplete) + '</span>'
                    : '<span class="text-red-600 dark:text-red-400">✕ ' + esc(L.destIncomplete) + '</span>';
                const name = d.label ? esc(d.label) : (esc(L.stop) + ' ' + esc(d.sequence));
                html += '<li class="flex items-center justify-between gap-2 text-gray-700 dark:text-gray-200">'
                    + '<span><span class="font-mono text-gray-400">' + esc(d.sequence) + '.</span> ' + name
                    + ' <span class="text-gray-400">(' + esc(d.placed) + '/' + esc(d.total) + ')</span></span>'
                    + badge + '</li>';
            });
            html += '</ul>';
            box.innerHTML = html;
        };

        // Detalle de una caja clickeada en el 3D.
        const showBox = (box) => {
            if (!box) { return; }
            const dims = fmt(box.l) + ' × ' + fmt(box.w) + ' × ' + fmt(box.h)
                + (box.rotated ? ' (' + esc(L.rotated) + ')' : '');
            let html = '<dl class="space-y-1">'
                + row(L.order, esc(box.order))
                + row(box.label ? esc(box.label) : L.sku, esc(box.sku))
                + row(L.dimensions, esc(dims));
            if (typeof box.weight_kg === 'number' && box.weight_kg > 0) {
                html += row(L.weight, esc(fmt(box.weight_kg, 2)) + ' ' + esc(L.kg));
            }
            if (box.destination) {
                html += row(L.destination, esc(box.destination)
                    + (typeof box.stop === 'number' ? ' <span class="text-gray-400">· ' + esc(L.stop) + ' ' + esc(box.stop) + '</span>' : ''));
            }
            boxDetail.innerHTML = html + '</dl>';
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

            // (a) Apilado pesado-sobre-liviano. Peso REAL de la caja (plan.metrics usa el mismo); si una caja
            // no trae peso, cae a su volumen como proxy para no perder el aviso.
            const vol = (b) => (typeof b.weight_kg === 'number' && b.weight_kg > 0) ? b.weight_kg : (b.l * b.w * b.h);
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

            // (b) Centro de gravedad: lo calcula el servidor con el peso real de cada caja (plan.metrics),
            // ponderando por peso (o por volumen si el catálogo no trae peso). Fracciones 0..1 respecto al
            // cajón (0.5 = centro). Avisamos si se desvía demasiado del centro longitudinal o lateral.
            const m = (plan && plan.metrics) || {};
            if (typeof m.cg_length_fraction === 'number') {
                const fwd = m.cg_length_fraction - 0.5; // >0 = hacia la puerta/atrás.
                if (fwd > 0.15) { messages.push({ level: 'warn', text: L.stowCgRear }); }
                else if (fwd < -0.15) { messages.push({ level: 'warn', text: L.stowCgFront }); }
            }
            if (typeof m.cg_width_fraction === 'number' && Math.abs(m.cg_width_fraction - 0.5) > 0.12) {
                messages.push({ level: 'warn', text: L.stowCgSide });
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
            renderMetrics(currentPlan);
            renderDestinations(currentPlan);
            renderOrder(currentPlan);
            renderUnplaced(currentPlan);
            renderStow(currentPlan);
            renderTrFeatures(currentPlan);
            updateEmptyState(currentPlan);
            syncPlaybackControls();
        };

        // Labels para los submódulos TR (mapeo de las claves de L a las que esperan los módulos).
        const guideLabels = {
            loadTitle: L.guideLoadTitle, unloadTitle: L.guideUnloadTitle,
            loadHint: L.guideLoadHint, unloadHint: L.guideUnloadHint,
            load: L.guideLoad, unload: L.guideUnload, empty: L.guideEmpty, progress: L.guideProgress,
            depth: L.guideDepth, sideLeft: L.guideLeft, sideRight: L.guideRight, sideCenter: L.guideCenter,
            levelFloor: L.guideFloor, levelStacked: L.guideStacked,
        };
        const palletLabels = {
            title: L.palletsTitle, empty: L.palletsEmpty, summary: L.palletsSummary,
            palletLine: L.palletsLine, overHeight: L.palletsOverHeight,
        };
        const indicatorLabels = {
            title: L.indTitle, volume: L.indVolume, weight: L.indWeight, geometric: L.indGeometric,
            piecesOut: L.indPiecesOut, balance: L.indBalance, centered: L.indCentered,
            towardFront: L.indTowardFront, towardRear: L.indTowardRear,
            towardLeft: L.indTowardLeft, towardRight: L.indTowardRight,
        };
        const compareLabels = {
            title: L.cmpTitle, volume: L.cmpVolume, geometric: L.cmpGeometric, lifo: L.cmpLifo,
            piecesOut: L.cmpPiecesOut, destinations: L.cmpDestinations,
        };
        const sheetLabels = {
            title: L.sheetTitle, vehicle: L.sheetVehicle, cargoBox: L.sheetCargoBox, date: L.sheetDate,
            volume: L.indVolume, weight: L.indWeight, pieces: L.sheetPieces,
            loadingOrder: L.sheetLoadingOrder, product: L.sheetProduct, dimensions: L.dimensions,
            destination: L.destination, notFitting: L.sheetNotFitting, print: L.sheetPrint, rotated: L.rotated,
        };

        // Guía paso a paso (TR-006): instancia única; al clicar un paso mueve la secuencia del visor.
        const guide = (window.DismacTruck3DGuide && guideBox)
            ? window.DismacTruck3DGuide.create({
                container: guideBox,
                labels: guideLabels,
                onStep: (order) => { if (viewer) { playing = false; viewer.setLoadStep(order); } },
            })
            : null;

        // Refresca los paneles de los submódulos TR para el plan actual.
        const renderTrFeatures = (plan) => {
            if (window.DismacTruck3DIndicators && indicatorsBox) {
                window.DismacTruck3DIndicators.render(indicatorsBox, window.DismacTruck3DIndicators.compute(plan), indicatorLabels);
            }
            if (guide) { guide.build(plan); }
            renderPallets(plan);
            renderClassNote();
        };

        // Paletizado (TR-007): calcula tarimas y, si el toggle está activo, dibuja las losas en el 3D.
        const renderPallets = (plan) => {
            if (!window.DismacTruck3DPallets) { return; }
            const result = window.DismacTruck3DPallets.compute(plan);
            if (palletsSummary) { window.DismacTruck3DPallets.renderSummary(palletsSummary, result, palletLabels); }
            if (viewer && typeof viewer.setPallets === 'function') {
                viewer.setPallets((palletsToggle && palletsToggle.checked) ? result.pallets : []);
            }
        };

        // Catálogo de clases de vehículo (TR-005): llena el selector y muestra la clase más parecida al
        // vehículo actual y las medidas de referencia de la clase elegida (todo en cm).
        const fillClassSelect = () => {
            if (!classSelect || !window.DismacTruck3DCatalog) { return; }
            classSelect.innerHTML = window.DismacTruck3DCatalog.all()
                .map((c) => '<option value="' + c.key + '">' + esc(c.label) + '</option>').join('');
            renderClassNote();
        };
        const renderClassNote = () => {
            if (!classNote || !window.DismacTruck3DCatalog) { return; }
            const v = (currentPlan && currentPlan.vehicle) || {};
            let txt = '';
            const near = window.DismacTruck3DCatalog.nearest(v.cargo_l_cm, v.cargo_w_cm, v.cargo_h_cm);
            if (near) {
                txt = L.classNearest.replace(':name', near.label)
                    .replace(':l', near.length_cm).replace(':w', near.width_cm).replace(':h', near.height_cm);
            } else {
                txt = L.classNone;
            }
            const sel = window.DismacTruck3DCatalog.byKey(classSelect.value);
            if (sel) {
                txt += ' ' + L.classDims.replace(':name', sel.label)
                    .replace(':l', sel.length_cm).replace(':w', sel.width_cm).replace(':h', sel.height_cm)
                    .replace(':kg', sel.payload_kg);
            }
            classNote.textContent = txt;
        };
        classSelect && classSelect.addEventListener('change', renderClassNote);

        // Comparar planes (TR-009): guarda el plan actual como A o B y los enfrenta por métricas.
        let planA = null;
        let planB = null;
        const planTag = (plan) => {
            const v = (plan && plan.vehicle) || {};
            return (v.plate || '—') + ' · ' + ((plan && plan.plan_date) || '—');
        };
        const refreshCompareBtn = () => { if (compareBtn) { compareBtn.disabled = !(planA && planB); } };
        saveABtn && saveABtn.addEventListener('click', () => { planA = currentPlan; refreshCompareBtn(); });
        saveBBtn && saveBBtn.addEventListener('click', () => { planB = currentPlan; refreshCompareBtn(); });
        compareBtn && compareBtn.addEventListener('click', () => {
            if (!window.DismacTruck3DCompare || !compareOut) { return; }
            if (!planA || !planB) { compareOut.innerHTML = '<p class="text-sm text-gray-500 dark:text-gray-400">' + esc(L.cmpNeedTwo) + '</p>'; return; }
            window.DismacTruck3DCompare.render(compareOut, planA, planB, { a: planTag(planA), b: planTag(planB) }, compareLabels);
        });

        // Hoja de estiba (TR-010): abre una ventana imprimible con el orden de carga + instantánea del 3D.
        sheetBtn && sheetBtn.addEventListener('click', () => {
            if (!window.DismacTruck3DSheet) { return; }
            const ok = window.DismacTruck3DSheet.open(currentPlan, container, sheetLabels);
            if (!ok) { window.alert(L.sheetBlocked); }
        });

        // Toggle de tarimas (TR-007).
        palletsToggle && palletsToggle.addEventListener('change', () => renderPallets(currentPlan));

        fillClassSelect();
        // Primer pintado de los paneles TR (no dependen de WebGL; el 3D se añade cuando el visor monta).
        renderTrFeatures(currentPlan);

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
            // El aviso de proxy LIFO solo aplica cuando el plan NO trae paradas reales.
            const noStops = !(currentPlan && Array.isArray(currentPlan.destinations) && currentPlan.destinations.length);
            if (stopNote) { stopNote.classList.toggle('hidden', !(stopColorsChk.checked && noStops)); }
        });

        // Carga el NÚCLEO 3D SELF-HOST como módulo ESM (import dinámico; el importmap resuelve "three" y
        // OrbitControls) y monta la escena. Si no hay WebGL o la página se cerró mientras cargaba, cae a un
        // aviso en el canvas en vez de romperse.
        (async () => {
            try {
                const core = await import(coreUrl);
                if (!live.alive) { return; }
                if (typeof core.supportsWebGL === 'function' && !core.supportsWebGL()) {
                    // El navegador NO expone contexto WebGL (aceleración por hardware off / GPU en blocklist).
                    // NO bloquear: igual montamos (DismacTruck3D.mount cae al PLANO 2D cenital, compatible con
                    // todos los navegadores) para que el plan de carga siga siendo visual, no solo texto.
                    try { console.warn('[dismac][truck-3d] el navegador no expone WebGL; plano 2D.'); } catch (_ignored) {}
                }
                if (!window.DismacTruck3D || typeof window.DismacTruck3D.mount !== 'function') {
                    throw new Error('El visor de carga (dismac-truck3d.js) no se cargó.');
                }
                viewer = window.DismacTruck3D.mount({
                    core,
                    container,
                    plan: currentPlan,
                    noWebglText: L.twoDMode,
                    onBoxClick: (box) => showBox(box),
                    onSequence: (s) => onSequence(s),
                });
                if (!viewer) {
                    // Solo ocurre si falta el contenedor. NO bloquear: paneles laterales siguen.
                    try { console.warn('[dismac][truck-3d] el visor no montó (sin contenedor); se usan los paneles.'); } catch (_ignored) {}
                    container.innerHTML = '<div style="color:#e5e7eb;padding:1rem;font-size:0.875rem">'
                        + esc(L.noWebgl) + '</div>';
                    return;
                }
                live.onDispose(() => { if (viewer) { viewer.dispose(); viewer = null; } });
                // Respeta el toggle de color por destino si ya estaba activo al remontar (SPA).
                if (stopColorsChk && stopColorsChk.checked) { viewer.setStopColors(true); }
                applyPlan(currentPlan);
            } catch (e) {
                // Expone el motivo REAL (y en consola) para diagnosticar WebGL / carga de módulo / datos.
                try { console.error('[dismac][truck-3d]', e); } catch (_ignored) {}
                const detail = (e && e.message) ? e.message : String(e);
                container.innerHTML = '<div style="color:#f87171;padding:1rem;font-size:0.875rem">'
                    + esc('3D viewer failed to load.')
                    + '<br><span style="color:#94a3b8;font-size:0.75rem">' + esc(detail) + '</span></div>';
            }
        })();
    </script>
    @endscript
</x-filament-panels::page>
