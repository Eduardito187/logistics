// Escenario principal: LECTURAS CALIENTES de la plataforma, un `scenario` de k6 por endpoint,
// corriendo en paralelo con el mismo perfil de ramp-up (smoke → carga → pico), seleccionable por
// __ENV PROFILE (ver lib/thresholds.js).
//
// Cubre:
//   - GET /app/kpis/daily         (valida el beneficio de la caché Valkey)
//   - GET /app/plans              (filtros status / q / execution_status, paginación opt-in)
//   - GET /app/deliveries/{id}    (detalle de entrega)
//   - GET /app/vehicles/{id}/route (ruta del chofer)
//   - tracking público            (sin auth de usuario)
//
// Lanzamiento (ver scripts/load/README.md):
//   k6 run -e BASE_URL=https://staging.example -e APP_TOKEN=... -e PROFILE=load \
//          -e SHIPMENT_ID=... -e VEHICLE_ID=... -e TRACKING_REFERENCE=... hot-reads.js

import { kpisDaily, plans, deliveryDetail, driverRoute, publicTracking } from './lib/endpoints.js';
import { thresholds, selectedStages } from './lib/thresholds.js';

const stages = selectedStages();

// Un `ramping-vus` por endpoint: todos arrancan juntos y comparten el mismo perfil de carga.
// `exec` apunta a la función exportada de abajo. Pausa realista de 1s entre iteraciones.
function scenario(exec, startDelay) {
  return {
    executor: 'ramping-vus',
    exec: exec,
    startVUs: 0,
    stages: stages,
    startTime: startDelay || '0s',
    gracefulRampDown: '15s',
    gracefulStop: '15s',
  };
}

export const options = {
  scenarios: {
    kpis_daily: scenario('scKpisDaily'),
    plans: scenario('scPlans'),
    delivery_detail: scenario('scDeliveryDetail'),
    driver_route: scenario('scDriverRoute'),
    public_tracking: scenario('scPublicTracking'),
  },
  thresholds: thresholds,
  // Resumen con percentiles útiles.
  summaryTrendStats: ['avg', 'min', 'med', 'p(95)', 'p(99)', 'max'],
};

// Funciones `exec` de cada scenario. k6 corre cada una en su propio pool de VUs.
export function scKpisDaily() {
  kpisDaily();
}
export function scPlans() {
  plans();
}
export function scDeliveryDetail() {
  deliveryDetail();
}
export function scDriverRoute() {
  driverRoute();
}
export function scPublicTracking() {
  publicTracking();
}

// Resumen amigable al final (además del estándar de k6).
export function handleSummary(data) {
  return {
    stdout: textSummary(data),
  };
}

// Pequeño resumen de texto sin dependencias externas (CERO CDN / sin imports remotos).
function textSummary(data) {
  const m = data.metrics;
  const line = (label, metric, field) => {
    if (!metric || metric.values[field] === undefined) {
      return `  ${label}: s/d`;
    }
    return `  ${label}: ${metric.values[field].toFixed(1)} ms`;
  };
  return [
    '',
    '── Resumen lecturas calientes ───────────────────────────────',
    line('KPIs del día       p95', m.lat_kpis_daily, 'p(95)'),
    line('Planes             p95', m.lat_plans, 'p(95)'),
    line('Detalle entrega    p95', m.lat_delivery_detail, 'p(95)'),
    line('Ruta del chofer    p95', m.lat_driver_route, 'p(95)'),
    line('Tracking público   p95', m.lat_public_tracking, 'p(95)'),
    `  Checks OK: ${((m.checks ? m.checks.values.rate : 0) * 100).toFixed(2)}%`,
    `  Cache HIT (KPIs): ${m.kpis_cache_hits ? m.kpis_cache_hits.values.count : 0}`,
    '─────────────────────────────────────────────────────────────',
    '',
  ].join('\n');
}
