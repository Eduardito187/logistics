{{-- Gemelo 3D del almacén (OLA VI, F11.4): visor Three.js CLIENTE-SIDE en el admin Filament. A la izquierda --}}
{{-- la escena 3D (envolvente del nodo + bins coloreados por ocupación); a la derecha el selector de nodo --}}
{{-- (por NOMBRE, nunca UUID), la búsqueda de producto por SKU (resalta sus bins), la leyenda, el detalle del --}}
{{-- bin clickeado y la lista de bins SIN coordenadas (no dibujables). Three.js va SELF-HOST (CERO CDN): se --}}
{{-- carga como módulo ESM vía importmap self-host y se le pasa a dismac-warehouse3d.js. SPA-safe (DismacLive). --}}
<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Escena 3D (ocupa 2/3 en escritorio). --}}
        <div class="lg:col-span-2">
            <div wire:ignore style="position: relative;">
                <div
                    id="warehouse-3d-canvas"
                    style="height: 72vh; width: 100%; border-radius: 0.5rem; overflow: hidden; background: #0b1220;"
                ></div>
                {{-- Aviso cuando el nodo no tiene layout dibujable (envolvente/bins). No bloquea el ratón para --}}
                {{-- que OrbitControls siga funcionando sobre la cuadrícula base. --}}
                <div
                    id="warehouse-3d-empty"
                    style="position:absolute; inset:0; display:none; align-items:center; justify-content:center; pointer-events:none; text-align:center; padding:1rem;"
                >
                    <span style="background:rgba(15,23,42,.78); color:#e5e7eb; border:1px solid rgba(148,163,184,.35); border-radius:.5rem; padding:.6rem .9rem; font-size:.85rem; max-width:24rem;"></span>
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Rotate, zoom and pan with the mouse.') }}</p>

            {{-- Leyenda de ocupación. --}}
            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                <span class="font-medium text-gray-600 dark:text-gray-300">{{ __('Occupancy') }}:</span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#16a34a;"></span>
                    {{ __('Empty') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#f59e0b;"></span>
                    {{ __('Partial') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#e2231a;"></span>
                    {{ __('Full') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#38bdf8;"></span>
                    {{ __('Highlighted') }}
                </span>
                <span class="inline-flex items-center gap-2">
                    <span style="display:inline-block;width:12px;height:12px;border-radius:9999px;background:#2563eb;"></span>
                    {{ __('Exit') }}
                </span>
            </div>
        </div>

        {{-- Panel lateral (ocupa 1/3): nodo, búsqueda de SKU, detalle del bin y bins sin coordenadas. --}}
        <div class="lg:col-span-1 space-y-4">
            {{-- Selector de nodo (por NOMBRE). Lista desplegable accesible: id + aria-label; nativamente operable por teclado. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <label for="warehouse-3d-node" class="block text-xs font-medium uppercase tracking-wide text-gray-400">
                    {{ __('Node') }}
                </label>
                <select
                    id="warehouse-3d-node"
                    aria-label="{{ __('Node') }}"
                    class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                >
                    @forelse ($nodeOptions as $id => $name)
                        <option value="{{ $id }}" @selected($id === $nodeId)>{{ $name }}</option>
                    @empty
                        <option value="">{{ __('No node selected.') }}</option>
                    @endforelse
                </select>

                {{-- Búsqueda de producto por SKU: resalta los bins con stock de ese SKU en el nodo. --}}
                <label for="warehouse-3d-sku" class="mt-4 block text-xs font-medium uppercase tracking-wide text-gray-400">
                    {{ __('Find product by SKU') }}
                </label>
                <div class="mt-1 flex gap-2">
                    <input
                        id="warehouse-3d-sku"
                        type="text"
                        aria-label="{{ __('Find product by SKU') }}"
                        class="block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                        placeholder="SKU"
                    />
                    <button
                        type="button"
                        id="warehouse-3d-search"
                        class="shrink-0 rounded-lg bg-primary-600 px-3 py-2 text-xs font-medium text-white hover:bg-primary-700"
                    >
                        {{ __('Search') }}
                    </button>
                    <button
                        type="button"
                        id="warehouse-3d-clear"
                        class="shrink-0 rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200"
                    >
                        {{ __('Clear') }}
                    </button>
                </div>
                <p id="warehouse-3d-search-result" class="mt-2 text-xs text-gray-500 dark:text-gray-400"></p>
            </div>

            {{-- Editor del diseño (OLA VI, F11.1): solo oficina (la página es OfficeOnly). Define la --}}
            {{-- envolvente del nodo, AUTOGENERA la grilla de los bins sin coordenadas (un solo comando --}}
            {{-- batcheado) y corrige un bin puntual. Cada guardado despacha su comando y repinta el visor. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-4">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Edit design') }}</h3>

                {{-- (a) Envolvente del nodo: ancho/fondo/alto + punto de salida opcional. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Node envelope (meters)') }}</p>
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Width') }}
                            <input id="wh3d-env-width" type="number" step="0.1" min="0.1" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Depth') }}
                            <input id="wh3d-env-depth" type="number" step="0.1" min="0.1" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Height') }}
                            <input id="wh3d-env-height" type="number" step="0.1" min="0.1" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Exit X') }}
                            <input id="wh3d-env-exit-x" type="number" step="0.1" min="0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Exit Y') }}
                            <input id="wh3d-env-exit-y" type="number" step="0.1" min="0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                    </div>
                    <button type="button" id="wh3d-save-envelope" class="mt-2 w-full rounded-lg bg-primary-600 px-3 py-2 text-xs font-medium text-white hover:bg-primary-700">
                        {{ __('Save envelope') }}
                    </button>
                </div>

                {{-- (b) Generador automático de la grilla de bins sin coordenadas. --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Auto-generate bin grid') }}</p>
                    <p id="wh3d-unplaced-count" class="mt-1 text-xs text-gray-400"></p>
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Bin width') }}
                            <input id="wh3d-grid-w" type="number" step="0.1" min="0.1" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Bin depth') }}
                            <input id="wh3d-grid-d" type="number" step="0.1" min="0.1" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Bin height') }}
                            <input id="wh3d-grid-h" type="number" step="0.1" min="0.1" value="1.5" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Gap') }}
                            <input id="wh3d-grid-gap" type="number" step="0.1" min="0" value="0.1" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Aisle') }}
                            <input id="wh3d-grid-aisle" type="number" step="0.1" min="0" value="2.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Margin') }}
                            <input id="wh3d-grid-margin" type="number" step="0.1" min="0" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                    </div>
                    <button type="button" id="wh3d-auto-layout" class="mt-2 w-full rounded-lg bg-primary-600 px-3 py-2 text-xs font-medium text-white hover:bg-primary-700">
                        {{ __('Generate grid') }}
                    </button>
                </div>

                {{-- (c) Edición manual de un bin: elegir por código (buscable con datalist) o clic en el 3D. --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Edit one bin') }}</p>
                    <label class="mt-2 block text-xs text-gray-500 dark:text-gray-400">{{ __('Bin code') }}
                        <input id="wh3d-bin-picker" list="wh3d-bin-codes" autocomplete="off" aria-label="{{ __('Bin code') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" placeholder="{{ __('Type or click a bin') }}" />
                        <datalist id="wh3d-bin-codes"></datalist>
                    </label>
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Pos X') }}
                            <input id="wh3d-bin-x" type="number" step="0.1" min="0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Pos Y') }}
                            <input id="wh3d-bin-y" type="number" step="0.1" min="0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Pos Z') }}
                            <input id="wh3d-bin-z" type="number" step="0.1" min="0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Width') }}
                            <input id="wh3d-bin-w" type="number" step="0.1" min="0.1" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Depth') }}
                            <input id="wh3d-bin-d" type="number" step="0.1" min="0.1" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Height') }}
                            <input id="wh3d-bin-h" type="number" step="0.1" min="0.1" value="1.0" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                    </div>
                    <button type="button" id="wh3d-save-bin" class="mt-2 w-full rounded-lg bg-primary-600 px-3 py-2 text-xs font-medium text-white hover:bg-primary-700">
                        {{ __('Save bin') }}
                    </button>
                </div>
            </div>

            {{-- Detalle del bin clickeado. Lo rellena el JS. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Bin detail') }}</h3>
                <div id="warehouse-3d-bin-detail" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Select a bin to see its detail.') }}
                </div>
            </div>

            {{-- Bins SIN coordenadas: no se dibujan en 3D; se listan para que se vea que les faltan coords. --}}
            <div
                id="warehouse-3d-unplaced"
                class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900"
            >
                {{-- Contenido inyectado por JS. --}}
            </div>
        </div>
    </div>

    @assets
        {{-- CERO CDN: importmap SELF-HOST para resolver el specifier "three" que importa OrbitControls, apuntando --}}
        {{-- SOLO a asset('vendor/three/...'). Debe estar antes de cualquier import de módulos (va en @assets, una vez). --}}
        <script type="importmap">
            {
                "imports": {
                    "three": "{{ asset('vendor/three/three.module.min.js') }}"
                }
            }
        </script>
        {{-- Ciclo de vida SPA (libera la escena al navegar) y el motor 3D (script clásico global; recibe THREE). --}}
        <script src="{{ asset('js/dismac-live.js') }}"></script>
        <script src="{{ asset('js/dismac-warehouse3d.js') }}"></script>
    @endassets

    @script
    <script>
        const container = document.getElementById('warehouse-3d-canvas');
        const nodeSelect = document.getElementById('warehouse-3d-node');
        const skuInput = document.getElementById('warehouse-3d-sku');
        const searchBtn = document.getElementById('warehouse-3d-search');
        const clearBtn = document.getElementById('warehouse-3d-clear');
        const searchResult = document.getElementById('warehouse-3d-search-result');
        const binDetail = document.getElementById('warehouse-3d-bin-detail');
        const unplacedBox = document.getElementById('warehouse-3d-unplaced');
        const emptyBox = document.getElementById('warehouse-3d-empty');

        // Editor del diseño (F11.1): envolvente, generador de grilla y edición de un bin.
        const envWidth = document.getElementById('wh3d-env-width');
        const envDepth = document.getElementById('wh3d-env-depth');
        const envHeight = document.getElementById('wh3d-env-height');
        const envExitX = document.getElementById('wh3d-env-exit-x');
        const envExitY = document.getElementById('wh3d-env-exit-y');
        const saveEnvBtn = document.getElementById('wh3d-save-envelope');
        const gridW = document.getElementById('wh3d-grid-w');
        const gridD = document.getElementById('wh3d-grid-d');
        const gridH = document.getElementById('wh3d-grid-h');
        const gridGap = document.getElementById('wh3d-grid-gap');
        const gridAisle = document.getElementById('wh3d-grid-aisle');
        const gridMargin = document.getElementById('wh3d-grid-margin');
        const autoLayoutBtn = document.getElementById('wh3d-auto-layout');
        const unplacedCount = document.getElementById('wh3d-unplaced-count');
        const binPicker = document.getElementById('wh3d-bin-picker');
        const binCodes = document.getElementById('wh3d-bin-codes');
        const binX = document.getElementById('wh3d-bin-x');
        const binY = document.getElementById('wh3d-bin-y');
        const binZ = document.getElementById('wh3d-bin-z');
        const binW = document.getElementById('wh3d-bin-w');
        const binD = document.getElementById('wh3d-bin-d');
        const binH = document.getElementById('wh3d-bin-h');
        const saveBinBtn = document.getElementById('wh3d-save-bin');

        // Mapa código → bin del layout actual (para resolver la edición manual por código).
        let binByCode = {};

        // ¿El layout no tiene nada dibujable en 3D (ni envolvente con dimensiones ni bins con coordenadas)?
        const isEmptyLayout = (layout) => {
            const env = layout && layout.envelope;
            const hasEnv = !!env && typeof env.width === 'number' && env.width > 0
                && typeof env.depth === 'number' && env.depth > 0
                && typeof env.height === 'number' && env.height > 0;
            const bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            const hasPlaced = bins.some((b) => typeof b.pos_x === 'number' && typeof b.pos_y === 'number' && typeof b.pos_z === 'number');
            return !hasEnv && !hasPlaced;
        };

        // Muestra/oculta el aviso "este nodo aún no tiene layout" sobre la cuadrícula base.
        const updateEmptyState = (layout) => {
            if (!emptyBox) { return; }
            const span = emptyBox.querySelector('span');
            if (span && !span.textContent) { span.textContent = L.noLayout; }
            emptyBox.style.display = isEmptyLayout(layout) ? 'flex' : 'none';
        };

        // Sesión en vivo: corta el bucle de render y libera Three.js al salir con navegación SPA.
        const live = window.DismacLive.session({ el: container, component: $wire.__instance });

        // Datos iniciales (primitivos) para el primer pintado.
        let currentNodeId = @js($nodeId);
        let initialLayout = @js($initialLayout);

        // URLs SELF-HOST de los módulos ESM (asset() = mismo origen; NUNCA un CDN).
        const threeUrl = @js(asset('vendor/three/three.module.min.js'));
        const orbitUrl = @js(asset('vendor/three/OrbitControls.js'));

        // Etiquetas (inglés; traducidas por es.json). Se usan en el detalle y la lista inyectados por JS.
        const L = {
            code: @js(__('Code')),
            location: @js(__('Location')),
            occupiedUnits: @js(__('Occupied units')),
            distinctSkus: @js(__('Distinct SKUs')),
            capacity: @js(__('Capacity')),
            maxWeight: @js(__('Max weight')),
            maxVolume: @js(__('Max volume')),
            usedVolume: @js(__('Used volume')),
            unplacedTitle: @js(__('Unplaced bins (no coordinates)')),
            unplacedHint: @js(__('These bins have no coordinates yet and are not drawn in 3D.')),
            noStock: @js(__('No bins with stock for this SKU in this node.')),
            foundOne: @js(__('Highlighted 1 location for this SKU.')),
            foundMany: @js(__('Highlighted :count locations for this SKU.')),
            noLayout: @js(__('No layout for this node yet.')),
            kg: @js(__('kg')),
            m3: @js(__('m³')),
            units: @js(__('units')),
            selectBin: @js(__('Select a bin to see its detail.')),
            unplacedCount: @js(__(':count bins have no coordinates yet.')),
            allPlaced: @js(__('All bins have coordinates.')),
        };

        // Escapa texto para el HTML inyectado (los datos vienen del servidor, pero evitamos romper el markup).
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[c]);

        const num = (v, suffix) => (typeof v === 'number' ? (v + (suffix ? ' ' + suffix : '')) : '—');

        let viewer = null;

        // Rellena el panel de detalle a partir de un bin del layout.
        const showBin = (bin) => {
            binDetail.innerHTML =
                '<dl class="space-y-1">'
                + row(L.code, esc(bin.code) + (bin.path_label ? ' <span class="text-gray-400">· ' + esc(bin.path_label) + '</span>' : ''))
                + row(L.occupiedUnits, esc(num(bin.occupied_qty, L.units)))
                + row(L.distinctSkus, esc(num(bin.distinct_skus)))
                + row(L.maxWeight, esc(num(bin.max_weight_kg, L.kg)))
                + row(L.maxVolume, esc(num(bin.max_volume_m3, L.m3)))
                + row(L.usedVolume, esc(num(bin.used_volume_m3, L.m3)))
                + '</dl>';
        };
        const row = (k, v) =>
            '<div class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">' + esc(k)
            + '</dt><dd class="font-medium text-gray-800 dark:text-gray-100 text-right">' + v + '</dd></div>';

        // Lista los bins sin coordenadas de un layout (no dibujables en 3D).
        const renderUnplaced = (layout) => {
            const bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            const unplaced = bins.filter((b) => b.pos_x == null || b.pos_y == null || b.pos_z == null);
            if (!unplaced.length) { unplacedBox.innerHTML = ''; return; }
            let html = '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">'
                + esc(L.unplacedTitle) + ' (' + unplaced.length + ')</h3>'
                + '<p class="mt-1 text-xs text-gray-400">' + esc(L.unplacedHint) + '</p>'
                + '<ul class="mt-2 max-h-48 space-y-1 overflow-y-auto text-sm">';
            unplaced.forEach((b) => {
                html += '<li class="text-gray-700 dark:text-gray-200">' + esc(b.code)
                    + (b.path_label ? ' <span class="text-gray-400">· ' + esc(b.path_label) + '</span>' : '') + '</li>';
            });
            html += '</ul>';
            unplacedBox.innerHTML = html;
        };

        // Valor numérico de un input (NaN → vacío); helper para armar los payloads del editor.
        const val = (el) => {
            const v = el && el.value !== '' ? Number(el.value) : null;
            return (v === null || Number.isNaN(v)) ? null : v;
        };

        // Prefill del formulario de envolvente desde el layout (vacío si el nodo no tiene envolvente).
        const fillEnvelopeForm = (layout) => {
            const env = (layout && layout.envelope) || null;
            envWidth.value = env && typeof env.width === 'number' ? env.width : '';
            envDepth.value = env && typeof env.depth === 'number' ? env.depth : '';
            envHeight.value = env && typeof env.height === 'number' ? env.height : '';
            envExitX.value = env && typeof env.exit_x === 'number' ? env.exit_x : '';
            envExitY.value = env && typeof env.exit_y === 'number' ? env.exit_y : '';
        };

        // Reconstruye el datalist de códigos y el mapa código → bin; actualiza el contador de sin-colocar.
        const refreshBinCodes = (layout) => {
            const bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            binByCode = {};
            let options = '';
            let unplaced = 0;
            bins.forEach((b) => {
                binByCode[b.code] = b;
                options += '<option value="' + esc(b.code) + '"></option>';
                if (b.pos_x == null || b.pos_y == null || b.pos_z == null) { unplaced += 1; }
            });
            binCodes.innerHTML = options;
            unplacedCount.textContent = unplaced > 0
                ? L.unplacedCount.replace(':count', String(unplaced))
                : L.allPlaced;
        };

        // Prefill del formulario de un bin desde su objeto (clic en 3D o selección por código).
        const fillBinForm = (bin) => {
            if (!bin) { return; }
            binPicker.value = bin.code || '';
            binX.value = typeof bin.pos_x === 'number' ? bin.pos_x : '';
            binY.value = typeof bin.pos_y === 'number' ? bin.pos_y : '';
            binZ.value = typeof bin.pos_z === 'number' ? bin.pos_z : '';
            binW.value = typeof bin.dim_w === 'number' ? bin.dim_w : (binW.value || 1.0);
            binD.value = typeof bin.dim_d === 'number' ? bin.dim_d : (binD.value || 1.0);
            binH.value = typeof bin.dim_h === 'number' ? bin.dim_h : (binH.value || 1.0);
        };

        // Refresca todo el panel de edición con el layout vigente.
        const refreshEditPanel = (layout) => {
            fillEnvelopeForm(layout);
            refreshBinCodes(layout);
        };

        // Aplica un layout nuevo a la escena y refresca la lista de bins sin coordenadas y el editor.
        const applyLayout = (layout) => {
            initialLayout = layout || { envelope: null, bins: [] };
            binDetail.innerHTML = esc(L.selectBin);
            searchResult.textContent = '';
            if (viewer) { viewer.setLayout(initialLayout); }
            renderUnplaced(initialLayout);
            updateEmptyState(initialLayout);
            refreshEditPanel(initialLayout);
        };

        // Cambia de nodo: pide el layout al servidor por el QueryBus y repinta.
        const onNodeChange = () => {
            currentNodeId = nodeSelect.value;
            if (viewer) { viewer.clearHighlight(); }
            live.call(() => $wire.layout(currentNodeId), (layout) => applyLayout(layout));
        };

        // Busca el SKU y resalta sus bins con stock en el nodo actual.
        const onSearch = () => {
            const sku = (skuInput.value || '').trim();
            if (!sku) { return; }
            live.call(() => $wire.locateSku(currentNodeId, sku), (locations) => {
                const list = Array.isArray(locations) ? locations : [];
                if (!list.length) {
                    if (viewer) { viewer.clearHighlight(); }
                    searchResult.textContent = L.noStock;
                    return;
                }
                if (viewer) { viewer.highlight(list.map((x) => x.location_id)); }
                searchResult.textContent = list.length === 1
                    ? L.foundOne
                    : L.foundMany.replace(':count', String(list.length));
            });
        };

        const onClear = () => {
            skuInput.value = '';
            searchResult.textContent = '';
            if (viewer) { viewer.clearHighlight(); }
        };

        nodeSelect && nodeSelect.addEventListener('change', onNodeChange);
        searchBtn && searchBtn.addEventListener('click', onSearch);
        clearBtn && clearBtn.addEventListener('click', onClear);
        skuInput && skuInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { onSearch(); } });

        // Guardar la envolvente del nodo → SetNodeLayout; repinta con el layout que devuelve el servidor.
        const onSaveEnvelope = () => {
            live.call(() => $wire.saveEnvelope({
                width: val(envWidth), depth: val(envDepth), height: val(envHeight),
                exit_x: val(envExitX), exit_y: val(envExitY),
            }), (layout) => applyLayout(layout));
        };

        // Autogenerar la grilla de los bins sin coordenadas → AutoLayoutNodeBins (un solo batch).
        const onAutoLayout = () => {
            live.call(() => $wire.autoLayout({
                bin_width: val(gridW), bin_depth: val(gridD), bin_height: val(gridH),
                gap: val(gridGap), aisle: val(gridAisle), margin: val(gridMargin),
            }), (layout) => applyLayout(layout));
        };

        // Guardar la geometría de un bin → SetLocationGeometry (resuelve el bin por código).
        const onSaveBin = () => {
            const bin = binByCode[(binPicker.value || '').trim()];
            if (!bin) { return; }
            live.call(() => $wire.saveBinGeometry({
                location_id: bin.location_id,
                pos_x: val(binX), pos_y: val(binY), pos_z: val(binZ),
                dim_w: val(binW), dim_d: val(binD), dim_h: val(binH),
            }), (layout) => applyLayout(layout));
        };

        saveEnvBtn && saveEnvBtn.addEventListener('click', onSaveEnvelope);
        autoLayoutBtn && autoLayoutBtn.addEventListener('click', onAutoLayout);
        saveBinBtn && saveBinBtn.addEventListener('click', onSaveBin);
        // Al elegir un código en el datalist, prefill del formulario del bin.
        binPicker && binPicker.addEventListener('change', () => fillBinForm(binByCode[(binPicker.value || '').trim()]));

        // Carga Three.js SELF-HOST como módulo ESM (import dinámico; el importmap resuelve "three") y monta la
        // escena. Si la página se cerró mientras cargaban los módulos, no se monta nada.
        (async () => {
            try {
                const THREE = await import(threeUrl);
                if (!live.alive) { return; }
                const orbit = await import(orbitUrl);
                if (!live.alive) { return; }
                viewer = window.DismacWarehouse3D.mount({
                    THREE,
                    OrbitControls: orbit.OrbitControls,
                    container,
                    layout: initialLayout,
                    // Clic en un bin: muestra su detalle Y lo carga en el editor manual para corregirlo.
                    onBinClick: (bin) => { showBin(bin); fillBinForm(bin); },
                });
                live.onDispose(() => { if (viewer) { viewer.dispose(); viewer = null; } });
                renderUnplaced(initialLayout);
                updateEmptyState(initialLayout);
                refreshEditPanel(initialLayout);
            } catch (e) {
                container.innerHTML = '<div style="color:#f87171;padding:1rem;font-size:0.875rem">'
                    + esc('3D viewer failed to load.') + '</div>';
            }
        })();
    </script>
    @endscript
</x-filament-panels::page>
