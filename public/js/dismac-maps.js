/**
 * Helper compartido de teselas (tiles) para todos los mapas Leaflet del proyecto.
 *
 * Fuente de teselas: config/maps.php → MAP_TILE_URL. Por defecto las públicas de OpenStreetMap
 * (funcionan en cualquier entorno sin levantar nada); el tileserver self-host es opcional (perfil `geo`)
 * apuntando MAP_TILE_URL a su URL PÚBLICA. Una sola fuente, sin fallback.
 *
 * Uso en un blade (tras cargar Leaflet y este script):
 *   window.DismacMaps.tileLayer(L, {
 *     url:        @js(config('maps.tile_url')),
 *     attribution:@js(config('maps.tile_attribution', '&copy; OpenStreetMap')),
 *     maxZoom:    @js((int) config('maps.tile_max_zoom', 19)),
 *   }).addTo(map);
 *
 * La atribución de texto "&copy; OpenStreetMap" se MANTIENE: es la atribución ODbL de los datos de
 * OpenStreetMap, no un CDN de teselas.
 */
(function () {
    'use strict';

    /**
     * Mantiene el mapa SIEMPRE con el tamaño correcto de su contenedor.
     *
     * Bug recurrente: un Leaflet dentro de una pestaña/acordeón oculto (display:none) se inicializa con el
     * contenedor en tamaño 0 y las teselas quedan amontonadas en una esquina; nunca se corrige porque
     * `invalidateSize()` solo se llamaba una vez al crear el mapa. Este helper observa el contenedor con un
     * ResizeObserver y llama `invalidateSize()` (y, si se pasa, un callback para reencuadrar) CADA vez que
     * cambia de tamaño — incluido el paso de oculto (0px) a visible. Universal: cualquier mapa que lo use
     * queda protegido para siempre, sin depender de detectar clics de pestaña.
     *
     * @param {object}   map       instancia Leaflet ya creada (L.map(...))
     * @param {function} [onResize] opcional: se invoca tras invalidateSize (p. ej. para re-fitBounds)
     */
    function keepSized(map, onResize) {
        if (!map || typeof map.invalidateSize !== 'function') {
            return;
        }

        var container = typeof map.getContainer === 'function' ? map.getContainer() : null;

        var apply = function () {
            map.invalidateSize();
            if (typeof onResize === 'function') {
                onResize(map);
            }
        };

        // ResizeObserver cubre oculto→visible, colapso de sidebar y resize de ventana. Si el navegador no lo
        // soporta, se cae a un invalidateSize diferido (mejor que nada) y al evento resize de la ventana.
        if (container && typeof window.ResizeObserver === 'function') {
            var ro = new window.ResizeObserver(function () {
                // En rAF para esperar a que el layout se asiente antes de medir.
                window.requestAnimationFrame(apply);
            });
            ro.observe(container);
        } else {
            window.setTimeout(apply, 200);
            window.addEventListener('resize', function () {
                window.requestAnimationFrame(apply);
            });
        }
    }

    function createTileLayer(L, options) {
        options = options || {};

        var attribution = options.attribution || '&copy; OpenStreetMap';
        var maxZoom = typeof options.maxZoom === 'number' ? options.maxZoom : 19;

        // Sin URL primaria (self-host) configurada: no se agrega capa de teselas. No hay fallback
        // público por política de no-CDN; se registra un aviso y el mapa queda sin fondo.
        if (!options.url) {
            if (window.console && typeof window.console.warn === 'function') {
                window.console.warn(
                    'DismacMaps: falta MAP_TILE_URL (tileserver self-host); el mapa no mostrará teselas.'
                );
            }
            return null;
        }

        // Única fuente de teselas: el tileserver self-host (options.url). Sin fallback público.
        return L.tileLayer(options.url, { attribution: attribution, maxZoom: maxZoom });
    }

    window.DismacMaps = { tileLayer: createTileLayer, keepSized: keepSized };
})();
