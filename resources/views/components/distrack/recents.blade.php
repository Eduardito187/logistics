{{-- Accesos RÁPIDOS del usuario en la home: las últimas pantallas visitadas («Recent») y las que el usuario --}}
{{-- fijó a mano («Pinned»), para que cada quien arme su propio atajo. SIN backend ni dominio: todo vive en --}}
{{-- localStorage del navegador. La navegación se captura con un único listener global de `livewire:navigated` --}}
{{-- (la SPA de Filament), que guarda título + URL de cada página que no sea la home. Degradación a nada: si no --}}
{{-- hay historial ni fijados, o si localStorage no está disponible (modo privado), no se muestra nada. --}}
{{-- Texto visible en inglés (se traduce vía es.json). CERO CDN: Alpine ya viene con Filament. --}}
<div
    x-data="dtkRecents()"
    x-cloak
    x-show="hasAny"
    style="display:none;"
    class="mb-6"
>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span class="text-sm font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
            {{ __('Quick access') }}
        </span>

        {{-- Fijados: chip con botón para dejar de fijar. --}}
        <template x-for="item in pins" :key="'pin-' + item.url">
            <span class="group inline-flex items-center gap-1 rounded-full border border-primary-200 bg-primary-50 py-1 pe-1 ps-3 text-sm text-primary-700 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-300">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="shrink-0 opacity-70">
                    <path d="M16 3v2l-1 1v4l3 3v2h-5v5l-1 1-1-1v-5H5v-2l3-3V6L7 5V3z"/>
                </svg>
                <a :href="item.url" wire:navigate class="max-w-[12rem] truncate font-medium hover:underline focus:outline-none" x-text="item.title"></a>
                <button
                    type="button"
                    @click="unpin(item.url)"
                    :aria-label="@js(__('Unpin')) + ': ' + item.title"
                    class="ms-0.5 shrink-0 rounded-full p-1 text-primary-500 transition hover:bg-primary-100 hover:text-primary-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-primary-500/20 dark:hover:text-primary-200"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12"/>
                    </svg>
                </button>
            </span>
        </template>

        {{-- Recientes: chip con botón para fijar. --}}
        <template x-for="item in recents" :key="'recent-' + item.url">
            <span class="group inline-flex items-center gap-1 rounded-full border border-gray-200 bg-white py-1 pe-1 ps-3 text-sm text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                <a :href="item.url" wire:navigate class="max-w-[12rem] truncate hover:underline focus:outline-none" x-text="item.title"></a>
                <button
                    type="button"
                    @click="pin(item)"
                    :aria-label="@js(__('Pin this page')) + ': ' + item.title"
                    class="ms-0.5 shrink-0 rounded-full p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/10 dark:hover:text-gray-100"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M16 3v2l-1 1v4l3 3v2h-5v5l-1 1-1-1v-5H5v-2l3-3V6L7 5V3z"/>
                    </svg>
                </button>
            </span>
        </template>
    </div>
</div>

<script>
    // Accesos rápidos: recientes y fijados, todo en localStorage. Cada acceso a localStorage va en try/catch;
    // si falla (modo privado, bloqueado), el bloque degrada a vacío y no se muestra. Un único listener global
    // de `livewire:navigated` registra cada navegación de la SPA, aunque la home ya no esté montada.
    window.dtkRecents = window.dtkRecents || function () {
        return {
            pins: [],
            recents: [],
            _pinsKey: 'distrack.pins.v1',
            _recentsKey: 'distrack.recents.v1',
            // Tope de recientes guardados y mostrados, y de fijados.
            _recentsCap: 10,
            _showCap: 6,
            _pinsCap: 8,

            init() {
                // La home es su propia pantalla: se recuerda su ruta para NO listarla como «reciente».
                window.dtkHomePath = window.dtkHomePath || window.location.pathname;
                this.load();
                this.bindNavigation();
            },

            get hasAny() {
                return this.pins.length > 0 || this.recents.length > 0;
            },

            // Lee una lista de {title, url} de localStorage, descartando entradas mal formadas.
            read(key) {
                try {
                    const raw = window.localStorage.getItem(key);
                    const list = raw ? JSON.parse(raw) : [];

                    return Array.isArray(list)
                        ? list.filter((i) => i && typeof i.url === 'string' && typeof i.title === 'string')
                        : [];
                } catch (e) {
                    return [];
                }
            },

            write(key, value) {
                try {
                    window.localStorage.setItem(key, JSON.stringify(value));
                } catch (e) {
                    // Sin persistencia posible: se mantiene solo en memoria de esta sesión.
                }
            },

            // Arma el estado visible: fijados tal cual; recientes sin la home, sin lo ya fijado, topeados.
            load() {
                const home = window.dtkHomePath || window.location.pathname;
                this.pins = this.read(this._pinsKey).slice(0, this._pinsCap);
                const pinned = this.pins.map((p) => p.url);
                this.recents = this.read(this._recentsKey)
                    .filter((r) => r.url.split('?')[0] !== home && !pinned.includes(r.url))
                    .slice(0, this._showCap);
            },

            // Fija una pantalla reciente: la mueve a fijados y refresca las listas.
            pin(item) {
                if (this.pins.some((p) => p.url === item.url)) {
                    return;
                }
                const next = [...this.pins, { title: item.title, url: item.url }].slice(0, this._pinsCap);
                this.write(this._pinsKey, next);
                this.load();
            },

            unpin(url) {
                const next = this.pins.filter((p) => p.url !== url);
                this.write(this._pinsKey, next);
                this.load();
            },

            // Un solo listener global (idempotente por bandera): registra cada navegación de la SPA.
            bindNavigation() {
                if (window.dtkRecentsBound) {
                    return;
                }
                window.dtkRecentsBound = true;
                document.addEventListener('livewire:navigated', () => {
                    try {
                        const home = window.dtkHomePath;
                        const path = window.location.pathname;
                        // No registrar la home: es donde se muestran los recientes.
                        if (path === home) {
                            return;
                        }
                        const entry = {
                            title: (document.title || path).trim(),
                            url: path + window.location.search,
                        };

                        let list;
                        try {
                            const raw = window.localStorage.getItem('distrack.recents.v1');
                            list = raw ? JSON.parse(raw) : [];
                            if (!Array.isArray(list)) {
                                list = [];
                            }
                        } catch (e) {
                            list = [];
                        }

                        // Más reciente primero, sin duplicar por URL, topeado.
                        list = list.filter((i) => i && i.url !== entry.url);
                        list.unshift(entry);
                        list = list.slice(0, 10);

                        try {
                            window.localStorage.setItem('distrack.recents.v1', JSON.stringify(list));
                        } catch (e) {
                            // Sin persistencia posible: se ignora en silencio.
                        }
                    } catch (e) {
                        // Nunca romper la navegación por el registro de recientes.
                    }
                });
            },
        };
    };
</script>
