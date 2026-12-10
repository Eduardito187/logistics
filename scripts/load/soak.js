// Escenario SOSTENIDO (soak corto): mantiene una carga constante durante varios minutos para ver
// degradación lenta (fugas de memoria, caché que se enfría, pools de conexión agotados, lag del
// outbox). No busca el máximo, sino la ESTABILIDAD en el tiempo.
//
// Usa `constant-arrival-rate`: iteraciones/seg fijas durante toda la duración.
//
// Lanzamiento (soak corto por defecto, 10 min; subir DURATION para un soak real):
//   k6 run -e BASE_URL=https://staging.example -e APP_TOKEN=... \
//          -e TRACKING_REFERENCE=... -e SHIPMENT_ID=... -e VEHICLE_ID=... soak.js

import { hotMix } from './lib/endpoints.js';
import { thresholds } from './lib/thresholds.js';

const RPS = parseInt(__ENV.SOAK_RPS || '50', 10); // iteraciones/seg sostenidas
const DURATION = __ENV.DURATION || '10m'; // soak corto; subir para uno largo
const MAX_VUS = parseInt(__ENV.MAX_VUS || '150', 10);

export const options = {
  scenarios: {
    soak: {
      executor: 'constant-arrival-rate',
      exec: 'soakHit',
      rate: RPS,
      timeUnit: '1s',
      duration: DURATION,
      preAllocatedVUs: Math.min(50, MAX_VUS),
      maxVUs: MAX_VUS,
    },
  },
  thresholds: thresholds,
  summaryTrendStats: ['avg', 'min', 'med', 'p(95)', 'p(99)', 'max'],
};

export function soakHit() {
  hotMix();
}
