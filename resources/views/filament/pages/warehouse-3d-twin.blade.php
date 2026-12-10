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

            {{-- Controles de visualización (A1/A2): etiquetas flotantes, minimapa y modo de color (heatmap). --}}
            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" id="wh3d-toggle-labels" checked class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                    {{ __('Labels') }}
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" id="wh3d-toggle-minimap" checked class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                    {{ __('Minimap') }}
                </label>
                <label class="inline-flex items-center gap-2">
                    <span class="font-medium text-gray-600 dark:text-gray-300">{{ __('Color mode') }}:</span>
                    <select id="wh3d-color-mode" aria-label="{{ __('Color mode') }}" class="rounded-lg border-gray-300 bg-white py-1 text-xs shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100">
                        <option value="occupancy">{{ __('By occupancy') }}</option>
                        <option value="skus">{{ __('By distinct SKUs') }}</option>
                        <option value="rotation">{{ __('By rotation (ABC)') }}</option>
                        <option value="aging">{{ __('By stock age') }}</option>
                        <option value="none">{{ __('Base (by type)') }}</option>
                    </select>
                </label>
            </div>
            {{-- Leyenda simple del modo de color activo (texto, la rellena el JS). --}}
            <p id="wh3d-mode-legend" class="mt-2 text-xs text-gray-400"></p>

            {{-- Time-travel (A2): reconstruye la ocupación del almacén a una fecha/hora pasada; "Now" vuelve al --}}
            {{-- layout vivo. La marca de tiempo activa se muestra a la derecha. --}}
            <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                <label for="wh3d-time-at" class="font-medium text-gray-600 dark:text-gray-300">{{ __('Time travel') }}:</label>
                <input
                    type="datetime-local"
                    id="wh3d-time-at"
                    aria-label="{{ __('Time travel') }}"
                    class="rounded-lg border-gray-300 bg-white py-1 text-xs shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                />
                <button type="button" id="wh3d-time-now" class="rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                    {{ __('Now') }}
                </button>
                <span id="wh3d-time-label" class="italic"></span>
            </div>

            {{-- Ruta de picking animada (A2) + exportar snapshot (A4). --}}
            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" id="wh3d-toggle-route" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                    {{ __('Picking route') }}
                </label>
                <button type="button" id="wh3d-snapshot" class="rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                    {{ __('Download snapshot (PNG)') }}
                </button>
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

            {{-- Asistente de diseño (OLA VI, F11.1): solo oficina (la página es OfficeOnly). En vez de pedir --}}
            {{-- números sueltos, guía en 3 pasos: (1) elegir plantilla de tamaño, (2) elegir tamaño de --}}
            {{-- estante y pasillo con botones, (3) un clic "Build warehouse" que fija la envolvente y acomoda --}}
            {{-- los bins en una sola acción. Los campos numéricos crudos quedan en "Advanced options". --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-4">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Design assistant') }}</h3>

                {{-- Paso 1: plantilla de tamaño del almacén. Al elegir una, rellena la envolvente; "Custom" --}}
                {{-- revela las opciones avanzadas para dimensiones a medida. --}}
                <div>
                    <label for="wh3d-template" class="block text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">1.</span> {{ __('Warehouse size') }}
                    </label>
                    <select
                        id="wh3d-template"
                        aria-label="{{ __('Warehouse size') }}"
                        class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100"
                    >
                        <option value="store">{{ __('Small store') }} · 8 × 6 × 4 m</option>
                        <option value="agency">{{ __('Agency') }} · 12 × 10 × 5 m</option>
                        <option value="dc" selected>{{ __('Distribution center') }} · 25 × 40 × 8 m</option>
                        <option value="custom">{{ __('Custom size…') }}</option>
                    </select>
                </div>

                {{-- Paso 2: tamaño de estante y ancho de pasillo con botones (sin números). Marcan aria-pressed. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">2.</span> {{ __('Shelf size') }}
                    </p>
                    <div class="mt-1 grid grid-cols-3 gap-2" role="group" aria-label="{{ __('Shelf size') }}">
                        <button type="button" data-binsize="small" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Small') }}</button>
                        <button type="button" data-binsize="medium" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Medium') }}</button>
                        <button type="button" data-binsize="large" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Large') }}</button>
                    </div>
                    <p class="mt-3 text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Aisle width') }}</p>
                    <div class="mt-1 grid grid-cols-3 gap-2" role="group" aria-label="{{ __('Aisle width') }}">
                        <button type="button" data-aisle="narrow" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Narrow') }}</button>
                        <button type="button" data-aisle="normal" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Normal') }}</button>
                        <button type="button" data-aisle="wide" class="wh3d-chip rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Wide') }}</button>
                    </div>
                </div>

                {{-- Paso 3: un solo botón hace todo (envolvente + acomodar bins). --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">3.</span> {{ __('Build it') }}
                    </p>
                    <button type="button" id="wh3d-quick-build" class="mt-1 w-full rounded-lg bg-primary-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">
                        {{ __('Build warehouse') }}
                    </button>
                    <p id="wh3d-quick-hint" class="mt-2 text-xs text-gray-400"></p>
                    <p id="wh3d-unplaced-count" class="mt-1 text-xs text-gray-400"></p>
                </div>

                {{-- Opciones avanzadas: los campos numéricos exactos (envolvente + grilla) para quien los quiera. --}}
                <details class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <summary class="cursor-pointer text-xs font-medium uppercase tracking-wide text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">{{ __('Advanced options') }}</summary>

                    {{-- Envolvente del nodo: ancho/fondo/alto + punto de salida opcional. --}}
                    <div class="mt-3">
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
                        <button type="button" id="wh3d-save-envelope" class="mt-2 w-full rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                            {{ __('Save envelope') }}
                        </button>
                    </div>

                    {{-- Generador automático de la grilla de bins sin coordenadas. --}}
                    <div class="mt-3 border-t border-gray-100 pt-3 dark:border-white/10">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Auto-generate bin grid') }}</p>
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
                        <button type="button" id="wh3d-auto-layout" class="mt-2 w-full rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                            {{ __('Generate grid') }}
                        </button>
                    </div>

                    {{-- Edición manual de un bin: elegir por código (buscable con datalist) o clic en el 3D. --}}
                    <div class="mt-3 border-t border-gray-100 pt-3 dark:border-white/10">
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
                        {{-- Tipo físico del bin: cómo se dibuja en 3D (estantería abierta, estante bajo o armario cerrado). --}}
                        <label class="mt-2 block text-xs text-gray-500 dark:text-gray-400">{{ __('Type') }}
                            <select id="wh3d-bin-kind" aria-label="{{ __('Type') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100">
                                <option value="rack">{{ __('Rack (open shelving)') }}</option>
                                <option value="shelf">{{ __('Shelf (low open)') }}</option>
                                <option value="cabinet">{{ __('Cabinet (closed)') }}</option>
                            </select>
                        </label>
                        <button type="button" id="wh3d-save-bin" class="mt-2 w-full rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                            {{ __('Save bin') }}
                        </button>
                    </div>
                </details>
            </div>

            {{-- Importar el mapa del almacén desde Excel/CSV: cada fila es una ubicación (bin). Da de alta las --}}
            {{-- nuevas y las posiciona si traen pos_x/pos_y/pos_z. La forma más rápida de armar todo el layout --}}
            {{-- (pasillos + racks + bins) sin teclear número por número. --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Import warehouse map') }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Upload a .csv or .xlsx with your locations. Each row is one bin; positions are in meters.') }}</p>
                <label for="wh3d-map-file" class="sr-only">{{ __('Import warehouse map') }}</label>
                <input
                    id="wh3d-map-file"
                    type="file"
                    wire:model="mapFile"
                    accept=".csv,.xlsx"
                    aria-label="{{ __('Import warehouse map') }}"
                    class="block w-full text-xs text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-200 file:px-3 file:py-2 file:text-xs file:font-medium file:text-gray-700 hover:file:bg-gray-300 dark:text-gray-300 dark:file:bg-white/10 dark:file:text-gray-200"
                />
                <div class="flex gap-2">
                    <button type="button" id="wh3d-import-map" class="flex-1 rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-700">
                        {{ __('Import map') }}
                    </button>
                    <button type="button" wire:click="downloadTemplate" class="shrink-0 rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                        {{ __('Download template') }}
                    </button>
                </div>
                <p id="wh3d-import-hint" class="text-xs text-gray-400"></p>
                <p class="text-xs text-gray-400">{{ __('Columns: code, zone, aisle, rack, bin, kind (rack/shelf/cabinet), pos_x, pos_y, pos_z, dim_w, dim_d, dim_h, max_weight_kg, max_volume_m3.') }}</p>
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
        const binKind = document.getElementById('wh3d-bin-kind');
        const saveBinBtn = document.getElementById('wh3d-save-bin');

        // Asistente de diseño: plantilla de tamaño + presets de estante/pasillo + botón de un clic.
        const templateSel = document.getElementById('wh3d-template');
        const quickBuildBtn = document.getElementById('wh3d-quick-build');
        const quickHint = document.getElementById('wh3d-quick-hint');
        const binSizeChips = Array.from(document.querySelectorAll('[data-binsize]'));
        const aisleChips = Array.from(document.querySelectorAll('[data-aisle]'));

        // Importación de mapa (Excel/CSV): el archivo sube por wire:model; este botón dispara la importación.
        const importBtn = document.getElementById('wh3d-import-map');
        const importHint = document.getElementById('wh3d-import-hint');

        // Controles de visualización (A1/A2): etiquetas, minimapa, modo de color y su leyenda.
        const toggleLabels = document.getElementById('wh3d-toggle-labels');
        const toggleMinimap = document.getElementById('wh3d-toggle-minimap');
        const colorModeSel = document.getElementById('wh3d-color-mode');
        const modeLegend = document.getElementById('wh3d-mode-legend');

        // Time-travel (A2), ruta de picking (A2) y snapshot (A4).
        const timeAt = document.getElementById('wh3d-time-at');
        const timeNowBtn = document.getElementById('wh3d-time-now');
        const timeLabel = document.getElementById('wh3d-time-label');
        const toggleRoute = document.getElementById('wh3d-toggle-route');
        const snapshotBtn = document.getElementById('wh3d-snapshot');

        // Plantillas de envolvente (metros); la salida se pone al centro del frente (x = ancho/2, y = 0).
        const ENV_TEMPLATES = {
            store: { width: 8, depth: 6, height: 4 },
            agency: { width: 12, depth: 10, height: 5 },
            dc: { width: 25, depth: 40, height: 8 },
        };
        // Presets de estante (ancho/fondo/alto, metros) y de ancho de pasillo (metros).
        const BIN_SIZES = {
            small: { w: 0.8, d: 0.8, h: 1.0 },
            medium: { w: 1.0, d: 1.0, h: 1.5 },
            large: { w: 1.2, d: 1.2, h: 2.0 },
        };
        const AISLES = { narrow: 1.5, normal: 2.0, wide: 3.0 };
        let selectedBinSize = 'medium';
        let selectedAisle = 'normal';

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
            building: @js(__('Building…')),
            quickHint: @js(__('Sets the warehouse size and arranges the existing locations into a grid.')),
            importing: @js(__('Importing…')),
            type: @js(__('Type')),
            kindRack: @js(__('Rack (open shelving)')),
            kindShelf: @js(__('Shelf (low open)')),
            kindCabinet: @js(__('Cabinet (closed)')),
            contents: @js(__('Contents')),
            noContents: @js(__('No stock in this bin.')),
            legendOccupancy: @js(__('Color shows occupancy: green empty, amber partial, red full.')),
            legendSkus: @js(__('Color shows variety: lighter few SKUs, darker many SKUs.')),
            legendBase: @js(__('Neutral color by location type.')),
            legendRotation: @js(__('Color shows picking rotation: red A (high), amber B, green C (low), grey none.')),
            legendAging: @js(__('Color shows stock age: lighter recent, darker red older.')),
            liveNow: @js(__('Live (now)')),
            atLabel: @js(__('As of :when')),
        };

        // Etiqueta legible del tipo de bin (estantería/estante/armario).
        const kindLabel = (kind) => ({ rack: L.kindRack, shelf: L.kindShelf, cabinet: L.kindCabinet }[kind] || L.kindRack);

        // Escapa texto para el HTML inyectado (los datos vienen del servidor, pero evitamos romper el markup).
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[c]);

        const num = (v, suffix) => (typeof v === 'number' ? (v + (suffix ? ' ' + suffix : '')) : '—');

        let viewer = null;

        // Rellena el panel de detalle a partir de un bin del layout: ocupación (unidades, SKUs distintos,
        // volumen usado/máximo, peso máximo), código/ruta y la LISTA de contenido (nombre · SKU · cantidad;
        // REGLA DURA: nunca "bulto", siempre nombre + SKU).
        const showBin = (bin) => {
            let html =
                '<dl class="space-y-1">'
                + row(L.code, esc(bin.code) + (bin.path_label ? ' <span class="text-gray-400">· ' + esc(bin.path_label) + '</span>' : ''))
                + row(L.type, esc(kindLabel(bin.kind)))
                + row(L.occupiedUnits, esc(num(bin.occupied_qty, L.units)))
                + row(L.distinctSkus, esc(num(bin.distinct_skus)))
                + row(L.usedVolume, esc(num(bin.used_volume_m3, L.m3)) + ' / ' + esc(num(bin.max_volume_m3, L.m3)))
                + row(L.maxWeight, esc(num(bin.max_weight_kg, L.kg)))
                + '</dl>';
            const contents = Array.isArray(bin.contents) ? bin.contents : [];
            if (contents.length) {
                html += '<h4 class="mt-3 mb-1 text-xs font-semibold uppercase tracking-wide text-gray-400">'
                    + esc(L.contents) + '</h4>'
                    + '<ul class="max-h-40 space-y-1 overflow-y-auto text-sm">';
                contents.forEach((c) => {
                    const name = esc(c.name || c.sku || '—');
                    const sku = esc(c.sku || '—');
                    const qty = (typeof c.qty === 'number')
                        ? ' <span class="text-gray-400">· ' + c.qty + ' ' + esc(L.units) + '</span>'
                        : '';
                    html += '<li class="text-gray-700 dark:text-gray-200">' + name
                        + ' <span class="text-gray-400">· ' + sku + '</span>' + qty + '</li>';
                });
                html += '</ul>';
            } else {
                html += '<p class="mt-2 text-xs text-gray-400">' + esc(L.noContents) + '</p>';
            }
            binDetail.innerHTML = html;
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
            if (binKind) { binKind.value = bin.kind || 'rack'; }
        };

        // Si el nodo YA tiene envolvente, la plantilla pasa a "Custom" para no pisar sus medidas reales.
        const syncTemplateState = (layout) => {
            const env = (layout && layout.envelope) || null;
            if (templateSel && env && typeof env.width === 'number' && env.width > 0) {
                templateSel.value = 'custom';
            }
        };

        // Refresca todo el panel de edición con el layout vigente.
        const refreshEditPanel = (layout) => {
            fillEnvelopeForm(layout);
            refreshBinCodes(layout);
            syncTemplateState(layout);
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
            // Cambiar de nodo vuelve al estado VIVO (descarta cualquier time-travel del nodo anterior).
            if (timeAt) { timeAt.value = ''; }
            live.call(() => $wire.layout(currentNodeId), (layout) => {
                applyLayout(layout);
                if (typeof setTimeLabel === 'function') { setTimeLabel(''); }
            });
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
                kind: binKind ? binKind.value : null,
            }), (layout) => applyLayout(layout));
        };

        saveEnvBtn && saveEnvBtn.addEventListener('click', onSaveEnvelope);
        autoLayoutBtn && autoLayoutBtn.addEventListener('click', onAutoLayout);
        saveBinBtn && saveBinBtn.addEventListener('click', onSaveBin);
        // Al elegir un código en el datalist, prefill del formulario del bin.
        binPicker && binPicker.addEventListener('change', () => fillBinForm(binByCode[(binPicker.value || '').trim()]));

        // --- Asistente de diseño (one-click) ---

        // Marca el chip activo (aria-pressed + estilo primario) dentro de un grupo.
        const paintChips = (chips, value, attr) => {
            chips.forEach((c) => {
                const on = c.getAttribute(attr) === value;
                c.setAttribute('aria-pressed', on ? 'true' : 'false');
                c.classList.toggle('bg-primary-600', on);
                c.classList.toggle('text-white', on);
                c.classList.toggle('border-primary-600', on);
            });
        };
        paintChips(binSizeChips, selectedBinSize, 'data-binsize');
        paintChips(aisleChips, selectedAisle, 'data-aisle');
        if (quickHint) { quickHint.textContent = L.quickHint; }

        binSizeChips.forEach((c) => c.addEventListener('click', () => {
            selectedBinSize = c.getAttribute('data-binsize');
            paintChips(binSizeChips, selectedBinSize, 'data-binsize');
        }));
        aisleChips.forEach((c) => c.addEventListener('click', () => {
            selectedAisle = c.getAttribute('data-aisle');
            paintChips(aisleChips, selectedAisle, 'data-aisle');
        }));

        // Vuelca una plantilla de tamaño en los campos de envolvente (los avanzados quedan sincronizados).
        const applyTemplateToEnvelope = (key) => {
            const t = ENV_TEMPLATES[key];
            if (!t) { return; }
            envWidth.value = t.width;
            envDepth.value = t.depth;
            envHeight.value = t.height;
            envExitX.value = t.width / 2;
            envExitY.value = 0;
        };
        templateSel && templateSel.addEventListener('change', () => {
            if (templateSel.value !== 'custom') { applyTemplateToEnvelope(templateSel.value); }
        });

        // Un clic: fija la envolvente (plantilla o campos avanzados si "custom") y, en cadena, acomoda los
        // bins sin coordenadas con el tamaño de estante y el pasillo elegidos. Dos comandos, una acción.
        const onQuickBuild = () => {
            if (templateSel && templateSel.value !== 'custom') { applyTemplateToEnvelope(templateSel.value); }
            const bs = BIN_SIZES[selectedBinSize] || BIN_SIZES.medium;
            const aisle = AISLES[selectedAisle] != null ? AISLES[selectedAisle] : 2.0;
            if (quickBuildBtn) { quickBuildBtn.disabled = true; }
            if (quickHint) { quickHint.textContent = L.building; }
            const done = () => {
                if (quickBuildBtn) { quickBuildBtn.disabled = false; }
                if (quickHint) { quickHint.textContent = L.quickHint; }
            };
            live.call(() => $wire.saveEnvelope({
                width: val(envWidth), depth: val(envDepth), height: val(envHeight),
                exit_x: val(envExitX), exit_y: val(envExitY),
            }), (layout) => {
                applyLayout(layout);
                live.call(() => $wire.autoLayout({
                    bin_width: bs.w, bin_depth: bs.d, bin_height: bs.h,
                    gap: 0.1, aisle: aisle, margin: 1.0,
                }), (layout2) => { applyLayout(layout2); done(); });
            });
        };
        quickBuildBtn && quickBuildBtn.addEventListener('click', onQuickBuild);

        // Importar el mapa: el archivo ya subió por wire:model al elegirlo; aquí se procesa en el servidor y
        // se repinta con el layout resultante. Deshabilita el botón mientras corre.
        const onImportMap = () => {
            if (importBtn) { importBtn.disabled = true; }
            if (importHint) { importHint.textContent = L.importing; }
            live.call(() => $wire.importMap(), (layout) => {
                applyLayout(layout);
                if (importBtn) { importBtn.disabled = false; }
                if (importHint) { importHint.textContent = ''; }
            });
        };
        importBtn && importBtn.addEventListener('click', onImportMap);

        // --- Controles de visualización (A1/A2/A4) ---
        // Actualiza la leyenda de color según el modo elegido.
        const MODE_LEGEND = {
            occupancy: L.legendOccupancy, skus: L.legendSkus, none: L.legendBase,
            rotation: L.legendRotation, aging: L.legendAging,
        };
        const updateModeLegend = () => {
            if (modeLegend) { modeLegend.textContent = MODE_LEGEND[colorModeSel ? colorModeSel.value : 'occupancy'] || ''; }
        };
        updateModeLegend();
        toggleLabels && toggleLabels.addEventListener('change', () => { if (viewer) { viewer.setLabels(toggleLabels.checked); } });
        toggleMinimap && toggleMinimap.addEventListener('change', () => { if (viewer) { viewer.setMinimap(toggleMinimap.checked); } });
        colorModeSel && colorModeSel.addEventListener('change', () => {
            if (viewer) { viewer.setColorMode(colorModeSel.value); }
            updateModeLegend();
        });

        // --- Time-travel (A2) ---
        // Marca de tiempo visible del estado mostrado (vivo o una fecha pasada).
        const setTimeLabel = (iso) => {
            if (!timeLabel) { return; }
            if (!iso) { timeLabel.textContent = L.liveNow; return; }
            // Formato legible en la zona horaria local del navegador.
            const d = new Date(iso);
            const when = isNaN(d.getTime()) ? iso : d.toLocaleString();
            timeLabel.textContent = L.atLabel.replace(':when', when);
        };
        setTimeLabel('');

        // Debounce para no spamear al servidor mientras se arrastra el selector de fecha/hora.
        let timeTimer = null;
        const onTimeTravel = () => {
            const v = timeAt ? timeAt.value : '';
            if (!v) { return; }
            // datetime-local es hora LOCAL; se envía como ISO8601 (UTC) al backend.
            const iso = new Date(v).toISOString();
            if (timeTimer) { clearTimeout(timeTimer); }
            timeTimer = setTimeout(() => {
                live.call(() => $wire.layoutAt(currentNodeId, iso), (layout) => {
                    applyLayout(layout);
                    setTimeLabel(iso);
                });
            }, 400);
        };
        // Vuelve al layout VIVO (ahora): limpia el selector y repide el layout actual.
        const onNow = () => {
            if (timeTimer) { clearTimeout(timeTimer); }
            if (timeAt) { timeAt.value = ''; }
            live.call(() => $wire.layout(currentNodeId), (layout) => {
                applyLayout(layout);
                setTimeLabel('');
            });
        };
        timeAt && timeAt.addEventListener('input', onTimeTravel);
        timeNowBtn && timeNowBtn.addEventListener('click', onNow);

        // --- Ruta de picking (A2) + snapshot (A4) ---
        toggleRoute && toggleRoute.addEventListener('change', () => { if (viewer) { viewer.setPickingRoute(toggleRoute.checked); } });
        snapshotBtn && snapshotBtn.addEventListener('click', () => { if (viewer) { viewer.snapshot(); } });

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
                // Sincroniza el visor con los controles de la vista (etiquetas/minimapa/modo de color).
                if (toggleLabels) { viewer.setLabels(toggleLabels.checked); }
                if (toggleMinimap) { viewer.setMinimap(toggleMinimap.checked); }
                if (colorModeSel) { viewer.setColorMode(colorModeSel.value); }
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
