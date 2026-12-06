{{-- Gemelo 3D del almacén (OLA VI, F11.4): visor Three.js CLIENTE-SIDE en el admin Filament. A la izquierda --}}
{{-- la escena 3D (envolvente del nodo + bins coloreados por ocupación); a la derecha el selector de nodo --}}
{{-- (por NOMBRE, nunca UUID), la búsqueda de producto por SKU (resalta sus bins), la leyenda, el detalle del --}}
{{-- bin clickeado y la lista de bins SIN coordenadas (no dibujables). Three.js va SELF-HOST (CERO CDN): se --}}
{{-- carga como módulo ESM vía importmap self-host y se le pasa a dismac-warehouse3d.js. SPA-safe (DismacLive). --}}
<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Escena 3D (ocupa 2/3 en escritorio). --}}
        <div class="lg:col-span-2">
            <div wire:ignore>
                <div
                    id="warehouse-3d-canvas"
                    style="height: 72vh; width: 100%; border-radius: 0.5rem; overflow: hidden; background: #0b1220;"
                ></div>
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

        // Aplica un layout nuevo a la escena y refresca la lista de bins sin coordenadas.
        const applyLayout = (layout) => {
            initialLayout = layout || { envelope: null, bins: [] };
            binDetail.innerHTML = esc(L.selectBin);
            searchResult.textContent = '';
            if (viewer) { viewer.setLayout(initialLayout); }
            renderUnplaced(initialLayout);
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
                    onBinClick: (bin) => showBin(bin),
                });
                live.onDispose(() => { if (viewer) { viewer.dispose(); viewer = null; } });
                renderUnplaced(initialLayout);
            } catch (e) {
                container.innerHTML = '<div style="color:#f87171;padding:1rem;font-size:0.875rem">'
                    + esc('3D viewer failed to load.') + '</div>';
            }
        })();
    </script>
    @endscript
</x-filament-panels::page>
