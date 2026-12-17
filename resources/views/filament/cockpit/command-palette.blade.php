{{-- Command palette global (⌘K / Ctrl+K) de DisTrack OS. 100% cliente: Alpine controla abrir/cerrar y la
     navegación con teclado; los resultados llegan por fetch mismo-origen a /cockpit/search (JSON), sin
     round-trip de Livewire por tecla (más rápido, sin CSRF/419). Se monta una vez por render hook. --}}
<div
    x-data="dtkPalette(@js($paletteActions ?? []), @js(__('Actions')))"
    x-on:keydown.window.meta.k.prevent="openP()"
    x-on:keydown.window.ctrl.k.prevent="openP()"
    x-on:dtk-cmd-open.window="openP()"
    x-on:keydown.escape.window="open = false"
>
    <div class="dtk-cmd-overlay" x-show="open" x-transition.opacity.duration.150ms style="display:none" @click.self="open = false" @keydown.escape="open = false">
        <div class="dtk-cmd" @click.stop @keydown.stop>
            <div class="dtk-cmd__inp">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input
                    id="dtk-cmd-input" aria-label="Buscar en DisTrack"
                    x-ref="input" type="text" autocomplete="off" spellcheck="false"
                    x-model="q"
                    placeholder="Buscar placa, nº de pedido, cliente, chofer, nodo, SKU, ubicación…"
                    @keydown.down.prevent="active = Math.min(active + 1, Math.max(flat.length - 1, 0))"
                    @keydown.up.prevent="active = Math.max(active - 1, 0)"
                    @keydown.enter.prevent="go()"
                >
                <span class="ck-kbd">esc</span>
            </div>

            <div class="dtk-cmd__results">
                <template x-if="loading">
                    <div class="dtk-cmd__empty">Buscando…</div>
                </template>

                <template x-if="!loading && q.trim().length >= 2 && flat.length === 0">
                    <div class="dtk-cmd__empty">Sin resultados para «<span x-text="q.trim()"></span>».</div>
                </template>

                <template x-if="!loading && q.trim().length < 2 && flat.length === 0">
                    <div class="dtk-cmd__empty">Buscá por placa, nº de pedido, cliente, chofer, nodo o transportista.</div>
                </template>

                <template x-for="g in groups" :key="g.group">
                    <div>
                        <div class="dtk-cmd__group" x-text="g.group"></div>
                        <template x-for="it in g.items" :key="it._i">
                            <a
                                :href="it.url || '#'"
                                class="dtk-cmd__item"
                                :class="{ 'is-active': active === it._i }"
                                @mouseenter="active = it._i"
                                @click.prevent="navigate(it.url)"
                            >
                                <span class="ki" x-text="it.icon"></span>
                                <span class="tx"><b x-text="it.title"></b><small x-text="it.subtitle"></small></span>
                                <span class="go">↵</span>
                            </a>
                        </template>
                    </div>
                </template>
            </div>

            <div class="dtk-cmd__foot">
                <span><span class="ck-kbd">↑</span><span class="ck-kbd">↓</span> navegar</span>
                <span><span class="ck-kbd">↵</span> abrir</span>
                <span><span class="ck-kbd">⌘ K</span> para abrir</span>
            </div>
        </div>
    </div>
</div>

<script>
    // Estado del command palette: búsqueda por fetch con debounce, descarte de respuestas viejas por
    // secuencia, y un índice plano (it._i) para navegar con teclado a través de los grupos.
    //
    // Las ACCIONES de salto rápido llegan resueltas (y ya gateadas por permiso) desde el server y se
    // muestran como un grupo propio: al abrir sin texto, como accesos directos; al escribir, filtradas por
    // label/keywords. `groups` y `flat` son getters que combinan las acciones con las entidades que trae el
    // fetch, reindexando `_i` para que el teclado navegue toda la lista de corrido.
    window.dtkPalette = window.dtkPalette || function (actions, actionsLabel) {
        return {
            open: false,
            q: '',
            entityGroups: [],
            actions: actions || [],
            actionsLabel: actionsLabel || 'Actions',
            active: 0,
            loading: false,
            _timer: null,
            _seq: 0,

            init() {
                this.$watch('q', () => this.schedule());
            },

            // Acciones que calzan con el texto actual (sin texto, todas, como accesos directos).
            get actionItems() {
                const q = this.q.trim().toLowerCase();
                if (q.length === 0) {
                    return this.actions;
                }
                return this.actions.filter((a) =>
                    a.label.toLowerCase().includes(q) ||
                    (a.keywords || '').toLowerCase().includes(q)
                );
            },

            // Grupos a mostrar: primero las acciones, luego las entidades del fetch; reindexa `_i` de corrido.
            get groups() {
                const out = [];
                const acts = this.actionItems;
                if (acts.length) {
                    out.push({ group: this.actionsLabel, items: acts });
                }
                (this.entityGroups || []).forEach((g) => out.push(g));
                let i = 0;
                out.forEach((g) => (g.items || []).forEach((it) => { it._i = i++; }));
                return out;
            },

            // Lista plana (en el orden visible) para navegar con teclado y abrir con Enter.
            get flat() {
                const f = [];
                this.groups.forEach((g) => (g.items || []).forEach((it) => f.push(it)));
                return f;
            },

            openP() {
                this.open = true;
                this.$nextTick(() => { if (this.$refs.input) this.$refs.input.focus(); });
            },

            schedule() {
                clearTimeout(this._timer);
                const q = this.q.trim();
                if (q.length < 2) {
                    this.entityGroups = [];
                    this.active = 0;
                    this.loading = false;
                    return;
                }
                this.loading = true;
                this._timer = setTimeout(() => this.fetchNow(q), 220);
            },

            async fetchNow(q) {
                const seq = ++this._seq;
                try {
                    const res = await fetch('/cockpit/search?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (seq !== this._seq) return; // llegó una respuesta más nueva
                    if (!res.ok) { this.entityGroups = []; this.active = 0; this.loading = false; return; }
                    const data = await res.json();
                    if (seq !== this._seq) return;
                    this.entityGroups = data.groups || [];
                    this.active = 0;
                    this.loading = false;
                } catch (e) {
                    if (seq === this._seq) { this.entityGroups = []; this.active = 0; this.loading = false; }
                }
            },

            go() {
                const it = this.flat[this.active];
                if (it && it.url) { this.navigate(it.url); }
            },

            // Navegación SPA: usa el router de Livewire (wire:navigate) para saltar sin recargar toda la
            // página, igual que el resto del panel. Cierra el palette antes de saltar. Si por alguna razón
            // Livewire no está disponible, degrada a una navegación normal para no dejar el enlace muerto.
            navigate(url) {
                if (!url) {
                    return;
                }
                this.open = false;
                if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                    window.Livewire.navigate(url);
                } else {
                    window.location.href = url;
                }
            },
        };
    };
</script>
