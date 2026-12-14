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
                        <option value="reserved">{{ __('By reservations') }}</option>
                        <option value="overcapacity">{{ __('By over-capacity') }}</option>
                        <option value="discrepancy">{{ __('By count discrepancy') }}</option>
                        <option value="barcode">{{ __('By missing barcode') }}</option>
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
            {{-- Diff del time-travel (GW-013): compara el instante mostrado contra el estado VIVO y resalta qué --}}
            {{-- bins ganaron stock (verde), lo perdieron (rojo) o cambiaron (azul). Solo útil con una fecha activa. --}}
            <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" id="wh3d-toggle-diff" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                    {{ __('Compare with now') }}
                </label>
                <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#0aac23;"></span>{{ __('Gained') }}</span>
                <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#dc3c3d;"></span>{{ __('Lost') }}</span>
                <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#257de0;"></span>{{ __('Changed') }}</span>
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

            {{-- MÓDULO XR (XR-001/002/003): inmersión AR/VR. Bloque TOLERANTE y feature-detectado por --}}
            {{-- navigator.xr: estos botones arrancan OCULTOS y sólo se muestran si el dispositivo soporta la --}}
            {{-- sesión correspondiente (ver public/js/xr/*). Sin soporte, la vista queda en el 3D normal. --}}
            <div id="wh3d-xr-block" class="mt-3 hidden flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                <span class="font-medium uppercase tracking-wide text-gray-400">{{ __('Immersive (XR)') }}</span>
                <button type="button" id="wh3d-xr-vr" class="hidden rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                    {{ __('Enter VR walk-through') }}
                </button>
                <button type="button" id="wh3d-xr-ar" class="hidden rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                    {{ __('View in AR (tablet)') }}
                </button>
                <button type="button" id="wh3d-xr-pick" class="hidden rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">
                    {{ __('AR guided picking') }}
                </button>
            </div>

            {{-- Ola 2 — Profundidad del gemelo: pisos/niveles (GW-003), cámaras + tour (GW-008) y mediciones + --}}
            {{-- corte (GW-010). Operables por teclado (botones nativos, checkboxes y sliders). --}}
            <div class="mt-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Depth tools') }}</h3>

                {{-- GW-003: control de pisos (niveles Z). El JS inyecta un checkbox por nivel; el slider los --}}
                {{-- "explota" (separa) para ver dentro del almacén multi-piso. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Floors / levels') }}</p>
                    <div id="wh3d-levels" class="mt-1 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400" role="group" aria-label="{{ __('Floors / levels') }}"></div>
                    <label class="mt-2 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Explode floors') }}
                        <input type="range" id="wh3d-explode" min="0" max="6" step="0.5" value="0" aria-label="{{ __('Explode floors') }}" class="flex-1" />
                    </label>
                </div>

                {{-- GW-008: vistas guardadas + tour animado + enlace a la vista (deep-link por querystring). --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Saved cameras') }}</p>
                    <div class="mt-1 flex flex-wrap gap-2" role="group" aria-label="{{ __('Saved cameras') }}">
                        <button type="button" data-wh3d-view="plan" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Plan') }}</button>
                        <button type="button" data-wh3d-view="iso" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Isometric') }}</button>
                        <button type="button" data-wh3d-view="aisle" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Aisle') }}</button>
                        <button type="button" data-wh3d-view="front" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Front') }}</button>
                        <button type="button" id="wh3d-tour" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Play tour') }}</button>
                        <button type="button" id="wh3d-copy-view" class="rounded-lg bg-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Copy link to view') }}</button>
                    </div>
                    <p id="wh3d-view-hint" class="mt-1 text-xs text-gray-400"></p>
                </div>

                {{-- GW-010: medir distancia entre dos bins y plano de corte (ver el interior de un rack). --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Measure & section') }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" id="wh3d-toggle-measure" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                            {{ __('Measure distance') }}
                        </label>
                        <span id="wh3d-measure-result" class="italic"></span>
                    </div>
                    <label class="mt-2 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                        <input type="checkbox" id="wh3d-toggle-clip" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                        {{ __('Section plane (height)') }}
                        <input type="range" id="wh3d-clip-height" min="0" max="10" step="0.1" value="10" aria-label="{{ __('Section plane (height)') }}" class="flex-1" />
                    </label>
                </div>

                {{-- GW-004: leyenda de tipos de rack (sale del dato `kind`). --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Rack type') }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                        <span>{{ __('Rack (selective, open)') }}</span>
                        <span>· {{ __('Shelf (low, back panel)') }}</span>
                        <span>· {{ __('Cabinet (closed)') }}</span>
                    </div>
                </div>
            </div>

            {{-- Ola 3 — Explorar y simular: animaciones de operación (GW-006) + avatares de piso (GW-007) por
                 demo o por la señal en vivo warehouse.scene_updated; recorrido en primera persona (GW-009);
                 comparar dos instantes A/B (GW-013, complementa "Compare with now"); e import de un modelo glTF
                 del edificio real (GW-016). Bloque NUEVO: agrega controles, no reescribe los de arriba. --}}
            <div class="mt-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Explore & simulate') }}</h3>

                {{-- GW-009: recorrido en primera persona (caminar por los pasillos). --}}
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" id="wh3d-walk" class="rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-700">{{ __('Walk through (first person)') }}</button>
                    <span id="wh3d-walk-hint" class="text-xs text-gray-400">{{ __('Move with WASD, look with the mouse; on touch use the joystick and drag to look. Press Esc to exit.') }}</span>
                </div>

                {{-- GW-006/007: animaciones de operación y avatares (modo demo; se alimentan de la señal en vivo
                     warehouse.scene_updated cuando el socket está disponible). --}}
                <div class="flex flex-wrap items-center gap-4 border-t border-gray-100 pt-3 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" id="wh3d-ops-demo" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                        {{ __('Operation animations (demo)') }}
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" id="wh3d-avatars-demo" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800" />
                        {{ __('Staff & forklifts (demo)') }}
                    </label>
                    <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:9999px;background:#14b8a6;"></span>{{ __('Picker') }}</span>
                    <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#f59e0b;"></span>{{ __('Forklift') }}</span>
                </div>

                {{-- GW-013: comparar dos instantes A vs B del mismo nodo (usa el endpoint de escena con ?at=). --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Compare two moments (A vs B)') }}</p>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Moment A') }}
                            <input type="datetime-local" id="wh3d-diff-a" aria-label="{{ __('Moment A') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white py-1 text-xs shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Moment B') }}
                            <input type="datetime-local" id="wh3d-diff-b" aria-label="{{ __('Moment B') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white py-1 text-xs shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <button type="button" id="wh3d-diff-compare" class="rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Compare A/B') }}</button>
                        <button type="button" id="wh3d-diff-clear" class="rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Clear comparison') }}</button>
                        <span id="wh3d-diff-ab-result" class="text-xs italic text-gray-400"></span>
                    </div>
                </div>

                {{-- GW-016: import de un modelo glTF del edificio (capa de referencia semitransparente). SOLO glTF
                     (.glb/.gltf); IFC/DWG quedan fuera de alcance (convertir a glTF antes). --}}
                <div class="border-t border-gray-100 pt-3 dark:border-white/10">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ __('Reference model (glTF)') }}</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Upload a .glb or .gltf model to overlay the real building. Only glTF is supported (convert IFC/DWG first).') }}</p>
                    <label for="wh3d-cad-file" class="sr-only">{{ __('Reference model (glTF)') }}</label>
                    <input type="file" id="wh3d-cad-file" accept=".glb,.gltf" aria-label="{{ __('Reference model (glTF)') }}" class="mt-2 block w-full text-xs text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-200 file:px-3 file:py-2 file:text-xs file:font-medium file:text-gray-700 hover:file:bg-gray-300 dark:text-gray-300 dark:file:bg-white/10 dark:file:text-gray-200" />
                    <label class="mt-2 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Opacity') }}
                        <input type="range" id="wh3d-cad-opacity" min="0.1" max="1" step="0.05" value="0.5" aria-label="{{ __('Opacity') }}" class="flex-1" />
                    </label>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <button type="button" id="wh3d-cad-clear" class="rounded-lg bg-gray-200 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Clear model') }}</button>
                        <span id="wh3d-cad-hint" class="text-xs italic text-gray-400"></span>
                    </div>
                </div>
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
                {{-- FEFO (GW-012): vuela y resalta el bin con el stock MÁS ANTIGUO del SKU (lo que debe salir --}}
                {{-- primero). Usa oldest_stock_at como proxy sin fecha de vencimiento por lote. --}}
                <button
                    type="button"
                    id="warehouse-3d-fefo"
                    class="mt-2 w-full rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200"
                >
                    {{ __('Fly to oldest stock (FEFO)') }}
                </button>
                <p id="warehouse-3d-search-result" class="mt-2 text-xs text-gray-500 dark:text-gray-400"></p>
            </div>

            {{-- Asistente de diseño (OLA VI, F11.1): solo oficina (la página es OfficeOnly). En vez de pedir --}}
            {{-- números sueltos, guía en 3 pasos: (1) elegir plantilla de tamaño, (2) elegir tamaño de --}}
            {{-- estante y pasillo con botones, (3) un clic "Build warehouse" que fija la envolvente y acomoda --}}
            {{-- los bins en una sola acción. Los campos numéricos crudos quedan en "Advanced options". --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-4">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Warehouse designer') }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Draw your warehouse from the top: paint rack cells, leave aisles empty, set the exit. Each cell is one rack bay.') }}</p>

                {{-- Paso 1: tamaño de la grilla en MÓDULOS (celdas) + alto (niveles). La envolvente en metros se --}}
                {{-- calcula sola. Cambiar estos números redimensiona el lienzo conservando lo dibujado. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">1.</span> {{ __('Grid size') }}
                    </p>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Width (cells)') }}
                            <input id="wh3d-bp-cols" type="number" step="1" min="1" max="60" value="12" aria-label="{{ __('Width (cells)') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Depth (cells)') }}
                            <input id="wh3d-bp-rows" type="number" step="1" min="1" max="60" value="8" aria-label="{{ __('Depth (cells)') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Cell size (m)') }}
                            <input id="wh3d-bp-cell" type="number" step="0.1" min="0.3" value="1.2" aria-label="{{ __('Cell size (m)') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                        <label class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Levels (high)') }}
                            <input id="wh3d-bp-levels" type="number" step="1" min="1" max="10" value="3" aria-label="{{ __('Levels (high)') }}" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" />
                        </label>
                    </div>
                </div>

                {{-- Paso 2: herramienta de dibujo. Rack = pintar estantería; Aisle = pasillo (borra); Exit = fija --}}
                {{-- la salida. Click/arrastrar pinta; el click derecho SIEMPRE borra. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">2.</span> {{ __('Draw') }}
                    </p>
                    <div class="mt-1 grid grid-cols-4 gap-2" role="group" aria-label="{{ __('Drawing tool') }}">
                        <button type="button" data-bptool="rack" class="wh3d-tool rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Rack') }}</button>
                        <button type="button" data-bptool="aisle" class="wh3d-tool rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Aisle') }}</button>
                        <button type="button" data-bptool="exit" class="wh3d-tool rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Exit') }}</button>
                        {{-- GW-015: herramienta de selección por rectángulo (arrastrar marca un área para duplicar/alinear). --}}
                        <button type="button" data-bptool="select" class="wh3d-tool rounded-lg border border-gray-300 px-2 py-2 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-white/10 dark:text-gray-300 dark:hover:bg-white/5">{{ __('Select') }}</button>
                    </div>

                    {{-- Lienzo de planta (vista cenital). El JS lo dimensiona y dibuja; captura clic/arrastre. --}}
                    <div class="mt-2 overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-gray-950">
                        <canvas id="wh3d-blueprint" role="img" aria-label="{{ __('Warehouse floor plan') }}" style="display:block; width:100%; touch-action:none; cursor:crosshair;"></canvas>
                    </div>

                    {{-- Leyenda del plano: qué es cada color + atajo de borrado. --}}
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-gray-500 dark:text-gray-400">
                        <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#e2231a;"></span>{{ __('Rack') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#1f2937;border:1px solid #475569;"></span>{{ __('Aisle') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span style="display:inline-block;width:12px;height:12px;border-radius:9999px;background:#2563eb;"></span>{{ __('Exit') }}</span>
                        <span class="italic">{{ __('Right-click to erase.') }}</span>
                    </div>
                </div>

                {{-- Paso 3: acciones rápidas + construir. "Build in 3D" materializa ubicaciones reales. --}}
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400">3.</span> {{ __('Build it') }}
                    </p>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        <button type="button" id="wh3d-bp-fill" class="rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Auto racks') }}</button>
                        <button type="button" id="wh3d-bp-clear" class="rounded-lg bg-gray-200 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Clear plan') }}</button>
                    </div>

                    {{-- GW-015 — Editor pro: deshacer/rehacer, duplicar la selección y alinearla a los bordes. Con --}}
                    {{-- la herramienta "Select" se arrastra un rectángulo; estas acciones operan sobre esa selección. --}}
                    <div class="mt-2 grid grid-cols-4 gap-2" role="group" aria-label="{{ __('Pro editor') }}">
                        <button type="button" id="wh3d-bp-undo" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Undo') }}</button>
                        <button type="button" id="wh3d-bp-redo" title="{{ __('Redo') }}" aria-label="{{ __('Redo') }}" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Redo') }}</button>
                        <button type="button" id="wh3d-bp-dup" title="{{ __('Duplicate selection') }}" aria-label="{{ __('Duplicate selection') }}" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Duplicate') }}</button>
                        <button type="button" id="wh3d-bp-selclear" title="{{ __('Clear selection') }}" aria-label="{{ __('Clear selection') }}" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Deselect') }}</button>
                    </div>
                    <div class="mt-2 grid grid-cols-4 gap-2" role="group" aria-label="{{ __('Align selection') }}">
                        <button type="button" data-bpalign="left" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Align L') }}</button>
                        <button type="button" data-bpalign="right" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Align R') }}</button>
                        <button type="button" data-bpalign="top" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Align T') }}</button>
                        <button type="button" data-bpalign="bottom" class="rounded-lg bg-gray-200 px-2 py-2 text-xs font-medium text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-gray-200">{{ __('Align B') }}</button>
                    </div>

                    <button type="button" id="wh3d-bp-build" class="mt-2 w-full rounded-lg bg-primary-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">
                        {{ __('Build in 3D') }}
                    </button>
                    <p id="wh3d-bp-hint" class="mt-2 text-xs text-gray-400"></p>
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

            {{-- Anotaciones / pins (GW-011): una nota corta anclada a un bin, con pin 3D sobre el bin. Se --}}
            {{-- persiste liviano (tabla aditiva warehouse_bin_annotations, dato PRESENTACIONAL del visor). --}}
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-3">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Annotations') }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Click a bin, write a short note, and pin it to the scene.') }}</p>
                <p id="wh3d-annot-target" class="text-xs text-gray-400">{{ __('No bin selected.') }}</p>
                <label for="wh3d-annot-body" class="sr-only">{{ __('Annotation') }}</label>
                <textarea id="wh3d-annot-body" rows="2" aria-label="{{ __('Annotation') }}" class="block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-800 dark:text-gray-100" placeholder="{{ __('e.g. check count discrepancy') }}"></textarea>
                <button type="button" id="wh3d-annot-add" class="w-full rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-700">
                    {{ __('Add annotation') }}
                </button>
                <div id="wh3d-annot-list" class="space-y-1 text-sm"></div>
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
        {{-- Cache-busting self-host (CERO CDN: mismo origen, solo ?v=<mtime>): fuerza al navegador a rebajar el --}}
        {{-- JS cuando el archivo cambia. asset() por sí solo NO versiona → el navegador servía JS viejo. --}}
        @php($assetV = fn (string $p): string => asset($p).'?v='.(@filemtime(public_path($p)) ?: 0))
        {{-- CERO CDN: importmap SELF-HOST. Resuelve el specifier "three" y el addon "three/addons/controls/ --}}
        {{-- OrbitControls.js" que importa el NÚCLEO 3D (dismac-three-core.js), apuntando SOLO a --}}
        {{-- asset('vendor/three/...'). Debe ir antes de cualquier import de módulos (en @assets, una vez). --}}
        <script type="importmap">
            {
                "imports": {
                    "three": "{{ $assetV('vendor/three/three.module.min.js') }}",
                    "three/addons/controls/OrbitControls.js": "{{ $assetV('vendor/three/OrbitControls.js') }}",
                    "three/addons/webxr/VRButton.js": "{{ $assetV('vendor/three/VRButton.js') }}",
                    "three/addons/webxr/ARButton.js": "{{ $assetV('vendor/three/ARButton.js') }}"
                }
            }
        </script>
        {{-- Ciclo de vida SPA (libera la escena al navegar) y la capa de dominio del gemelo (script clásico --}}
        {{-- global; recibe el núcleo 3D ya importado). El núcleo es un módulo ESM: se importa dinámico abajo. --}}
        <script src="{{ $assetV('js/dismac-live.js') }}"></script>
        <script src="{{ $assetV('js/dismac-warehouse3d.js') }}"></script>
        {{-- Submódulos del visor (GW-006/007/009/013/016): scripts clásicos que se montan SOBRE el visor ya
             creado, vía viewer.getContext(). first-person e import glTF reciben la clase del addon self-host por
             import dinámico (PointerLockControls / GLTFLoader), CERO CDN. --}}
        <script src="{{ $assetV('js/warehouse3d/ops-animations.js') }}"></script>
        <script src="{{ $assetV('js/warehouse3d/avatars.js') }}"></script>
        <script src="{{ $assetV('js/warehouse3d/first-person.js') }}"></script>
        <script src="{{ $assetV('js/warehouse3d/time-diff.js') }}"></script>
        <script src="{{ $assetV('js/warehouse3d/cad-import.js') }}"></script>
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

        // Diseñador visual (vista de planta): tamaño de grilla en celdas + lienzo 2D + herramientas.
        const bpCols = document.getElementById('wh3d-bp-cols');
        const bpRows = document.getElementById('wh3d-bp-rows');
        const bpCell = document.getElementById('wh3d-bp-cell');
        const bpLevels = document.getElementById('wh3d-bp-levels');
        const bpCanvas = document.getElementById('wh3d-blueprint');
        const bpFillBtn = document.getElementById('wh3d-bp-fill');
        const bpClearBtn = document.getElementById('wh3d-bp-clear');
        const bpBuildBtn = document.getElementById('wh3d-bp-build');
        const bpHint = document.getElementById('wh3d-bp-hint');
        const bpToolBtns = Array.from(document.querySelectorAll('[data-bptool]'));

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
        // Buscador FEFO (GW-012) y diff de time-travel (GW-013).
        const fefoBtn = document.getElementById('warehouse-3d-fefo');
        const toggleDiff = document.getElementById('wh3d-toggle-diff');

        // Ola 2 — profundidad: pisos (GW-003), cámaras/tour (GW-008), medición/corte (GW-010), anotaciones (GW-011).
        const levelsBox = document.getElementById('wh3d-levels');
        const explodeRange = document.getElementById('wh3d-explode');
        const viewBtns = Array.from(document.querySelectorAll('[data-wh3d-view]'));
        const tourBtn = document.getElementById('wh3d-tour');
        const copyViewBtn = document.getElementById('wh3d-copy-view');
        const viewHint = document.getElementById('wh3d-view-hint');
        const toggleMeasure = document.getElementById('wh3d-toggle-measure');
        const measureResult = document.getElementById('wh3d-measure-result');
        const toggleClip = document.getElementById('wh3d-toggle-clip');
        const clipHeight = document.getElementById('wh3d-clip-height');
        const annotTarget = document.getElementById('wh3d-annot-target');
        const annotBody = document.getElementById('wh3d-annot-body');
        const annotAddBtn = document.getElementById('wh3d-annot-add');
        const annotList = document.getElementById('wh3d-annot-list');

        // Editor pro (GW-015): deshacer/rehacer, duplicar y alinear la selección del plano.
        const bpUndoBtn = document.getElementById('wh3d-bp-undo');
        const bpRedoBtn = document.getElementById('wh3d-bp-redo');
        const bpDupBtn = document.getElementById('wh3d-bp-dup');
        const bpSelClearBtn = document.getElementById('wh3d-bp-selclear');
        const bpAlignBtns = Array.from(document.querySelectorAll('[data-bpalign]'));

        // Instante de time-travel activo (ISO) o '' si el estado mostrado es el VIVO. Lo usan el diff y la limpieza.
        let activeTimeIso = '';

        // Estado del diseñador (vista de planta): grilla en celdas, celdas de rack marcadas (Set "col,row"),
        // celda de salida y herramienta activa. El lienzo se redibuja desde este estado.
        const bp = {
            cols: 12,
            rows: 8,
            cell: 1.2,
            levels: 3,
            racks: new Set(),   // claves "col,row" de las celdas marcadas como rack
            exit: null,         // { col, row } o null
            tool: 'rack',       // 'rack' | 'aisle' | 'exit' | 'select'
            sel: new Set(),     // GW-015: claves "col,row" seleccionadas (multiselección)
        };

        // GW-015 — pilas de deshacer/rehacer del diseñador. Cada entrada es una instantánea {racks, exit}.
        let bpUndo = [];
        let bpRedo = [];
        const BP_HISTORY_MAX = 60;
        // Estado del arrastre de selección por rectángulo (null salvo durante el arrastre con la herramienta "Select").
        let bpDragStart = null;
        let bpDragCur = null;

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
        // Anotaciones iniciales del nodo (GW-011) y el bin seleccionado (para anclar una nota nueva).
        let annotationsList = @js($initialAnnotations);
        let currentBinId = '';

        // URL SELF-HOST del NÚCLEO 3D reutilizable (módulo ESM; resuelve three/OrbitControls por el importmap).
        // asset() = mismo origen; NUNCA un CDN. Con ?v=<mtime> para no servir un núcleo viejo cacheado.
        const coreUrl = @js(asset('js/three-core/dismac-three-core.js').'?v='.(@filemtime(public_path('js/three-core/dismac-three-core.js')) ?: 0));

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
            legendReserved: @js(__('Color shows reservations: blue has reservations, red dangling (reserved over stock), grey none.')),
            legendOvercapacity: @js(__('Color shows over-capacity: red over its volume limit, grey within limits.')),
            legendDiscrepancy: @js(__('Color shows count discrepancy (last 30 days): orange flagged, grey none.')),
            legendBarcode: @js(__('Color shows barcode gaps: amber holds a SKU with no barcode, grey none.')),
            liveNow: @js(__('Live (now)')),
            atLabel: @js(__('As of :when')),
            noWebgl: @js(__('3D is not available on this device. Showing the location list.')),
            twoDMode: @js(__('3D is unavailable on this browser — showing a 2D top-down plan.')),
            minimapAria: @js(__('Warehouse minimap')),
            foundOldest: @js(__('Flew to the oldest stock for this SKU.')),
            noOldest: @js(__('No positioned stock for this SKU to fly to.')),
            diffSummary: @js(__('Compared with now: :gained gained, :lost lost, :changed changed.')),
            diffNeedsTime: @js(__('Pick a time first, then compare with now.')),
            // Ola 2 — profundidad.
            levelLabel: @js(__('Floor :n')),
            singleFloor: @js(__('This node has a single floor.')),
            measureHint: @js(__('Click two bins to measure the distance between them.')),
            measureResult: @js(__('Distance: :m m')),
            viewCopied: @js(__('Link to this view copied to the clipboard.')),
            viewCopyFailed: @js(__('Could not copy the link; copy it from the address bar.')),
            annotSelected: @js(__('Bin: :code')),
            annotNoBin: @js(__('No bin selected.')),
            annotNone: @js(__('No annotations for this node yet.')),
            annotResolve: @js(__('Resolve')),
            annotDelete: @js(__('Delete')),
            annotFly: @js(__('Fly')),
            annotOpen: @js(__('Open')),
            annotDone: @js(__('Resolved')),
            selectionCount: @js(__(':n cells selected')),
            // MÓDULO XR (XR-001/002/003): textos de las vistas inmersivas (en inglés; es.json los traduce).
            xrClose: @js(__('Close')),
            xrVrTitle: @js(__('VR warehouse walk-through')),
            xrVrHint: @js(__('Put on your headset and press Enter VR. Left stick moves, right stick turns.')),
            xrVrInSession: @js(__('Walking the warehouse. Left stick moves, right stick turns.')),
            xrArTitle: @js(__('AR warehouse (tablet)')),
            xrArHint: @js(__('Tap Start AR, then point at the floor and tap to place the warehouse.')),
            xrArPlacedHint: @js(__('Warehouse placed. Colors show bin occupancy.')),
            xrArNoHitTest: @js(__('Surface detection is not available; move the device slowly.')),
            xrArUnavailable: @js(__('AR is not available on this device.')),
            xrArAlt: @js(__('Augmented reality model of the warehouse digital twin')),
            xrPickTitle: @js(__('AR guided picking')),
            xrPickArHint: @js(__('Tap Start AR, point at the floor and tap to anchor the warehouse.')),
            xrPickNext: @js(__('Next pick: :code (:n)')),
            xrPickConfirm: @js(__('Confirm pick')),
            xrPickDone: @js(__('Picking list complete.')),
            xrPickDemo: @js(__('Demo')),
            xrPickNoAr: @js(__('AR is not supported here; showing an on-screen guide instead.')),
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

        // Refresca todo el panel de edición (opciones avanzadas) con el layout vigente.
        const refreshEditPanel = (layout) => {
            fillEnvelopeForm(layout);
            refreshBinCodes(layout);
        };

        // Hook opcional que corre al aplicar un layout (lo usa el diseñador de planta para resincronizarse al
        // cambiar de nodo). Se asigna más abajo; nulo hasta entonces.
        let onLayoutApplied = null;

        // Aplica un layout nuevo a la escena y refresca la lista de bins sin coordenadas y el editor.
        const applyLayout = (layout) => {
            initialLayout = layout || { envelope: null, bins: [] };
            binDetail.innerHTML = esc(L.selectBin);
            searchResult.textContent = '';
            if (viewer) { viewer.setLayout(initialLayout); }
            renderUnplaced(initialLayout);
            updateEmptyState(initialLayout);
            refreshEditPanel(initialLayout);
            // Ola 2: reconstruye el control de pisos, el rango del corte y reancla los pins de anotaciones.
            syncDepthControls(initialLayout);
            applyAnnotations();
            if (typeof onLayoutApplied === 'function') { onLayoutApplied(initialLayout); }
        };

        // GW-003/010 — reconstruye el control de pisos (un checkbox por nivel) y ajusta el máximo del slider de
        // corte a la altura de la envolvente. Deriva los niveles del visor (que los calcula desde pos_z).
        const syncDepthControls = (layout) => {
            if (!levelsBox) { return; }
            const count = viewer ? viewer.getLevelCount() : 1;
            levelsBox.innerHTML = '';
            if (count <= 1) {
                const span = document.createElement('span');
                span.className = 'italic';
                span.textContent = L.singleFloor;
                levelsBox.appendChild(span);
            } else {
                for (let i = 0; i < count; i++) {
                    const id = 'wh3d-level-' + i;
                    const label = document.createElement('label');
                    label.className = 'inline-flex items-center gap-1.5';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = true;
                    cb.id = id;
                    cb.dataset.level = String(i);
                    cb.className = 'rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-800';
                    cb.addEventListener('change', onLevelToggle);
                    const span = document.createElement('span');
                    span.textContent = L.levelLabel.replace(':n', String(i + 1));
                    label.appendChild(cb);
                    label.appendChild(span);
                    levelsBox.appendChild(label);
                }
            }
            // Corte: el máximo es la altura de la envolvente (o un fallback), empezando "sin cortar" (tope).
            const env = layout && layout.envelope;
            const maxH = (env && typeof env.height === 'number' && env.height > 0) ? env.height : 10;
            if (clipHeight) {
                clipHeight.max = String(Math.ceil(maxH));
                clipHeight.value = String(Math.ceil(maxH));
            }
            if (toggleClip) { toggleClip.checked = false; }
            if (viewer) { viewer.setClip(false, maxH); }
        };

        // Pisos visibles → al visor. Si están todos marcados, se pasa null (todos) para no colapsar ninguno.
        const onLevelToggle = () => {
            if (!viewer || !levelsBox) { return; }
            const boxes = Array.from(levelsBox.querySelectorAll('input[type=checkbox]'));
            const checked = boxes.filter((b) => b.checked).map((b) => Number(b.dataset.level));
            viewer.setVisibleLevels(checked.length === boxes.length ? null : checked);
        };

        // Cambia de nodo: pide el layout al servidor por el QueryBus y repinta.
        const onNodeChange = () => {
            currentNodeId = nodeSelect.value;
            if (viewer) { viewer.clearHighlight(); viewer.clearDiff(); }
            // Cambiar de nodo vuelve al estado VIVO (descarta cualquier time-travel/diff del nodo anterior).
            if (timeAt) { timeAt.value = ''; }
            activeTimeIso = '';
            if (toggleDiff) { toggleDiff.checked = false; }
            // Cambiar de nodo descarta la selección de bin y recarga las anotaciones del nodo nuevo.
            currentBinId = '';
            if (annotTarget) { annotTarget.textContent = L.annotNoBin; }
            live.call(() => $wire.layout(currentNodeId), (layout) => {
                applyLayout(layout);
                if (typeof setTimeLabel === 'function') { setTimeLabel(''); }
                // GW-002: refresca los flags de salud por bin para el nodo nuevo.
                loadBinMetrics(currentNodeId);
                // GW-011: recarga las anotaciones del nodo nuevo.
                loadAnnotations(currentNodeId);
            });
        };

        // ── GW-011: anotaciones / pins ──────────────────────────────────────────────────────────────────────
        // Pasa la lista vigente al visor (pins) y repinta el panel.
        const applyAnnotations = () => {
            if (viewer) { viewer.setAnnotations(Array.isArray(annotationsList) ? annotationsList : []); }
            renderAnnotations();
        };

        // Recarga las anotaciones del nodo desde el servidor y reaplica.
        const loadAnnotations = (nodeId) => {
            if (!nodeId) { annotationsList = []; applyAnnotations(); return; }
            live.call(() => $wire.binAnnotations(nodeId), (list) => {
                annotationsList = Array.isArray(list) ? list : [];
                applyAnnotations();
            });
        };

        // Pinta la lista de anotaciones: estado, texto y acciones (volar / resolver / borrar).
        const renderAnnotations = () => {
            if (!annotList) { return; }
            const list = Array.isArray(annotationsList) ? annotationsList : [];
            if (!list.length) {
                annotList.innerHTML = '<p class="text-xs text-gray-400">' + esc(L.annotNone) + '</p>';
                return;
            }
            // Código legible del bin por location_id (del layout) para no mostrar UUIDs.
            const codeById = {};
            (Array.isArray(initialLayout.bins) ? initialLayout.bins : []).forEach((b) => { codeById[b.location_id] = b.code; });
            let html = '';
            list.forEach((a) => {
                const badge = a.status === 'done' ? L.annotDone : L.annotOpen;
                const code = esc(codeById[a.location_id] || '—');
                html += '<div class="rounded-lg border border-gray-200 p-2 dark:border-white/10">'
                    + '<div class="flex items-center justify-between gap-2">'
                    + '<span class="font-medium text-gray-700 dark:text-gray-200">' + code + '</span>'
                    + '<span class="text-xs text-gray-400">' + esc(badge) + '</span></div>'
                    + '<p class="mt-1 text-xs text-gray-600 dark:text-gray-300">' + esc(a.body) + '</p>'
                    + '<div class="mt-1 flex gap-2 text-xs">'
                    + '<button type="button" data-annot-fly="' + esc(a.location_id) + '" class="text-primary-600 hover:underline">' + esc(L.annotFly) + '</button>'
                    + (a.status === 'done' ? '' : '<button type="button" data-annot-resolve="' + esc(a.id) + '" class="text-gray-500 hover:underline">' + esc(L.annotResolve) + '</button>')
                    + '<button type="button" data-annot-delete="' + esc(a.id) + '" class="text-red-600 hover:underline">' + esc(L.annotDelete) + '</button>'
                    + '</div></div>';
            });
            annotList.innerHTML = html;
            annotList.querySelectorAll('[data-annot-fly]').forEach((el) => el.addEventListener('click', () => {
                const id = el.getAttribute('data-annot-fly');
                if (viewer) { viewer.highlight([id]); viewer.flyTo([id]); }
            }));
            annotList.querySelectorAll('[data-annot-resolve]').forEach((el) => el.addEventListener('click', () => {
                live.call(() => $wire.resolveBinAnnotation(el.getAttribute('data-annot-resolve')), (newList) => {
                    annotationsList = Array.isArray(newList) ? newList : [];
                    applyAnnotations();
                });
            }));
            annotList.querySelectorAll('[data-annot-delete]').forEach((el) => el.addEventListener('click', () => {
                live.call(() => $wire.deleteBinAnnotation(el.getAttribute('data-annot-delete')), (newList) => {
                    annotationsList = Array.isArray(newList) ? newList : [];
                    applyAnnotations();
                });
            }));
        };

        // Agrega una anotación al bin seleccionado.
        const onAddAnnotation = () => {
            const body = (annotBody && annotBody.value || '').trim();
            if (!currentBinId || !body) { return; }
            live.call(() => $wire.saveBinAnnotation({ location_id: currentBinId, body: body }), (newList) => {
                annotationsList = Array.isArray(newList) ? newList : [];
                if (annotBody) { annotBody.value = ''; }
                applyAnnotations();
            });
        };
        annotAddBtn && annotAddBtn.addEventListener('click', onAddAnnotation);

        // GW-002: trae los flags de salud por bin del nodo y se los pasa al visor (para los modos de color por
        // salud: reservas/sobre-capacidad/discrepancia/sin-barcode). Tolerante: mapa vacío no rompe nada.
        const loadBinMetrics = (nodeId) => {
            if (!nodeId) { if (viewer) { viewer.applyMetrics({}); } return; }
            live.call(() => $wire.binMetrics(nodeId), (map) => {
                if (viewer) { viewer.applyMetrics(map && typeof map === 'object' ? map : {}); }
            });
        };

        // GW-012 — Busca (SKU con stock o código de bin), resalta los matches y VUELA la cámara al conjunto. El
        // servidor devuelve la posición de cada match (para el vuelo) y su antigüedad (para FEFO).
        const onSearch = () => {
            const q = (skuInput.value || '').trim();
            if (!q) { return; }
            live.call(() => $wire.searchLocations(currentNodeId, q), (locations) => {
                const list = Array.isArray(locations) ? locations : [];
                if (!list.length) {
                    if (viewer) { viewer.clearHighlight(); }
                    searchResult.textContent = L.noStock;
                    return;
                }
                const ids = list.map((x) => x.location_id);
                if (viewer) { viewer.highlight(ids); viewer.flyTo(ids); }
                searchResult.textContent = list.length === 1
                    ? L.foundOne
                    : L.foundMany.replace(':count', String(list.length));
            });
        };

        // GW-012 (FEFO) — vuela y resalta el bin con el stock MÁS ANTIGUO del SKU buscado (lo que debe salir
        // primero). Usa `oldest_stock_at` como proxy sin fecha de vencimiento por lote.
        const onFefo = () => {
            const q = (skuInput.value || '').trim();
            if (!q) { searchResult.textContent = L.noOldest; return; }
            live.call(() => $wire.searchLocations(currentNodeId, q), (locations) => {
                const list = (Array.isArray(locations) ? locations : [])
                    .filter((x) => x.oldest_stock_at && typeof x.pos_x === 'number');
                if (!list.length) {
                    if (viewer) { viewer.clearHighlight(); }
                    searchResult.textContent = L.noOldest;
                    return;
                }
                list.sort((a, b) => Date.parse(a.oldest_stock_at) - Date.parse(b.oldest_stock_at));
                const oldest = list[0];
                if (viewer) { viewer.highlight([oldest.location_id]); viewer.flyTo([oldest.location_id]); }
                searchResult.textContent = L.foundOldest;
            });
        };

        const onClear = () => {
            skuInput.value = '';
            searchResult.textContent = '';
            if (viewer) { viewer.clearHighlight(); }
        };

        nodeSelect && nodeSelect.addEventListener('change', onNodeChange);
        searchBtn && searchBtn.addEventListener('click', onSearch);
        fefoBtn && fefoBtn.addEventListener('click', onFefo);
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

        // --- Diseñador visual de planta (dibujar racks/pasillos y construir en 3D) ---

        // Strings del diseñador (inglés; es.json los traduce). Inline con @js(__()) como el resto de la vista.
        const STR = {
            summary: @js(__(':racks racks × :levels levels = :bins locations')),
            needRack: @js(__('Paint at least one rack cell, then build.')),
            building: @js(__('Building…')),
        };

        const bpCtx = bpCanvas ? bpCanvas.getContext('2d') : null;
        const bpKey = (c, r) => c + ',' + r;
        let bpCellPx = 24; // lado de celda en px (se recalcula según el ancho disponible).

        // Marca la herramienta activa (aria-pressed + estilo primario).
        const bpPaintTools = () => {
            bpToolBtns.forEach((b) => {
                const on = b.getAttribute('data-bptool') === bp.tool;
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                b.classList.toggle('bg-primary-600', on);
                b.classList.toggle('text-white', on);
                b.classList.toggle('border-primary-600', on);
            });
        };

        // Resumen bajo el lienzo: racks × niveles = ubicaciones, y el tamaño real en metros.
        const bpUpdateHint = () => {
            if (!bpHint) { return; }
            const racks = bp.racks.size;
            const bins = racks * bp.levels;
            const meters = (bp.cols * bp.cell).toFixed(1) + ' × ' + (bp.rows * bp.cell).toFixed(1) + ' m';
            bpHint.textContent = STR.summary
                .replace(':racks', String(racks)).replace(':levels', String(bp.levels)).replace(':bins', String(bins))
                + ' · ' + meters;
        };

        // Lee los inputs de grilla al estado y descarta celdas/salida que caigan fuera de la nueva grilla.
        const bpReadInputs = () => {
            bp.cols = Math.max(1, Math.min(60, Math.round(Number(bpCols && bpCols.value) || 12)));
            bp.rows = Math.max(1, Math.min(60, Math.round(Number(bpRows && bpRows.value) || 8)));
            bp.cell = Math.max(0.3, Number(bpCell && bpCell.value) || 1.2);
            bp.levels = Math.max(1, Math.min(10, Math.round(Number(bpLevels && bpLevels.value) || 3)));
            bp.racks.forEach((k) => {
                const p = k.split(',');
                if (Number(p[0]) >= bp.cols || Number(p[1]) >= bp.rows) { bp.racks.delete(k); }
            });
            if (bp.exit && (bp.exit.col >= bp.cols || bp.exit.row >= bp.rows)) { bp.exit = null; }
        };

        // Dimensiona el lienzo al ancho disponible (celdas cuadradas, nítido en pantallas HiDPI).
        const bpResize = () => {
            if (!bpCanvas || !bpCtx) { return; }
            const wCss = bpCanvas.clientWidth || 300;
            bpCellPx = Math.max(8, Math.floor(wCss / bp.cols));
            const hCss = bpCellPx * bp.rows;
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            bpCanvas.width = Math.floor(bp.cols * bpCellPx * dpr);
            bpCanvas.height = Math.floor(hCss * dpr);
            bpCanvas.style.height = hCss + 'px';
            bpCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
        };

        // Redibuja el plano desde el estado: fondo (pasillo), celdas de rack, grilla y la salida.
        const bpDraw = () => {
            if (!bpCtx) { return; }
            const W = bp.cols * bpCellPx;
            const H = bp.rows * bpCellPx;
            bpCtx.clearRect(0, 0, W, H);
            bpCtx.fillStyle = '#0b1220'; // pasillo (espacio vacío)
            bpCtx.fillRect(0, 0, W, H);
            bpCtx.fillStyle = '#e2231a'; // rack (rojo marca)
            bp.racks.forEach((k) => {
                const p = k.split(',');
                bpCtx.fillRect(Number(p[0]) * bpCellPx + 1, Number(p[1]) * bpCellPx + 1, bpCellPx - 2, bpCellPx - 2);
            });
            bpCtx.strokeStyle = 'rgba(148,163,184,.25)';
            bpCtx.lineWidth = 1;
            bpCtx.beginPath();
            for (let c = 0; c <= bp.cols; c++) { bpCtx.moveTo(c * bpCellPx + 0.5, 0); bpCtx.lineTo(c * bpCellPx + 0.5, H); }
            for (let r = 0; r <= bp.rows; r++) { bpCtx.moveTo(0, r * bpCellPx + 0.5); bpCtx.lineTo(W, r * bpCellPx + 0.5); }
            bpCtx.stroke();
            if (bp.exit) {
                bpCtx.fillStyle = '#2563eb';
                bpCtx.beginPath();
                bpCtx.arc((bp.exit.col + 0.5) * bpCellPx, (bp.exit.row + 0.5) * bpCellPx, Math.max(4, bpCellPx * 0.3), 0, Math.PI * 2);
                bpCtx.fill();
            }
            // GW-015: resaltado de las celdas seleccionadas (multiselección) + rectángulo de arrastre en curso.
            if (bp.sel.size) {
                bpCtx.fillStyle = 'rgba(56,189,248,.35)';
                bpCtx.strokeStyle = '#38bdf8';
                bpCtx.lineWidth = 1.5;
                bp.sel.forEach((k) => {
                    const p = k.split(',');
                    bpCtx.fillRect(Number(p[0]) * bpCellPx + 1, Number(p[1]) * bpCellPx + 1, bpCellPx - 2, bpCellPx - 2);
                    bpCtx.strokeRect(Number(p[0]) * bpCellPx + 1, Number(p[1]) * bpCellPx + 1, bpCellPx - 2, bpCellPx - 2);
                });
            }
            if (bpDragStart && bpDragCur) {
                const x0 = Math.min(bpDragStart.col, bpDragCur.col) * bpCellPx;
                const y0 = Math.min(bpDragStart.row, bpDragCur.row) * bpCellPx;
                const x1 = (Math.max(bpDragStart.col, bpDragCur.col) + 1) * bpCellPx;
                const y1 = (Math.max(bpDragStart.row, bpDragCur.row) + 1) * bpCellPx;
                bpCtx.strokeStyle = '#38bdf8';
                bpCtx.setLineDash([4, 3]);
                bpCtx.lineWidth = 1.5;
                bpCtx.strokeRect(x0 + 0.5, y0 + 0.5, x1 - x0 - 1, y1 - y0 - 1);
                bpCtx.setLineDash([]);
            }
            bpUpdateHint();
        };

        // Celda bajo el puntero (o null si cae fuera del lienzo).
        const bpCellAt = (ev) => {
            const rect = bpCanvas.getBoundingClientRect();
            const c = Math.floor((ev.clientX - rect.left) / bpCellPx);
            const r = Math.floor((ev.clientY - rect.top) / bpCellPx);
            if (c < 0 || c >= bp.cols || r < 0 || r >= bp.rows) { return null; }
            return { col: c, row: r };
        };

        // GW-015 — instantánea del plano (para deshacer/rehacer) y restauración.
        const bpTakeSnapshot = () => ({ racks: Array.from(bp.racks), exit: bp.exit ? { col: bp.exit.col, row: bp.exit.row } : null });
        const bpRestore = (snap) => {
            bp.racks = new Set(snap.racks);
            bp.exit = snap.exit ? { col: snap.exit.col, row: snap.exit.row } : null;
            // Una celda seleccionada que ya no existe como rack se descarta de la selección.
            bp.sel.forEach((k) => { if (!bp.racks.has(k)) { bp.sel.delete(k); } });
            bpDraw();
        };
        // Apila el estado ANTES de una mutación (racks/exit) para poder deshacerla; limpia la pila de rehacer.
        const bpPushUndo = () => {
            bpUndo.push(bpTakeSnapshot());
            if (bpUndo.length > BP_HISTORY_MAX) { bpUndo.shift(); }
            bpRedo = [];
        };
        const bpDoUndo = () => {
            if (!bpUndo.length) { return; }
            bpRedo.push(bpTakeSnapshot());
            bpRestore(bpUndo.pop());
        };
        const bpDoRedo = () => {
            if (!bpRedo.length) { return; }
            bpUndo.push(bpTakeSnapshot());
            bpRestore(bpRedo.pop());
        };

        // Aplica la herramienta a una celda. `erase` fuerza borrado (click derecho).
        const bpApply = (cell, erase) => {
            if (!cell) { return; }
            if (bp.tool === 'exit' && !erase) { bp.exit = { col: cell.col, row: cell.row }; bpDraw(); return; }
            const k = bpKey(cell.col, cell.row);
            if (erase || bp.tool === 'aisle') { bp.racks.delete(k); bp.sel.delete(k); } else { bp.racks.add(k); }
            bpDraw();
        };

        // GW-015 — al soltar la selección por rectángulo: marca como seleccionadas las celdas de RACK dentro del
        // rectángulo (la selección opera sobre racks existentes, para duplicarlos/alinearlos).
        const bpSelectRect = (a, b) => {
            const c0 = Math.min(a.col, b.col), c1 = Math.max(a.col, b.col);
            const r0 = Math.min(a.row, b.row), r1 = Math.max(a.row, b.row);
            bp.sel.clear();
            for (let c = c0; c <= c1; c++) {
                for (let r = r0; r <= r1; r++) {
                    const k = bpKey(c, r);
                    if (bp.racks.has(k)) { bp.sel.add(k); }
                }
            }
            if (bpHint && bp.sel.size) { bpHint.textContent = L.selectionCount.replace(':n', String(bp.sel.size)); }
        };

        let bpPainting = false;
        let bpErase = false;
        if (bpCanvas) {
            bpCanvas.addEventListener('pointerdown', (ev) => {
                ev.preventDefault();
                try { bpCanvas.setPointerCapture(ev.pointerId); } catch (e) { /* captura no soportada: se ignora */ }
                if (bp.tool === 'select') {
                    // Arrastre de selección: no muta el plano; marca un rectángulo.
                    bpDragStart = bpCellAt(ev);
                    bpDragCur = bpDragStart;
                    bpPainting = true;
                    bpDraw();
                    return;
                }
                bpPainting = true;
                bpErase = (ev.button === 2);
                bpPushUndo(); // una entrada de historial por trazo
                bpApply(bpCellAt(ev), bpErase);
            });
            bpCanvas.addEventListener('pointermove', (ev) => {
                if (!bpPainting) { return; }
                if (bp.tool === 'select') { bpDragCur = bpCellAt(ev) || bpDragCur; bpDraw(); return; }
                bpApply(bpCellAt(ev), bpErase);
            });
            const bpEnd = () => {
                if (bp.tool === 'select' && bpDragStart && bpDragCur) { bpSelectRect(bpDragStart, bpDragCur); }
                bpDragStart = null;
                bpDragCur = null;
                bpPainting = false;
                bpDraw();
            };
            bpCanvas.addEventListener('pointerup', bpEnd);
            bpCanvas.addEventListener('pointercancel', bpEnd);
            bpCanvas.addEventListener('contextmenu', (ev) => ev.preventDefault());
        }

        // GW-015 — duplica las celdas seleccionadas desplazándolas a la derecha del bloque (+ancho+1), sin pisar
        // la selección original; la nueva copia queda seleccionada. Recortado a la grilla.
        const bpDuplicateSelection = () => {
            if (!bp.sel.size) { return; }
            let maxCol = 0, minCol = bp.cols;
            bp.sel.forEach((k) => { const c = Number(k.split(',')[0]); if (c > maxCol) { maxCol = c; } if (c < minCol) { minCol = c; } });
            const shift = (maxCol - minCol) + 2; // ancho del bloque + 1 de separación
            bpPushUndo();
            const next = new Set();
            bp.sel.forEach((k) => {
                const p = k.split(',');
                const nc = Number(p[0]) + shift;
                const nr = Number(p[1]);
                if (nc < bp.cols && nr < bp.rows) { bp.racks.add(bpKey(nc, nr)); next.add(bpKey(nc, nr)); }
            });
            bp.sel = next;
            bpDraw();
        };

        // GW-015 — alinea el bloque seleccionado al borde del plano (izq/der/arriba/abajo): traslada todas las
        // celdas de la selección para que su caja contenedora toque ese borde. Idempotente si ya está pegado.
        const bpAlignSelection = (edge) => {
            if (!bp.sel.size) { return; }
            let minCol = bp.cols, maxCol = 0, minRow = bp.rows, maxRow = 0;
            bp.sel.forEach((k) => {
                const p = k.split(','); const c = Number(p[0]); const r = Number(p[1]);
                if (c < minCol) { minCol = c; } if (c > maxCol) { maxCol = c; }
                if (r < minRow) { minRow = r; } if (r > maxRow) { maxRow = r; }
            });
            let dc = 0, dr = 0;
            if (edge === 'left') { dc = -minCol; }
            else if (edge === 'right') { dc = (bp.cols - 1) - maxCol; }
            else if (edge === 'top') { dr = -minRow; }
            else if (edge === 'bottom') { dr = (bp.rows - 1) - maxRow; }
            if (dc === 0 && dr === 0) { return; }
            bpPushUndo();
            // Quita las celdas viejas y agrega las trasladadas (la selección se mueve con ellas).
            const moved = [];
            bp.sel.forEach((k) => { const p = k.split(','); moved.push({ c: Number(p[0]), r: Number(p[1]) }); bp.racks.delete(k); });
            const next = new Set();
            moved.forEach((m) => {
                const nc = m.c + dc, nr = m.r + dr;
                if (nc >= 0 && nc < bp.cols && nr >= 0 && nr < bp.rows) { bp.racks.add(bpKey(nc, nr)); next.add(bpKey(nc, nr)); }
            });
            bp.sel = next;
            bpDraw();
        };

        bpUndoBtn && bpUndoBtn.addEventListener('click', bpDoUndo);
        bpRedoBtn && bpRedoBtn.addEventListener('click', bpDoRedo);
        bpDupBtn && bpDupBtn.addEventListener('click', bpDuplicateSelection);
        bpSelClearBtn && bpSelClearBtn.addEventListener('click', () => { bp.sel.clear(); bpDraw(); });
        bpAlignBtns.forEach((b) => b.addEventListener('click', () => bpAlignSelection(b.getAttribute('data-bpalign'))));

        bpToolBtns.forEach((b) => b.addEventListener('click', () => { bp.tool = b.getAttribute('data-bptool'); bpPaintTools(); }));
        [bpCols, bpRows, bpCell, bpLevels].forEach((el) => el && el.addEventListener('change', () => { bpReadInputs(); bpResize(); bpDraw(); }));

        // "Auto racks": patrón clásico de filas de rack con pasillos intercalados + salida al frente-centro.
        bpFillBtn && bpFillBtn.addEventListener('click', () => {
            bpReadInputs();
            bpPushUndo();
            bp.racks.clear();
            bp.sel.clear();
            for (let r = 0; r < bp.rows; r++) {
                if (r % 2 === 0) { for (let c = 0; c < bp.cols; c++) { bp.racks.add(bpKey(c, r)); } }
            }
            bp.exit = { col: Math.floor(bp.cols / 2), row: bp.rows - 1 };
            bpDraw();
        });
        bpClearBtn && bpClearBtn.addEventListener('click', () => { bpPushUndo(); bp.racks.clear(); bp.sel.clear(); bp.exit = null; bpDraw(); });

        // Construir en 3D: manda el plano al servidor (crea/posiciona ubicaciones reales) y repinta. El botón
        // SIEMPRE se re-habilita (onResult y onError), así nunca queda "colgado".
        const bpBuild = () => {
            bpReadInputs();
            if (bp.racks.size === 0) { if (bpHint) { bpHint.textContent = STR.needRack; } return; }
            const rackCells = [];
            bp.racks.forEach((k) => { const p = k.split(','); rackCells.push({ col: Number(p[0]), row: Number(p[1]) }); });
            if (bpBuildBtn) { bpBuildBtn.disabled = true; }
            if (bpHint) { bpHint.textContent = STR.building; }
            const done = () => { if (bpBuildBtn) { bpBuildBtn.disabled = false; } bpUpdateHint(); };
            live.call(() => $wire.buildFromBlueprint({
                cols: bp.cols,
                rows: bp.rows,
                cell_size: bp.cell,
                levels: bp.levels,
                level_height: (val(gridH) != null && val(gridH) > 0) ? val(gridH) : 1.5,
                rack_cells: rackCells,
                exit_col: bp.exit ? bp.exit.col : null,
                exit_row: bp.exit ? bp.exit.row : null,
            }), (layout) => { applyLayout(layout); done(); }, done);
        };
        bpBuildBtn && bpBuildBtn.addEventListener('click', bpBuild);

        // Deriva el plano desde un layout ya guardado (al abrir o al cambiar de nodo): tamaño de celda del
        // primer bin, grilla desde la envolvente, celdas marcadas desde las posiciones y niveles por alturas
        // distintas. Best-effort: si el nodo no tiene layout, deja los valores por defecto.
        const bpSyncFromLayout = (layout) => {
            const env = layout && layout.envelope;
            const bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            const placed = bins.filter((b) => typeof b.pos_x === 'number' && typeof b.pos_y === 'number');
            let cell = bp.cell;
            if (placed.length && typeof placed[0].dim_w === 'number' && placed[0].dim_w > 0) { cell = placed[0].dim_w; }
            bp.cell = cell;
            if (env && typeof env.width === 'number' && env.width > 0) {
                bp.cols = Math.max(1, Math.min(60, Math.round(env.width / cell)));
                bp.rows = Math.max(1, Math.min(60, Math.round(env.depth / cell)));
            }
            bp.racks.clear();
            bp.exit = null;
            // Resincronizar desde un layout guardado descarta la selección y el historial del nodo anterior.
            bp.sel.clear();
            bpUndo = [];
            bpRedo = [];
            if (placed.length) {
                const zset = {};
                placed.forEach((b) => {
                    const c = Math.round(b.pos_x / cell);
                    const r = Math.round(b.pos_y / cell);
                    if (c >= 0 && c < bp.cols && r >= 0 && r < bp.rows) { bp.racks.add(bpKey(c, r)); }
                    if (typeof b.pos_z === 'number') { zset[Math.round(b.pos_z * 100)] = 1; }
                });
                const nlev = Object.keys(zset).length;
                if (nlev >= 1) { bp.levels = Math.min(10, nlev); }
            }
            if (env && typeof env.exit_x === 'number' && typeof env.exit_y === 'number') {
                const ec = Math.floor(env.exit_x / cell);
                const er = Math.floor(env.exit_y / cell);
                if (ec >= 0 && ec < bp.cols && er >= 0 && er < bp.rows) { bp.exit = { col: ec, row: er }; }
            }
            if (bpCols) { bpCols.value = bp.cols; }
            if (bpRows) { bpRows.value = bp.rows; }
            if (bpCell) { bpCell.value = bp.cell; }
            if (bpLevels) { bpLevels.value = bp.levels; }
            bpResize();
            bpDraw();
        };

        // Arranque del diseñador: herramienta activa, deriva del layout inicial y dibuja. Se resincroniza al
        // cambiar de nodo vía el hook onLayoutApplied.
        bpPaintTools();
        bpReadInputs();
        bpSyncFromLayout(initialLayout);
        onLayoutApplied = bpSyncFromLayout;
        if (typeof ResizeObserver === 'function' && bpCanvas) {
            new ResizeObserver(() => { bpResize(); bpDraw(); }).observe(bpCanvas);
        }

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
            reserved: L.legendReserved, overcapacity: L.legendOvercapacity,
            discrepancy: L.legendDiscrepancy, barcode: L.legendBarcode,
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
                    activeTimeIso = iso;
                    setTimeLabel(iso);
                    runDiff(); // GW-013: recomputa el diff contra ahora si está activado.
                });
            }, 400);
        };
        // Vuelve al layout VIVO (ahora): limpia el selector, el instante activo y el diff; repide el layout actual.
        const onNow = () => {
            if (timeTimer) { clearTimeout(timeTimer); }
            if (timeAt) { timeAt.value = ''; }
            activeTimeIso = '';
            if (viewer) { viewer.clearDiff(); }
            live.call(() => $wire.layout(currentNodeId), (layout) => {
                applyLayout(layout);
                setTimeLabel('');
            });
        };
        timeAt && timeAt.addEventListener('input', onTimeTravel);
        timeNowBtn && timeNowBtn.addEventListener('click', onNow);

        // GW-013 — Diff del time-travel: compara el estado MOSTRADO (un instante pasado, ya en initialLayout)
        // contra el estado VIVO y resalta por bin lo que ganó stock (verde), lo perdió (rojo) o cambió de mezcla
        // a igual cantidad (azul). Solo tiene sentido con un instante activo.
        const occByLocation = (layout) => {
            const m = {};
            const bins = (layout && Array.isArray(layout.bins)) ? layout.bins : [];
            bins.forEach((b) => {
                if (b.location_id == null) { return; }
                m[b.location_id] = {
                    qty: typeof b.occupied_qty === 'number' ? b.occupied_qty : 0,
                    skus: typeof b.distinct_skus === 'number' ? b.distinct_skus : 0,
                };
            });
            return m;
        };
        const computeDiff = (pastLayout, liveLayout) => {
            const past = occByLocation(pastLayout);
            const live2 = occByLocation(liveLayout);
            const ids = {};
            Object.keys(past).forEach((id) => { ids[id] = true; });
            Object.keys(live2).forEach((id) => { ids[id] = true; });
            const changes = [];
            let gained = 0, lost = 0, changed = 0;
            Object.keys(ids).forEach((id) => {
                const a = past[id] || { qty: 0, skus: 0 };
                const b = live2[id] || { qty: 0, skus: 0 };
                if (b.qty > a.qty) { changes.push({ location_id: id, state: 'entered' }); gained++; }
                else if (b.qty < a.qty) { changes.push({ location_id: id, state: 'left' }); lost++; }
                else if (b.skus !== a.skus) { changes.push({ location_id: id, state: 'changed' }); changed++; }
            });
            return { changes, gained, lost, changed };
        };
        const runDiff = () => {
            if (!viewer) { return; }
            if (!toggleDiff || !toggleDiff.checked) { viewer.clearDiff(); return; }
            if (!activeTimeIso) { viewer.clearDiff(); searchResult.textContent = L.diffNeedsTime; return; }
            const past = initialLayout;
            live.call(() => $wire.layout(currentNodeId), (liveLayout) => {
                const d = computeDiff(past, liveLayout);
                viewer.showDiff(d.changes);
                searchResult.textContent = L.diffSummary
                    .replace(':gained', String(d.gained)).replace(':lost', String(d.lost)).replace(':changed', String(d.changed));
            });
        };
        toggleDiff && toggleDiff.addEventListener('change', runDiff);

        // --- Ruta de picking (A2) + snapshot (A4) ---
        toggleRoute && toggleRoute.addEventListener('change', () => { if (viewer) { viewer.setPickingRoute(toggleRoute.checked); } });
        snapshotBtn && snapshotBtn.addEventListener('click', () => { if (viewer) { viewer.snapshot(); } });

        // --- GW-003: explosión de pisos ---
        explodeRange && explodeRange.addEventListener('input', () => { if (viewer) { viewer.setExplode(Number(explodeRange.value) || 0); } });

        // --- GW-008: vistas guardadas, tour y deep-link ---
        viewBtns.forEach((b) => b.addEventListener('click', () => { if (viewer) { viewer.applyView(b.getAttribute('data-wh3d-view')); } }));
        tourBtn && tourBtn.addEventListener('click', () => { if (viewer) { viewer.startTour(); } });
        copyViewBtn && copyViewBtn.addEventListener('click', () => {
            if (!viewer) { return; }
            const s = viewer.getCameraState();
            if (!s) { return; }
            // Construye un enlace a ESTA vista: nodo + estado de cámara en el querystring (deep-link GW-008).
            const url = new URL(window.location.href);
            url.searchParams.set('node', currentNodeId);
            url.searchParams.set('cam', [s.px, s.py, s.pz, s.tx, s.ty, s.tz].join(','));
            const link = url.toString();
            const done = (ok) => { if (viewHint) { viewHint.textContent = ok ? L.viewCopied : L.viewCopyFailed; } };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(link).then(() => done(true), () => done(false));
            } else {
                done(false);
            }
        });
        // Lee el deep-link del querystring (?cam=px,py,pz,tx,ty,tz) y aplica la vista tras montar.
        const applyDeepLinkView = () => {
            if (!viewer) { return; }
            try {
                const params = new URL(window.location.href).searchParams;
                const cam = params.get('cam');
                if (!cam) { return; }
                const p = cam.split(',').map(Number);
                if (p.length === 6 && p.every((n) => isFinite(n))) {
                    viewer.setCameraState({ px: p[0], py: p[1], pz: p[2], tx: p[3], ty: p[4], tz: p[5] });
                }
            } catch (e) { /* querystring inválido: se ignora */ }
        };

        // --- GW-010: medición y plano de corte ---
        toggleMeasure && toggleMeasure.addEventListener('change', () => {
            if (viewer) { viewer.setMeasureMode(toggleMeasure.checked); }
            if (measureResult) { measureResult.textContent = toggleMeasure.checked ? L.measureHint : ''; }
        });
        const applyClip = () => {
            if (!viewer) { return; }
            const on = toggleClip ? toggleClip.checked : false;
            const h = clipHeight ? Number(clipHeight.value) : 1e6;
            viewer.setClip(on, h);
        };
        toggleClip && toggleClip.addEventListener('change', applyClip);
        clipHeight && clipHeight.addEventListener('input', applyClip);

        // ── GW-006/007/009/013/016 — Submódulos del visor (territorio public/js/warehouse3d/**) ────────────────
        // URLs SELF-HOST de los addons de Three que cargan PEREZOSAMENTE (solo al usarse, no por el importmap):
        // PointerLockControls (caminar) y GLTFLoader (import glTF). CERO CDN: salen de asset('vendor/three/...').
        const plcUrl = @js(asset('vendor/three/PointerLockControls.js'));
        const gltfUrl = @js(asset('vendor/three/loaders/GLTFLoader.js'));

        // Instancias de los submódulos (se crean al montar el visor, dentro del IIFE de abajo).
        let ops = null;
        let avatars = null;
        let firstPerson = null;
        let timeDiff = null;
        let cad = null;

        // Refs de los controles del bloque "Explore & simulate".
        const walkBtn = document.getElementById('wh3d-walk');
        const opsDemo = document.getElementById('wh3d-ops-demo');
        const avatarsDemo = document.getElementById('wh3d-avatars-demo');
        const diffA = document.getElementById('wh3d-diff-a');
        const diffB = document.getElementById('wh3d-diff-b');
        const diffCompareBtn = document.getElementById('wh3d-diff-compare');
        const diffClearBtn = document.getElementById('wh3d-diff-clear');
        const diffAbResult = document.getElementById('wh3d-diff-ab-result');
        const cadFile = document.getElementById('wh3d-cad-file');
        const cadOpacity = document.getElementById('wh3d-cad-opacity');
        const cadClearBtn = document.getElementById('wh3d-cad-clear');
        const cadHint = document.getElementById('wh3d-cad-hint');

        // Strings extra (inglés; es.json traduce). Avisos de estos controles.
        const EXP = {
            walk: @js(__('Walk through (first person)')),
            exitWalk: @js(__('Exit walk mode')),
            diffPickTwo: @js(__('Pick moment A and moment B first.')),
            diffResult: @js(__('A → B: :gained gained, :lost lost, :changed changed.')),
            cadLoading: @js(__('Loading model…')),
            cadLoaded: @js(__('Model loaded (:n objects).')),
            cadFailed: @js(__('Could not load the model. Only valid glTF (.glb/.gltf) is supported.')),
            cadCleared: @js(__('Reference model cleared.')),
        };

        // Import perezoso de un addon self-host por URL. Su `import ... from "three"` interno sí resuelve por el
        // importmap. Devuelve el módulo o null si falla (modo tolerante).
        const loadAddon = async (url) => {
            try { return await import(url); } catch (e) { return null; }
        };

        // GW-009 — alterna el recorrido en primera persona (carga PointerLockControls perezoso en escritorio).
        const onWalk = async () => {
            if (!firstPerson) { return; }
            if (firstPerson.isActive()) { firstPerson.disable(); return; }
            const mod = await loadAddon(plcUrl);
            if (!live.alive) { return; }
            firstPerson.enable(mod ? mod.PointerLockControls : null);
        };
        const updateWalkBtn = (on) => { if (walkBtn) { walkBtn.textContent = on ? EXP.exitWalk : EXP.walk; } };
        walkBtn && walkBtn.addEventListener('click', onWalk);
        // Esc sale del modo caminar (además del unlock nativo de PointerLock). Listener a nivel window: se quita
        // al liberar la sesión SPA para no acumular uno por montaje.
        const onEscWalk = (e) => { if (e.key === 'Escape' && firstPerson && firstPerson.isActive()) { firstPerson.disable(); } };
        window.addEventListener('keydown', onEscWalk);
        live.onDispose(() => window.removeEventListener('keydown', onEscWalk));

        // GW-006/007 — demos de animaciones de operación y avatares de piso.
        opsDemo && opsDemo.addEventListener('change', () => { if (!ops) { return; } if (opsDemo.checked) { ops.startDemo(); } else { ops.stopDemo(); } });
        avatarsDemo && avatarsDemo.addEventListener('change', () => { if (!avatars) { return; } if (avatarsDemo.checked) { avatars.startDemo(8); } else { avatars.stopDemo(); avatars.clear(); } });

        // GW-013 — comparar dos instantes A vs B: trae ambos layouts por el endpoint de escena (?at=) y difea.
        const onCompareAb = () => {
            if (!timeDiff || !diffA || !diffB || !diffA.value || !diffB.value) {
                if (diffAbResult) { diffAbResult.textContent = EXP.diffPickTwo; }
                return;
            }
            const isoA = new Date(diffA.value).toISOString();
            const isoB = new Date(diffB.value).toISOString();
            live.call(() => $wire.layoutAt(currentNodeId, isoA), (layoutA) => {
                live.call(() => $wire.layoutAt(currentNodeId, isoB), (layoutB) => {
                    const d = timeDiff.compare(layoutA, layoutB);
                    if (diffAbResult) {
                        diffAbResult.textContent = EXP.diffResult
                            .replace(':gained', String(d.gained)).replace(':lost', String(d.lost)).replace(':changed', String(d.changed));
                    }
                });
            });
        };
        diffCompareBtn && diffCompareBtn.addEventListener('click', onCompareAb);
        diffClearBtn && diffClearBtn.addEventListener('click', () => { if (timeDiff) { timeDiff.clear(); } if (diffAbResult) { diffAbResult.textContent = ''; } });

        // GW-016 — import glTF: lee el archivo (ArrayBuffer para .glb, texto para .gltf), carga GLTFLoader
        // perezoso y lo pasa al submódulo. Tolerante: sin archivo o sin loader no hace nada.
        const onCadFile = () => {
            if (!cad || !cadFile || !cadFile.files || !cadFile.files.length) { return; }
            const file = cadFile.files[0];
            const isGlb = /\.glb$/i.test(file.name);
            if (cadHint) { cadHint.textContent = EXP.cadLoading; }
            const reader = new FileReader();
            reader.onload = async () => {
                const mod = await loadAddon(gltfUrl);
                if (!live.alive || !mod || !mod.GLTFLoader) { if (cadHint) { cadHint.textContent = EXP.cadFailed; } return; }
                cad.loadModel(reader.result, '', mod.GLTFLoader,
                    (info) => { if (cadHint) { cadHint.textContent = EXP.cadLoaded.replace(':n', String(info.objects)); } },
                    () => { if (cadHint) { cadHint.textContent = EXP.cadFailed; } });
            };
            reader.onerror = () => { if (cadHint) { cadHint.textContent = EXP.cadFailed; } };
            if (isGlb) { reader.readAsArrayBuffer(file); } else { reader.readAsText(file); }
        };
        cadFile && cadFile.addEventListener('change', onCadFile);
        cadOpacity && cadOpacity.addEventListener('input', () => { if (cad) { cad.setOpacity(Number(cadOpacity.value)); } });
        cadClearBtn && cadClearBtn.addEventListener('click', () => { if (cad) { cad.clear(); } if (cadHint) { cadHint.textContent = EXP.cadCleared; } });

        // Encadena el hook de layout: lo existente (diseñador) + refresco de los submódulos del visor al cambiar
        // de nodo. No pisa el hook previo; lo envuelve.
        const _prevOnLayoutApplied = onLayoutApplied;
        onLayoutApplied = (layout) => {
            if (typeof _prevOnLayoutApplied === 'function') { _prevOnLayoutApplied(layout); }
            if (ops) { ops.setLayout(layout); }
            if (avatars) { avatars.setLayout(layout); }
            if (firstPerson) { firstPerson.setLayout(layout); }
        };

        // Carga el NÚCLEO 3D SELF-HOST como módulo ESM (import dinámico; el importmap resuelve "three" y el addon
        // OrbitControls) y monta la escena de dominio sobre él. Si la página se cerró mientras cargaba, no monta.
        (async () => {
            try {
                const core = await import(coreUrl);
                if (!live.alive) { return; }
                if (!window.DismacWarehouse3D || typeof window.DismacWarehouse3D.mount !== 'function') {
                    throw new Error('El visor del almacén (dismac-warehouse3d.js) no se cargó.');
                }
                viewer = window.DismacWarehouse3D.mount({
                    core,
                    container,
                    layout: initialLayout,
                    // Textos visibles del overlay 2D / accesibilidad (inglés; es.json los traduce).
                    noWebglText: L.twoDMode,
                    minimapAria: L.minimapAria,
                    // Clic en un bin: muestra su detalle, lo carga en el editor manual Y lo fija como objetivo de
                    // una anotación nueva (GW-011).
                    onBinClick: (bin) => {
                        showBin(bin);
                        fillBinForm(bin);
                        currentBinId = bin.location_id || '';
                        if (annotTarget) { annotTarget.textContent = currentBinId ? L.annotSelected.replace(':code', bin.code || '—') : L.annotNoBin; }
                    },
                    // GW-010: resultado de la regla (distancia en metros entre los dos bins elegidos).
                    onMeasure: (meters) => { if (measureResult) { measureResult.textContent = L.measureResult.replace(':m', (Math.round(meters * 100) / 100).toString()); } },
                });
                live.onDispose(() => { if (viewer) { viewer.dispose(); viewer = null; } });
                // DEFENSIVO (nunca bloquear): el visor SIEMPRE llega (3D o fallback 2D con métodos no-op), pero
                // guardamos cada llamada por si algún método faltara, para que la vista de datos nunca se caiga.
                // Sincroniza el visor con los controles de la vista (etiquetas/minimapa/modo de color).
                if (viewer && toggleLabels && typeof viewer.setLabels === 'function') { viewer.setLabels(toggleLabels.checked); }
                if (viewer && toggleMinimap && typeof viewer.setMinimap === 'function') { viewer.setMinimap(toggleMinimap.checked); }
                if (viewer && colorModeSel && typeof viewer.setColorMode === 'function') { viewer.setColorMode(colorModeSel.value); }
                renderUnplaced(initialLayout);
                updateEmptyState(initialLayout);
                refreshEditPanel(initialLayout);
                // Ola 2: control de pisos, pins de anotaciones y deep-link de la vista.
                syncDepthControls(initialLayout);
                applyAnnotations();
                applyDeepLinkView();
                // GW-002: trae los flags de salud por bin para que los modos de color por salud pinten.
                loadBinMetrics(currentNodeId);

                // GW-006/007/009/013/016 — monta los submódulos del visor sobre el CONTEXTO del dominio (núcleo
                // 3D + posiciones de bin). En el fallback 2D (sin WebGL) getContext() es null y no se montan.
                const wh3dCtx = (viewer && typeof viewer.getContext === 'function') ? viewer.getContext() : null;
                if (wh3dCtx) {
                    if (window.DismacWarehouse3DOps) { ops = window.DismacWarehouse3DOps.create(wh3dCtx, { layout: initialLayout }); }
                    if (window.DismacWarehouse3DAvatars) { avatars = window.DismacWarehouse3DAvatars.create(wh3dCtx); }
                    if (window.DismacWarehouse3DFirstPerson) { firstPerson = window.DismacWarehouse3DFirstPerson.create(wh3dCtx, { onChange: updateWalkBtn }); }
                    if (window.DismacWarehouse3DCadImport) { cad = window.DismacWarehouse3DCadImport.create(wh3dCtx); }
                    if (ops) { ops.setLayout(initialLayout); }
                    if (avatars) { avatars.setLayout(initialLayout); }
                    live.onDispose(() => {
                        if (ops) { ops.dispose(); ops = null; }
                        if (avatars) { avatars.dispose(); avatars = null; }
                        if (firstPerson) { firstPerson.dispose(); firstPerson = null; }
                        if (cad) { cad.dispose(); cad = null; }
                    });
                    // Señal en vivo (GW-006/007): si hay socket (Soketi vía window.Echo), las operaciones del nodo
                    // animan en tiempo real. El servidor emite `warehouse.scene_updated` en un canal PRIVADO
                    // (`warehouse.all` para oficina; `warehouse.node.{nodo}` para el almacenero). El servidor nos
                    // dice el canal EXACTO autorizado para este usuario (sin prefijo `private-`); nos suscribimos
                    // SOLO a ese, así /broadcasting/auth no devuelve 403. TOLERANTE: sin Echo o sin canal, modo demo.
                    const whRealtimeChannel = @js($this->warehouseRealtimeChannel());
                    try {
                        if (window.Echo && typeof window.Echo.private === 'function' && whRealtimeChannel) {
                            const whChannel = window.Echo.private(whRealtimeChannel);
                            const onScene = (payload) => {
                                // Oficina escucha `warehouse.all` (todos los nodos): filtra por el nodo en pantalla.
                                if (payload && payload.node_id && currentNodeId && payload.node_id !== currentNodeId) { return; }
                                if (ops) { ops.playFromSignal(payload); }
                            };
                            whChannel.listen('.warehouse.scene_updated', onScene);
                            live.onDispose(() => {
                                try { whChannel.stopListening('.warehouse.scene_updated', onScene); window.Echo.leave(whRealtimeChannel); } catch (e) { /* ignore */ }
                            });
                        }
                    } catch (e) { /* sin socket: modo demo */ }
                }
                // time-diff (GW-013) solo usa la API pública del visor (showDiff/clearDiff); se crea siempre que
                // haya visor (en el fallback 2D sus métodos son no-op, así no rompe).
                if (viewer && window.DismacWarehouse3DTimeDiff) {
                    timeDiff = window.DismacWarehouse3DTimeDiff.create({ viewer: viewer });
                }

                // MÓDULO XR (XR-001/002/003): inmersión AR/VR sobre el MISMO layout del gemelo. TOLERANTE y
                // feature-detectado: cada botón sólo aparece si el dispositivo soporta su sesión (navigator.xr).
                // Sin soporte, el bloque queda oculto y la página sigue en el 3D normal. Cada vista inmersiva se
                // monta en un overlay propio; `core` (núcleo 3D) ya está importado y se reusa (InstancedBoxes).
                try {
                    const xrSupport = await import(@js(asset('js/xr/xr-support.js')));
                    if (live.alive && xrSupport.hasWebXr() && xrSupport.isSecureContextOk()) {
                        const xrBlock = document.getElementById('wh3d-xr-block');
                        const vrBtn = document.getElementById('wh3d-xr-vr');
                        const arBtn = document.getElementById('wh3d-xr-ar');
                        const pickBtn = document.getElementById('wh3d-xr-pick');
                        const xrLabels = {
                            close: L.xrClose, vrTitle: L.xrVrTitle, vrHint: L.xrVrHint, vrInSession: L.xrVrInSession,
                            arTitle: L.xrArTitle, arHint: L.xrArHint, arPlacedHint: L.xrArPlacedHint, arNoHitTest: L.xrArNoHitTest,
                            arUnavailable: L.xrArUnavailable, arAlt: L.xrArAlt,
                            pickTitle: L.xrPickTitle, pickArHint: L.xrPickArHint, pickNext: L.xrPickNext,
                            pickConfirm: L.xrPickConfirm, pickDone: L.xrPickDone, pickDemo: L.xrPickDemo, pickNoAr: L.xrPickNoAr,
                        };
                        let xrActive = null; // una sola vista inmersiva abierta a la vez
                        const openXr = async (loader) => {
                            if (xrActive) { return; }
                            xrActive = await loader();
                            // Si el controlador no se creó (sin soporte en caliente), se ignora.
                            if (xrActive && typeof xrActive.dispose !== 'function') { xrActive = null; }
                            if (xrActive) {
                                const orig = xrActive.dispose;
                                xrActive.dispose = () => { orig(); xrActive = null; };
                            }
                        };
                        live.onDispose(() => { if (xrActive) { xrActive.dispose(); } });

                        // XR-001: walk-through VR (sólo si immersive-vr está soportado).
                        if (await xrSupport.supportsImmersiveVr()) {
                            vrBtn.classList.remove('hidden');
                            xrBlock.classList.remove('hidden');
                            vrBtn.addEventListener('click', () => openXr(async () => {
                                const m = await import(@js(asset('js/xr/vr-walkthrough.js')));
                                return m.startVrWalkthrough({ core, layout: initialLayout, labels: xrLabels });
                            }));
                        }
                        // XR-002/003: AR (sólo si immersive-ar está soportado; model-viewer no se usa aquí porque
                        // el glTF del gemelo vive tras la puerta app con token, inalcanzable desde el admin).
                        if (await xrSupport.supportsImmersiveAr()) {
                            arBtn.classList.remove('hidden');
                            pickBtn.classList.remove('hidden');
                            xrBlock.classList.remove('hidden');
                            arBtn.addEventListener('click', () => openXr(async () => {
                                const m = await import(@js(asset('js/xr/ar-tablet.js')));
                                return m.startArTablet({ core, layout: initialLayout, labels: xrLabels });
                            }));
                            pickBtn.addEventListener('click', () => openXr(async () => {
                                const m = await import(@js(asset('js/xr/ar-picking.js')));
                                return m.startArPicking({ core, layout: initialLayout, labels: xrLabels });
                            }));
                        }
                    }
                } catch (xrErr) {
                    // El XR es opcional: si falla la detección/carga, no afecta al gemelo (se queda en 3D).
                }
            } catch (e) {
                // Deja el motivo REAL a la vista (y en consola) en vez de un error opaco: así un fallo de
                // WebGL, de carga de un módulo o de datos se diagnostica de un vistazo.
                try { console.error('[dismac][gemelo-3d]', e); } catch (_ignored) {}
                const detail = (e && e.message) ? e.message : String(e);
                container.innerHTML = '<div style="color:#f87171;padding:1rem;font-size:0.875rem">'
                    + esc('3D viewer failed to load.')
                    + '<br><span style="color:#94a3b8;font-size:0.75rem">' + esc(detail) + '</span></div>';
            }
        })();
    </script>
    @endscript
</x-filament-panels::page>
