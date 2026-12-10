// Escenario de PICO (spike): simula una avalancha brusca de tráfico sobre las lecturas calientes
// (p. ej. una campaña, un envío masivo de notificaciones que manda a todos a rastrear a la vez).
//
// Usa `ramping-arrival-rate`: fija ITERACIONES POR SEGUNDO (carga abierta, independiente de si el
// server se ralentiza), que es lo correcto para medir degradación bajo pico. El pool de VUs crece
// según haga falta hasta `maxVUs`.
//
// Objetivo: ver cómo se comportan p95/p99 y la tasa de error cuando el tráfico salta de golpe y si
// el sistema se recupera al bajar.
//
// Lanzamiento:
//   k6 run -e BASE_URL=https://staging.example -e APP_TOKEN=... \
//          -e TRACKING_REFERENCE=... -e SHIPMENT_ID=... -e VEHICLE_ID=... spike.js

import { hotMix } from './lib/endpoints.js';
import { thresholds } from './lib/thresholds.js';

// Techos parametrizables por entorno para adaptar el pico al tamaño del ambiente (local vs staging).
const PEAK_RPS = parseInt(__ENV.PEAK_RPS || '200', 10); // iteraciones/seg en el pico
const MAX_VUS = parseInt(__ENV.MAX_VUS || '400', 10);

export const options = {
  scenarios: {
    spike: {
      executor: 'ramping-arrival-rate',
      exec: 'spikeHit',
      startRate: 5, // iteraciones/seg iniciales
      timeUnit: '1s',
      preAllocatedVUs: Math.min(50, MAX_VUS),
      maxVUs: MAX_VUS,
      stages: [
        { duration: '30s', target: 10 }, // base tranquila
        { duration: '10s', target: PEAK_RPS }, // SALTO brusco al pico
        { duration: '1m', target: PEAK_RPS }, // se sostiene el pico
        { duration: '20s', target: 10 }, // vuelta a la base
        { duration: '30s', target: 10 }, // ventana de recuperación
      ],
    },
  },
  thresholds: thresholds,
  summaryTrendStats: ['avg', 'min', 'med', 'p(95)', 'p(99)', 'max'],
};

export function spikeHit() {
  hotMix();
}
