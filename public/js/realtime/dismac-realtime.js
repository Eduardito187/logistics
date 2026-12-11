/*
 * dismac-realtime.js — Puente de tiempo real REUTILIZABLE del cliente (RT-001).
 * =============================================================================
 *
 * Qué es: un módulo delgado, SELF-HOST (CERO CDN), que se apoya en Laravel Echo (`window.Echo`, ya cargado por
 * el admin/SPA sobre Soketi / protocolo Pusher) para suscribirse a un canal de "escena" y RE-EMITIR cada hecho
 * como un CustomEvent del DOM. Así el gemelo 3D del almacén y los mapas consumen tiempo real SIN acoplarse a
 * Echo ni a los nombres de canal: escuchan un evento del DOM y vuelven a pedir su read model.
 *
 * Por qué un puente (y no suscribir desde cada página): un único punto que conoce Echo, tolera su ausencia
 * (sin romper la página si no hay sockets) y centraliza el nombre del evento del servidor. El contenido NUNCA
 * viaja por el socket: el hecho es solo la SEÑAL "volvé a pedir la escena"; la carga trae `{node_id, reason}`.
 *
 * Cómo se engancha una página (NO se tocan las páginas 3D/mapas desde acá; esto es solo el puente):
 *
 *   // 1) El canal lo entrega el backend en GET /api/v1/app/broadcasting/config (tema "warehouse"); no se arma
 *   //    a mano. Ejemplo de valor: "warehouse.node.<uuid>" o "warehouse.all".
 *   const bridge = window.DismacRealtime.sceneBridge({
 *       channel: cfg.warehouse[0],              // nombre SIN el prefijo "private-"
 *       onUpdate: (data) => viewer.refresh(data.node_id),
 *   });
 *
 *   // 2) O, desacoplado del visor, escuchando el evento del DOM:
 *   document.addEventListener('dismac:scene-updated', (e) => viewer.refresh(e.detail.node_id));
 *
 *   // 3) Al navegar (SPA) se libera:
 *   bridge.stop();
 *
 * Evento del servidor: "warehouse.scene_updated" (ver WarehouseSceneUpdated). Evento del DOM:
 * "dismac:scene-updated" con `detail = {node_id, reason, topic, channel}`.
 */
(function (global) {
    'use strict';

    var SCENE_EVENT = 'warehouse.scene_updated';
    var SCENE_TOPIC = 'warehouse';
    var SCENE_DOM_EVENT = 'dismac:scene-updated';

    /** ¿Hay transporte de tiempo real disponible (Echo montado)? */
    function available() {
        return !!(global.Echo && typeof global.Echo.private === 'function');
    }

    function privateName(channel) {
        if (typeof channel !== 'string' || channel === '') {
            return null;
        }
        return channel.indexOf('private-') === 0 ? channel : 'private-' + channel;
    }

    function plainName(channel) {
        if (typeof channel !== 'string') {
            return '';
        }
        return channel.indexOf('private-') === 0 ? channel.slice('private-'.length) : channel;
    }

    /**
     * Suscripción genérica a un canal privado + evento. Devuelve un control con `stop()`. Si no hay Echo, no
     * hace nada (y `stop()` es inocuo): la página conserva su refresco por tiempo como respaldo.
     *
     * @param {string}   channel  nombre del canal (con o sin "private-")
     * @param {string}   event    nombre del evento del servidor (broadcastAs), sin el punto inicial
     * @param {function} handler  recibe la carga del evento
     */
    function subscribe(channel, event, handler) {
        var plain = plainName(channel);
        if (!available() || plain === '' || typeof handler !== 'function') {
            return { stop: function () {} };
        }

        // Echo usa el punto inicial para escuchar un broadcastAs "con nombre" (sin namespace de app).
        var dotted = '.' + event;
        var subscription = global.Echo.private(plain);
        var stopped = false;

        try {
            subscription.listen(dotted, handler);
        } catch (err) {
            // Un error al suscribir no debe tumbar la página: queda el respaldo por tiempo.
            if (global.console && global.console.warn) {
                global.console.warn('[dismac-realtime] no se pudo suscribir a', plain, err);
            }
            return { stop: function () {} };
        }

        return {
            stop: function () {
                if (stopped) {
                    return;
                }
                stopped = true;
                try {
                    subscription.stopListening(dotted);
                    if (typeof global.Echo.leave === 'function') {
                        global.Echo.leave(privateName(plain));
                    }
                } catch (err) {
                    /* liberar es best-effort */
                }
            },
        };
    }

    /**
     * Puente genérico: suscribe a un canal/evento y, por cada hecho, (a) llama `onUpdate(data)` si se pasó y
     * (b) despacha un CustomEvent del DOM `domEvent` sobre `target` (document por defecto) con la carga en
     * `detail`. Devuelve el control con `stop()`.
     *
     * @param {Object} opts {channel, event, topic, domEvent, onUpdate, target}
     */
    function bridge(opts) {
        opts = opts || {};
        var event = opts.event || SCENE_EVENT;
        var topic = opts.topic || SCENE_TOPIC;
        var domEvent = opts.domEvent || SCENE_DOM_EVENT;
        var target = opts.target || (global.document || null);
        var onUpdate = typeof opts.onUpdate === 'function' ? opts.onUpdate : null;
        var channel = opts.channel;

        return subscribe(channel, event, function (payload) {
            var data = payload || {};
            if (onUpdate) {
                try {
                    onUpdate(data);
                } catch (err) {
                    if (global.console && global.console.error) {
                        global.console.error('[dismac-realtime] onUpdate', err);
                    }
                }
            }
            if (target && typeof global.CustomEvent === 'function' && typeof target.dispatchEvent === 'function') {
                target.dispatchEvent(new global.CustomEvent(domEvent, {
                    detail: {
                        node_id: data.node_id || null,
                        reason: data.reason || null,
                        topic: topic,
                        channel: plainName(channel),
                    },
                }));
            }
        });
    }

    /**
     * Puente específico de la ESCENA del gemelo del almacén: canal del tema "warehouse" + evento
     * "warehouse.scene_updated". Azúcar sobre `bridge`.
     *
     * @param {Object} opts {channel, onUpdate, target}
     */
    function sceneBridge(opts) {
        opts = opts || {};
        return bridge({
            channel: opts.channel,
            event: SCENE_EVENT,
            topic: SCENE_TOPIC,
            domEvent: SCENE_DOM_EVENT,
            onUpdate: opts.onUpdate,
            target: opts.target,
        });
    }

    global.DismacRealtime = {
        available: available,
        subscribe: subscribe,
        bridge: bridge,
        sceneBridge: sceneBridge,
        SCENE_EVENT: SCENE_EVENT,
        SCENE_TOPIC: SCENE_TOPIC,
        SCENE_DOM_EVENT: SCENE_DOM_EVENT,
    };
})(window);
