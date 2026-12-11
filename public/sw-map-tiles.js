/**
 * sw-map-tiles.js — Service worker de CACHÉ OFFLINE de teselas y assets de mapa (MP-010).
 * ---------------------------------------------------------------------------------------
 * Cachea SOLO lo estático y público del mapa para que el admin funcione con conexión intermitente y para
 * no re-descargar teselas ya vistas:
 *   - TESELAS raster/vector: URLs con el patrón .../{z}/{x}/{y}.(png|jpg|webp|pbf) (tileserver self-host o
 *     el OSM público configurado en config/maps.php).
 *   - ASSETS self-host del motor de mapas: /vendor/maplibre, /vendor/leaflet, /vendor/deckgl, /js/map-core.
 *
 * Regla de PRIVACIDAD (dura): NUNCA cachea datos privados. Solo intercepta GET y solo las URLs de arriba;
 * cualquier otra petición (Livewire, /admin, APIs, documentos HTML, POST) pasa de largo sin tocarse. Así
 * no se guardan en disco respuestas con PII ni estado de sesión. CERO CDN: las teselas y assets ya son
 * self-host (o el OSM público que el dueño configuró); el SW no introduce ningún origen nuevo.
 *
 * Estrategias:
 *   - Teselas: stale-while-revalidate con tope de entradas (se recorta la caché cuando crece).
 *   - Assets de código: cache-first (son inmutables por build; si falta, red).
 */

'use strict';

var TILE_CACHE = 'dismac-map-tiles-v1';
var ASSET_CACHE = 'dismac-map-assets-v1';
// Tope de teselas en caché; al superarlo se recortan las más antiguas (FIFO aproximado por orden de claves).
var MAX_TILES = 1200;

// Patrón de tesela: .../z/x/y.ext (raster o vector). No matchea URLs con query de datos.
var TILE_RE = /\/\d{1,2}\/\d{1,7}\/\d{1,7}\.(png|jpg|jpeg|webp|pbf)(\?|$)/i;
// Prefijos de assets self-host del mapa que conviene cachear (siempre mismo origen).
var ASSET_PREFIXES = ['/vendor/maplibre/', '/vendor/leaflet/', '/vendor/leaflet-geoman/', '/vendor/deckgl/', '/js/map-core/'];

self.addEventListener('install', function () {
    // Activa de inmediato la versión nueva sin esperar a que se cierren las pestañas viejas.
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    // Limpia cachés de versiones anteriores del SW.
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.map(function (key) {
                if (key !== TILE_CACHE && key !== ASSET_CACHE && key.indexOf('dismac-map-') === 0) {
                    return caches.delete(key);
                }
                return undefined;
            }));
        }).then(function () { return self.clients.claim(); })
    );
});

// ¿Es una URL de tesela?
function isTile(url) {
    return TILE_RE.test(url.pathname) || TILE_RE.test(url.href);
}

// ¿Es un asset self-host del motor de mapas (mismo origen)?
function isMapAsset(url) {
    if (url.origin !== self.location.origin) { return false; }
    for (var i = 0; i < ASSET_PREFIXES.length; i++) {
        if (url.pathname.indexOf(ASSET_PREFIXES[i]) !== -1) { return true; }
    }
    return false;
}

