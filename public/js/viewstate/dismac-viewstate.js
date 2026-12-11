/**
 * dismac-viewstate — Estado de vista COMPARTIBLE en la querystring (EX-004: deep-links a vistas).
 * ─────────────────────────────────────────────────────────────────────────────────────────────────────
 * Módulo ESM self-host (CERO CDN) y AGNÓSTICO del dominio: serializa/parsea el estado de una vista
 * (visor 3D, mapa o grafo) a un querystring estable, para reproducir "nodo + cámara + capa + instante".
 * Lo consumen las páginas 3D/mapas/grafo SIN acoplarse entre sí: todas acuerdan ESTE formato.
 *
 * ────────────────────────────────────────────────────────────────────────────────────────────────────
 * FORMATO (contrato del deep-link) — todas las claves son opcionales; se omite lo que no aplica:
 *
 *   v     string   vista/escena activa           p. ej. "network" | "states" | "warehouse" | "truck"
 *   n     string   nodo/objeto enfocado           código legible (NUNCA UUID), p. ej. "CD-SCZ"
 *   layer string   capa/modo de color activo      p. ej. "sla" | "volume" | "heatmap"
 *   t     string   instante (time-travel)         epoch en ms, o ISO-8601; se preserva tal cual
 *   cam   string   cámara, como lista separada por "_":
 *                    - 2D (grafo/mapa plano):  "zoom_cx_cy"   (zoom y centro en coords de mundo)
 *                    - geo (MapLibre):         "lng_lat_zoom_bearing_pitch"
 *                    - 3D (three):             "px_py_pz_tx_ty_tz"  (posición y target de la cámara)
 *                  El módulo NO interpreta `cam`: lo trata como texto opaco; cada página elige su forma.
 *
 * Ejemplo:  ?v=network&n=CD-SCZ&layer=sla&cam=1.8_120_-40
 *
 * Diseño: números se redondean a 4 decimales para URLs cortas y estables; los valores se codifican con
 * encodeURIComponent. Parsear es tolerante (valores ausentes/ inválidos → se ignoran). No hay PII: los
 * nodos van por código, nunca por identificador crudo.
 * ────────────────────────────────────────────────────────────────────────────────────────────────────
 */

'use strict';

/** Claves reconocidas del contrato (en este orden al serializar, para URLs deterministas). */
const KEYS = ['v', 'n', 'layer', 't', 'cam'];

/** Redondea a 4 decimales y limpia el "-0" para que la URL sea estable. */
function round4(value) {
    const n = Math.round(Number(value) * 1e4) / 1e4;
    return Object.is(n, -0) ? 0 : n;
}

/**
 * Arma el segmento `cam` desde una lista de números (cualquier longitud). Devuelve "" si no hay números
 * finitos, para que la cámara se omita de la URL.
 * @param {Array<number>} parts
 * @returns {string}
 */
export function encodeCamera(parts) {
    if (!Array.isArray(parts) || !parts.length) {
        return '';
    }
    const clean = [];
    for (let i = 0; i < parts.length; i++) {
        const n = Number(parts[i]);
        if (!Number.isFinite(n)) {
            return '';
        }
        clean.push(round4(n));
    }
    return clean.join('_');
}

/**
 * Parsea el segmento `cam` a una lista de números. Devuelve [] si está ausente o es inválido.
 * @param {string|null|undefined} cam
 * @returns {Array<number>}
 */
export function decodeCamera(cam) {
    if (typeof cam !== 'string' || cam === '') {
        return [];
    }
    const out = [];
    const parts = cam.split('_');
    for (let i = 0; i < parts.length; i++) {
        const n = Number(parts[i]);
        if (!Number.isFinite(n)) {
            return [];
        }
        out.push(n);
    }
    return out;
}

/**
 * Serializa un objeto de estado a querystring (sin el "?"). Omite claves vacías/ausentes.
 * @param {{v?: string, n?: string, layer?: string, t?: string|number, cam?: string|Array<number>}} state
 * @returns {string}
 */
export function serialize(state) {
    state = state || {};
    const params = [];
    for (let i = 0; i < KEYS.length; i++) {
        const key = KEYS[i];
        let value = state[key];
        if (key === 'cam' && Array.isArray(value)) {
            value = encodeCamera(value);
        }
        if (value === null || value === undefined) {
            continue;
        }
        value = String(value);
        if (value === '') {
            continue;
        }
        params.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    }
    return params.join('&');
}

/**
 * Parsea un querystring (o `location.search`) al objeto de estado. Solo devuelve las claves del contrato.
 * @param {string} [query]  por defecto, window.location.search
 * @returns {{v?: string, n?: string, layer?: string, t?: string, cam?: string}}
 */
export function parse(query) {
    if (query === undefined || query === null) {
        query = (typeof window !== 'undefined' && window.location) ? window.location.search : '';
    }
    const out = {};
    let params;
    try {
        params = new URLSearchParams(String(query).replace(/^\?/, ''));
    } catch (error) {
        return out;
    }
    for (let i = 0; i < KEYS.length; i++) {
        const key = KEYS[i];
        if (params.has(key)) {
            const value = params.get(key);
            if (value !== null && value !== '') {
                out[key] = value;
            }
        }
    }
    return out;
}

/**
 * Construye una URL ABSOLUTA compartible: base + querystring del estado. Preserva el path y pisa solo las
 * claves del contrato que el estado trae (deja el resto de la query intactas).
 * @param {{v?: string, n?: string, layer?: string, t?: string|number, cam?: string|Array<number>}} state
 * @param {string} [base]  por defecto, la URL actual
 * @returns {string}
 */
export function toUrl(state, base) {
    const href = base || ((typeof window !== 'undefined' && window.location) ? window.location.href : '');
    let url;
    try {
        url = new URL(href);
    } catch (error) {
        // Sin URL base válida: devolvemos solo el querystring.
        const qs = serialize(state);
        return qs ? '?' + qs : '';
    }
    // Partimos de las query existentes y pisamos/eliminamos solo las claves del contrato.
    const serialized = parse(serialize(state));
    for (let i = 0; i < KEYS.length; i++) {
        const key = KEYS[i];
        if (serialized[key] !== undefined) {
            url.searchParams.set(key, serialized[key]);
        } else {
            url.searchParams.delete(key);
        }
    }
    return url.toString();
}

/**
 * Reemplaza la URL del navegador con el estado SIN recargar ni empujar al historial (replaceState). Útil
 * para que la barra de direcciones refleje "lo que estoy viendo" y sea copiable. No-op fuera del navegador.
 * @param {{v?: string, n?: string, layer?: string, t?: string|number, cam?: string|Array<number>}} state
 */
export function pushToLocation(state) {
    if (typeof window === 'undefined' || !window.history || !window.history.replaceState) {
        return;
    }
    try {
        window.history.replaceState(window.history.state, '', toUrl(state));
    } catch (error) {
        /* algunos entornos (sandbox) prohíben replaceState: se ignora en silencio. */
    }
}

export default { serialize, parse, toUrl, pushToLocation, encodeCamera, decodeCamera };
