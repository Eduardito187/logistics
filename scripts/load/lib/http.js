// Helpers compartidos de la suite de carga k6.
//
// Lee TODA la configuración sensible (URL base, tokens, ids de prueba) desde variables de entorno
// (`__ENV`). NUNCA se hardcodean secretos ni datos reales acá: si falta un token o un id, el helper
// usa un placeholder vacío y el check de la respuesta lo deja en evidencia.
//
// El contrato de error de la API es RFC 7807 (application/problem+json): ante un fallo, el cuerpo
// trae `detail` y `error.message`. Estos helpers lo tienen en cuenta al reportar.

import http from 'k6/http';
import { check } from 'k6';
import { Trend, Rate, Counter } from 'k6/metrics';

// ── Configuración por entorno ──────────────────────────────────────────────

// URL base SIN slash final. Apuntar SIEMPRE a staging o local, jamás a producción sin permiso.
export const BASE_URL = (__ENV.BASE_URL || 'http://localhost:8080').replace(/\/+$/, '');

// Token bearer de la app interna (Sanctum, esquema `appBearer`). Obligatorio para los endpoints /app/*.
export const APP_TOKEN = __ENV.APP_TOKEN || '';

// Credencial opcional del canal público (según despliegue, el tracking público puede pedirla).
export const CHANNEL_TOKEN = __ENV.CHANNEL_TOKEN || '';

// Ids/fechas de prueba. Son PLACEHOLDERS: se pasan por entorno o por un data file de ejemplo.
export const SHIPMENT_ID = __ENV.SHIPMENT_ID || '';
export const VEHICLE_ID = __ENV.VEHICLE_ID || '';
export const TRACKING_REFERENCE = __ENV.TRACKING_REFERENCE || '';
export const KPIS_DATE = __ENV.KPIS_DATE || ''; // YYYY-MM-DD; vacío = HOY (lo resuelve el server).

// Ruta del tracking público. Por defecto la puerta de canales por referencia de pedido.
export const TRACKING_PATH = (__ENV.TRACKING_PATH || '/api/v1/channels/tracking/by-order').replace(/\/+$/, '');

// Prefijo de la puerta app.
export const APP_PREFIX = '/api/v1/app';

// ── Métricas custom ─────────────────────────────────────────────────────────
// Un Trend de latencia y un Rate de error por endpoint, para leer p95/p99 y tasa de fallo por separado.

export const latency = {
  kpis_daily: new Trend('lat_kpis_daily', true),
  plans: new Trend('lat_plans', true),
  delivery_detail: new Trend('lat_delivery_detail', true),
  driver_route: new Trend('lat_driver_route', true),
  public_tracking: new Trend('lat_public_tracking', true),
};

export const errors = {
  kpis_daily: new Rate('err_kpis_daily'),
  plans: new Rate('err_plans'),
  delivery_detail: new Rate('err_delivery_detail'),
  driver_route: new Rate('err_driver_route'),
  public_tracking: new Rate('err_public_tracking'),
};

// Contador de respuestas servidas por caché (Valkey): el endpoint de KPIs debería traer X-Cache: HIT
// bajo carga sostenida. Si el proyecto no emite ese header, el contador queda en cero sin romper nada.
export const cacheHits = new Counter('kpis_cache_hits');

// ── Cabeceras ────────────────────────────────────────────────────────────────

// Cabeceras autenticadas para la puerta app (token por usuario+dispositivo).
export function appHeaders(extra) {
  return Object.assign(
    {
      Authorization: `Bearer ${APP_TOKEN}`,
      Accept: 'application/json',
    },
    extra || {},
  );
}

// Cabeceras del canal público. Solo agrega Authorization si hay credencial de canal configurada.
export function channelHeaders(extra) {
  const base = { Accept: 'application/json' };
  if (CHANNEL_TOKEN !== '') {
    base.Authorization = `Bearer ${CHANNEL_TOKEN}`;
  }
  return Object.assign(base, extra || {});
}

// ── Ejecutor de GET con checks + métricas ────────────────────────────────────

// Hace un GET, registra latencia/errores por endpoint y valida status + forma mínima del cuerpo.
//
//  - name:         clave del endpoint (debe existir en `latency`/`errors`).
//  - url:          URL absoluta a pedir.
//  - headers:      cabeceras de la petición.
//  - shapeCheck:   función (body) => bool que valida la forma mínima esperada (opcional).
//  - okStatuses:   estados considerados correctos (por defecto [200]).
export function getChecked(name, url, headers, shapeCheck, okStatuses) {
  const ok = okStatuses || [200];
  const res = http.get(url, { headers: headers, tags: { endpoint: name } });

  latency[name].add(res.timings.duration);

  // Detecta el beneficio de la caché Valkey en KPIs (header informativo, si existe).
  if (name === 'kpis_daily') {
    const cacheHeader = res.headers['X-Cache'] || res.headers['X-Cache-Status'] || '';
    if (String(cacheHeader).toUpperCase().indexOf('HIT') !== -1) {
      cacheHits.add(1);
    }
  }

  let body = null;
  try {
    body = res.json();
  } catch (e) {
    body = null;
  }

  const passed = check(res, {
    [`${name}: status esperado`]: (r) => ok.indexOf(r.status) !== -1,
    [`${name}: forma mínima`]: () => (shapeCheck ? shapeCheck(body) : true),
  });

  // Error = el check falló. Alimenta el Rate por endpoint (umbral de error < 1%).
  errors[name].add(!passed);

  return res;
}

// Elige un elemento de una lista de forma pseudo-aleatoria (para repartir ids de prueba).
export function pick(list) {
  if (!list || list.length === 0) {
    return '';
  }
  return list[Math.floor(Math.random() * list.length)];
}