// Recorta la caché de teselas si supera el tope (borra las primeras claves = las más antiguas).
function trimTiles(cache) {
    return cache.keys().then(function (keys) {
        if (keys.length <= MAX_TILES) { return undefined; }
        var excess = keys.length - MAX_TILES;
        var deletions = [];
        for (var i = 0; i < excess; i++) { deletions.push(cache.delete(keys[i])); }
        return Promise.all(deletions);
    });
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    // Solo GET: nunca se cachea una escritura (POST de Livewire/forms).
    if (req.method !== 'GET') { return; }

    var url;
    try { url = new URL(req.url); } catch (e) { return; }

    if (isTile(url)) {
        // Stale-while-revalidate: responde con la copia en caché (si hay) y refresca en segundo plano.
        event.respondWith(
            caches.open(TILE_CACHE).then(function (cache) {
                return cache.match(req).then(function (cached) {
                    var network = fetch(req).then(function (res) {
                        // Cachea solo respuestas usables (ok o opacas de otro origen). Escritura
                        // fire-and-forget (stale-while-revalidate): no se espera a propósito.
                        if (res && (res.ok || res.type === 'opaque')) {
                            void cache.put(req, res.clone());
                            trimTiles(cache);
                        }
                        return res;
                    }).catch(function () { return cached; });
                    return cached || network;
                });
            })
        );
        return;
    }

    if (isMapAsset(url)) {
        // Cache-first: los assets de código son estables por build.
        event.respondWith(
            caches.open(ASSET_CACHE).then(function (cache) {
                return cache.match(req).then(function (cached) {
                    if (cached) { return cached; }
                    return fetch(req).then(function (res) {
                        if (res && res.ok) { void cache.put(req, res.clone()); }
                        return res;
                    });
                });
            })
        );
        return;
    }

    // Cualquier otra cosa (HTML, Livewire, APIs, datos): NO se intercepta, va directo a la red.
});

// ---- Precarga de teselas de una zona (MP-010: "zonas sin señal") ----
// El admin puede pedir, ANTES de perder señal, que se bajen y guarden las teselas de una zona concreta
// (p. ej. el área de reparto del día). La página calcula las URLs de tesela de ese bbox+zoom con la misma
// tile_url self-host/OSM y se las manda al SW por postMessage. Así el mapa sigue viéndose offline.
//
// Contrato del mensaje (la página NO envía datos privados, solo URLs de tesela públicas):
//   navigator.serviceWorker.controller.postMessage({ type: 'precache-tiles', urls: [...], tag });
// El SW responde (si hay puerto) con { type: 'precache-done', tag, cached, failed }.
self.addEventListener('message', function (event) {
    // Seguridad (S2819): solo se atienden mensajes del MISMO origen (la propia app). Un postMessage de
    // otro origen (iframe/ventana ajena) se ignora: nunca dispara descargas ni toca la caché.
    if (event.origin && event.origin !== self.location.origin) {
        return;
    }

    var data = event.data || {};
    if (data.type !== 'precache-tiles' || !Array.isArray(data.urls)) {
        return;
    }

    // Solo se precargan URLs que REALMENTE son teselas (misma guarda que el fetch): nada de HTML ni APIs.
    var urls = data.urls.filter(function (u) {
        try { return isTile(new URL(u, self.location.origin)); } catch (e) { return false; }
    });
    // Tope duro por lote para no inundar la caché ni la red de un golpe.
    if (urls.length > MAX_TILES) {
        urls = urls.slice(0, MAX_TILES);
    }

    event.waitUntil(
        caches.open(TILE_CACHE).then(function (cache) {
            var cached = 0;
            var failed = 0;
            // Secuencial-por-tandas sencillo: Promise.all sobre el lote ya acotado por MAX_TILES.
            return Promise.all(urls.map(function (u) {
                return cache.match(u).then(function (hit) {
                    if (hit) { cached++; return undefined; } // ya estaba: no re-descargar
                    return fetch(u, { mode: 'no-cors' }).then(function (res) {
                        if (res && (res.ok || res.type === 'opaque')) {
                            cached++;
                            return cache.put(u, res.clone());
                        }
                        failed++;
                        return undefined;
                    }).catch(function () { failed++; });
                });
            })).then(function () {
                return trimTiles(cache);
            }).then(function () {
                // Avisar a la página el resultado (si abrió un MessageChannel).
                if (event.ports && event.ports[0]) {
                    event.ports[0].postMessage({ type: 'precache-done', tag: data.tag, cached: cached, failed: failed });
                }
            });
        })
    );
});
