/**
 * tile-cache.js — Registro del service worker de caché offline de teselas (MP-010).
 * ---------------------------------------------------------------------------------
 * Pequeño ayudante que registra `sw-map-tiles.js` desde las páginas de mapa. Idempotente: registrar dos
 * veces no duplica el worker. Tolerante: si el navegador no soporta service workers, no hace nada.
 *
 * El SW se sirve desde la raíz (asset path '/sw-map-tiles.js') para poder interceptar las teselas que
 * pidan las páginas del admin. Su handler es conservador (solo teselas y assets de mapa; ver el propio SW),
 * así que registrar con scope '/' no afecta Livewire, /admin ni ningún dato privado.
 *
 * @param {string} swUrl  URL del SW ya resuelta por asset() en el blade.
 */
export function registerTileCache(swUrl) {
    if (!('serviceWorker' in navigator) || !swUrl) {
        return;
    }
    // Registrar fuera del primer paint para no competir con el montaje del mapa.
    var register = function () {
        navigator.serviceWorker.register(swUrl, { scope: '/' }).catch(function (error) {
            if (window.console && typeof window.console.debug === 'function') {
                window.console.debug('tile-cache: no se pudo registrar el SW de teselas', error);
            }
        });
    };
    if (document.readyState === 'complete') {
        register();
    } else {
        window.addEventListener('load', register, { once: true });
    }
}
