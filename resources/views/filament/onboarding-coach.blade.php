{{-- Coach de PRIMER USO: la primera vez que alguien entra, una guía breve de 3 pasos sobre lo esencial —la
     home por tarea, la barra inferior mobile y la búsqueda ⌘K—. SIN backend: el "ya lo vi" se recuerda en
     localStorage. No intrusivo: se cierra con Esc, con click fuera o con el botón, y no vuelve a aparecer.
     Degradación a nada: si localStorage no está disponible (modo privado, bloqueado), no se muestra —mejor
     nada que reaparecer en cada carga—. Texto visible en inglés (se traduce vía es.json). CERO CDN. --}}
@php
    // Pasos del coach, con el texto ya localizado (se resuelve server-side y se pasa al cliente).
    $steps = [
        [
            'title' => __('Welcome to DisTrack'),
            'body' => __('This is your home. Pick what you want to do — each card takes you straight to the task.'),
        ],
        [
            'title' => __('Everything at a tap'),
            'body' => __('On your phone, the bottom bar keeps your core tasks within thumb\'s reach.'),
        ],
        [
            'title' => __('Jump anywhere'),
            'body' => __('Press Command + K (or tap the search button) to find any order, vehicle, driver or node — and run quick actions.'),
        ],
    ];
@endphp

<div
    x-data="dtkOnboarding(@js($steps))"
    x-cloak
    x-show="open"
    x-transition.opacity.duration.150ms
    @keydown.escape.window="dismiss()"
    class="fixed inset-0 z-[9998] flex items-end justify-center bg-black/60 p-4 backdrop-blur-sm sm:items-center"
    style="display:none;"
    @click.self="dismiss()"
    role="dialog"
    aria-modal="true"
    aria-labelledby="dtk-onb-title"
>
    <div class="w-full max-w-md rounded-2xl border border-white/10 bg-gray-900 p-6 text-gray-100 shadow-2xl" @click.stop @keydown.stop>
        <div class="mb-4 flex items-start justify-between gap-4">
            <h2 id="dtk-onb-title" class="text-lg font-semibold" x-text="steps[step].title"></h2>
            <button
                type="button"
                @click="dismiss()"
                aria-label="{{ __('Close') }}"
                class="-m-1 rounded-md p-1 text-gray-400 transition hover:text-white"
            >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <p class="text-sm leading-relaxed text-gray-300" x-text="steps[step].body"></p>

        <div class="mt-6 flex items-center justify-between gap-4">
            {{-- Puntos de progreso --}}
            <div class="flex items-center gap-1.5" aria-hidden="true">
                <template x-for="(s, i) in steps" :key="i">
                    <span
                        class="h-1.5 w-1.5 rounded-full transition"
                        :class="i === step ? 'bg-primary-500' : 'bg-white/20'"
                    ></span>
                </template>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    x-show="step > 0"
                    @click="step = Math.max(step - 1, 0)"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium text-gray-300 transition hover:text-white"
                >
                    {{ __('Back') }}
                </button>
                <button
                    type="button"
                    x-ref="primary"
                    @click="next()"
                    class="rounded-lg bg-primary-600 px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-primary-500"
                    x-text="step < steps.length - 1 ? @js(__('Next')) : @js(__('Got it'))"
                ></button>
            </div>
        </div>
    </div>
</div>

<script>
    // Coach de primer uso: pasos en memoria, "ya lo vi" persistido en localStorage. Todo el acceso a
    // localStorage va en try/catch; si falla, el coach no se muestra (mejor nada que molestar en cada carga).
    window.dtkOnboarding = window.dtkOnboarding || function (steps) {
        return {
            steps: steps || [],
            step: 0,
            open: false,
            _key: 'distrack.onboarding.v1',

            init() {
                if (!this.steps.length) {
                    return;
                }
                let seen = true;
                try {
                    seen = window.localStorage.getItem(this._key) === '1';
                } catch (e) {
                    // localStorage no disponible: no mostramos (no podríamos recordar el descarte).
                    return;
                }
                if (seen) {
                    return;
                }
                // Pequeño respiro para que la pantalla pinte antes de mostrar la guía.
                this.$nextTick(() => {
                    setTimeout(() => {
                        this.open = true;
                        this.$nextTick(() => { if (this.$refs.primary) this.$refs.primary.focus(); });
                    }, 400);
                });
            },

            next() {
                if (this.step < this.steps.length - 1) {
                    this.step++;
                    return;
                }
                this.dismiss();
            },

            dismiss() {
                this.open = false;
                try {
                    window.localStorage.setItem(this._key, '1');
                } catch (e) {
                    // Sin persistencia posible: igual lo cerramos para esta sesión.
                }
            },
        };
    };
</script>
