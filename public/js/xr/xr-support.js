/*
 * MÓDULO XR — Detección de soporte (XR-001..003).
 *
 * Helpers de feature-detection por `navigator.xr`. El XR de la plataforma es TOLERANTE por completo: donde el
 * dispositivo no soporta una sesión, el botón NO se muestra y la vista degrada al 3D normal (el gemelo
 * del almacén). No hace I/O ni llama afuera (CERO CDN): solo consulta la API WebXR del navegador.
 *
 * WebXR exige contexto seguro (https o localhost). En contexto inseguro `navigator.xr` suele no existir;
 * igual se comprueba de forma defensiva para no romper nunca.
 */

// ¿El navegador expone la API WebXR Device? (No implica que haya un visor conectado.)
export function hasWebXr() {
    return typeof navigator !== 'undefined' && !!navigator.xr;
}

// ¿Estamos en un contexto seguro? WebXR no arranca sesiones fuera de https/localhost.
export function isSecureContextOk() {
    return typeof window !== 'undefined' && (window.isSecureContext === true);
}

/**
 * ¿El dispositivo soporta un modo de sesión ('immersive-vr' | 'immersive-ar')?
 * Resuelve SIEMPRE a boolean (nunca rechaza): ante cualquier error devuelve false para degradar.
 *
 * @param  string mode  Modo de sesión WebXR a consultar.
 * @return Promise<boolean>
 */
export async function isSessionSupported(mode) {
    if (!hasWebXr() || typeof navigator.xr.isSessionSupported !== 'function') {
        return false;
    }
    try {
        return (await navigator.xr.isSessionSupported(mode)) === true;
    } catch (_e) {
        return false;
    }
}

// Atajo: ¿hay walk-through VR inmersivo disponible? (XR-001)
export function supportsImmersiveVr() {
    return isSessionSupported('immersive-vr');
}

// Atajo: ¿hay AR inmersivo disponible? (XR-002/003). iOS Safari NO expone WebXR: ahí AR cae a model-viewer.
export function supportsImmersiveAr() {
    return isSessionSupported('immersive-ar');
}
