// Un helper por endpoint caliente. Cada función hace la petición con sus checks de status y forma
// mínima. Se reutilizan desde el escenario principal (hot-reads.js), el spike y el soak.
//
// Ninguna función asume datos reales: los ids llegan por __ENV (ver lib/http.js). Si falta un id, la
// función simplemente no pega a ese endpoint y lo deja anotado en la consola (una sola vez).

import {
  BASE_URL,
  APP_PREFIX,
  TRACKING_PATH,
  SHIPMENT_ID,
  VEHICLE_ID,
  TRACKING_REFERENCE,
  KPIS_DATE,
  appHeaders,
  channelHeaders,
  getChecked,
} from './http.js';

// Avisos "falta id" una sola vez por VU, para no ensuciar la salida.
const warned = {};
function warnOnce(key, msg) {
  if (!warned[key]) {
    warned[key] = true;
    console.warn(msg);
  }
}

// 1) KPIs del día — valida el beneficio de la caché Valkey (ver header X-Cache en lib/http.js).
export function kpisDaily() {
  const qs = KPIS_DATE !== '' ? `?date=${KPIS_DATE}` : '';
  const url = `${BASE_URL}${APP_PREFIX}/kpis/daily${qs}`;
  return getChecked(
    'kpis_daily',
    url,
    appHeaders(),
    // Forma mínima: envelope { data: {...} }.
    (body) => body !== null && typeof body === 'object' && body.data !== undefined,
  );
}

// 2) Listado de planes con filtros (status / q / execution_status). Paginación opt-in.
export function plans() {
  // Filtros de ejemplo; ajustables por entorno si hiciera falta. No dependen de datos reales.
  const status = __ENV.PLANS_STATUS || 'published';
  const execStatus = __ENV.PLANS_EXECUTION_STATUS || '';
  const q = __ENV.PLANS_Q || '';
  const perPage = __ENV.PER_PAGE || '20';

  const params = [`status=${encodeURIComponent(status)}`, `per_page=${perPage}`];
  if (execStatus !== '') {
    params.push(`execution_status=${encodeURIComponent(execStatus)}`);
  }
  if (q !== '') {
    params.push(`q=${encodeURIComponent(q)}`);
  }

  const url = `${BASE_URL}${APP_PREFIX}/plans?${params.join('&')}`;
  return getChecked(
    'plans',
    url,
    appHeaders(),
    // Forma mínima: un envelope con `data` (lista) y, si hay paginación, `meta`.
    (body) => body !== null && typeof body === 'object' && body.data !== undefined,
  );
}

// 3) Detalle de entrega por id de envío.
export function deliveryDetail() {
  if (SHIPMENT_ID === '') {
    warnOnce('shipment', '[skip] delivery_detail: definí SHIPMENT_ID para probar este endpoint.');
    return null;
  }
  const url = `${BASE_URL}${APP_PREFIX}/deliveries/${SHIPMENT_ID}`;
  return getChecked(
    'delivery_detail',
    url,
    appHeaders(),
    (body) => body !== null && typeof body === 'object' && body.data !== undefined,
    // 404 es una respuesta legítima si el id de prueba no existe en el entorno; no la contamos como error.
    [200, 404],
  );
}

// 4) Ruta del chofer (DriverRoute) por id de vehículo.
export function driverRoute() {
  if (VEHICLE_ID === '') {
    warnOnce('vehicle', '[skip] driver_route: definí VEHICLE_ID para probar este endpoint.');
    return null;
  }
  const url = `${BASE_URL}${APP_PREFIX}/vehicles/${VEHICLE_ID}/route`;
  return getChecked(
    'driver_route',
    url,
    appHeaders(),
    (body) => body !== null && typeof body === 'object' && body.data !== undefined,
    [200, 404],
  );
}

// 5) Tracking público (sin auth de usuario; según despliegue puede pedir credencial de canal).
export function publicTracking() {
  if (TRACKING_REFERENCE === '') {
    warnOnce('tracking', '[skip] public_tracking: definí TRACKING_REFERENCE (id externo del pedido o UUID).');
    return null;
  }
  const url = `${BASE_URL}${TRACKING_PATH}/${encodeURIComponent(TRACKING_REFERENCE)}`;
  return getChecked(
    'public_tracking',
    url,
    channelHeaders(),
    (body) => body !== null && typeof body === 'object',
    [200, 404],
  );
}

// Mezcla ponderada de las lecturas calientes, para spike/soak: simula el tráfico real donde el
// tracking público y los KPIs dominan, y las lecturas por id son menos frecuentes.
export function hotMix() {
  const r = Math.random();
  if (r < 0.35) {
    publicTracking();
  } else if (r < 0.65) {
    kpisDaily();
  } else if (r < 0.8) {
    plans();
  } else if (r < 0.9) {
    deliveryDetail();
  } else {
    driverRoute();
  }
}
