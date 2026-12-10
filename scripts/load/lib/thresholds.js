// Umbrales (SLA de la prueba) y perfiles de carga reutilizados por todos los escenarios.
//
// Los umbrales se expresan por métrica. Si alguno se incumple, k6 marca la corrida como fallida
// (exit code != 0), lo que sirve para un game-day o un gate de CI.

// Umbrales globales de latencia y error. p95/p99 de http_req_duration y tasa de error < 1%.
export const thresholds = {
  // Latencia global de todas las peticiones.
  http_req_duration: ['p(95)<400', 'p(99)<800'],
  // Menos del 1% de peticiones fallidas (status no 2xx/3xx a ojos de k6).
  http_req_failed: ['rate<0.01'],
  // Menos del 1% de checks fallidos en total.
  checks: ['rate>0.99'],

  // Umbrales por endpoint (latencia). Las lecturas cacheadas (KPIs) deben ser las más rápidas.
  'lat_kpis_daily': ['p(95)<150', 'p(99)<300'],
  'lat_plans': ['p(95)<450', 'p(99)<900'],
  'lat_delivery_detail': ['p(95)<400', 'p(99)<800'],
  'lat_driver_route': ['p(95)<500', 'p(99)<1000'],
  'lat_public_tracking': ['p(95)<300', 'p(99)<600'],

  // Tasa de error por endpoint < 1%.
  'err_kpis_daily': ['rate<0.01'],
  'err_plans': ['rate<0.01'],
  'err_delivery_detail': ['rate<0.01'],
  'err_driver_route': ['rate<0.01'],
  'err_public_tracking': ['rate<0.01'],
};

// Perfiles de ramp-up para el escenario principal (hot-reads.js), seleccionables por __ENV PROFILE.
//
//  - smoke: humo, poca carga, valida que todo responde.
//  - load:  carga nominal con subida y bajada graduales.
//  - spike:  (se usa en spike.js) pico brusco.
//  - soak:   (se usa en soak.js) carga sostenida.
export const stageProfiles = {
  // Humo: 2 VUs por ~1 min. Para validar el setup y las credenciales antes de cargar en serio.
  smoke: [
    { duration: '30s', target: 2 },
    { duration: '30s', target: 2 },
  ],
  // Carga nominal: sube a 50 VUs, sostiene, baja. ~6 min.
  load: [
    { duration: '1m', target: 20 }, // ramp-up suave
    { duration: '2m', target: 50 }, // carga
    { duration: '2m', target: 50 }, // meseta
    { duration: '1m', target: 0 }, // ramp-down
  ],
};

// Devuelve las stages del perfil pedido por entorno (por defecto 'smoke', el más seguro).
export function selectedStages() {
  const profile = (__ENV.PROFILE || 'smoke').toLowerCase();
  return stageProfiles[profile] || stageProfiles.smoke;
}
