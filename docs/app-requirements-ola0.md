# Requerimientos para la App Flutter — OLA 0 (Cimientos transversales)

Fecha: 2026-12-01
Autor: Backend (generado automáticamente)

Estos cambios del backend requieren adaptaciones en la app Flutter para funcionar correctamente.

---

## 0.1 — Entrega parcial por bulto

### Nuevo estado de envío: `PARTIALLY_DELIVERED`

El backend ahora emite un estado intermedio `PARTIALLY_DELIVERED` para envíos donde el chofer
entregó ALGUNOS bultos pero no todos. La app debe reconocerlo en:

- **Tracking del cliente**: mostrar "Entrega parcial" como estado visible.
- **Lista de pedidos del chofer**: el envío sigue activo (no cerrado); el chofer puede seguir
  haciendo POD de los bultos restantes.

**Flujo del POD por unidades:**
1. El chofer escanea/confirma los bultos que entrega en esta parada.
2. El backend recibe `delivered_unit_ids` (lista de IDs de unidad entregados en este lote).
3. Si quedan bultos por entregar → el envío pasa a `PARTIALLY_DELIVERED`.
4. Cuando se entregan todos → pasa a `DELIVERED` automáticamente.

**Cambios en la app:**
- Reconocer `PARTIALLY_DELIVERED` en el enum de estados de envío.
- En la pantalla de POD: permitir seleccionar UN SUBCONJUNTO de las unidades del envío (no
  obligar a marcar todas para cerrar).
- Mostrar las unidades ya entregadas (read-only) y las pendientes (seleccionables).
- En la pantalla de tracking: mostrar "Entrega parcial — X de Y bultos entregados".

**Payload del evento** (llega por socket `shipment.updated`):
```json
{
  "shipment_id": "uuid",
  "status": "PARTIALLY_DELIVERED",
  "delivered_unit_ids": ["unit-1", "unit-3"],
  "total_units": 5
}
```

**Tracking por unidad** — cada unidad tiene su propio estado:
- Cuando se entrega parcialmente, las unidades del lote pasan a `DELIVERED` individualmente.
- Las unidades no entregadas siguen en su estado anterior.
- La app puede mostrar el estado por unidad en el detalle del envío.

**Legacy:** Si `total_units` = 0 en el envío, el comportamiento es el anterior (un POD cierra
todo como `DELIVERED`). No hace falta cambio en la app para pedidos legacy.

---

## 0.2 — Firma digital configurable

### Nuevo campo en `GET /app/app-config`

```json
{
  "field": {
    "geofence_radius_m": 150,
    "signature_required": true|false
  }
}
```

**Comportamiento esperado:**
- `signature_required: false` (default): el chofer cierra el POD con foto + confirmación
  QR/texto. NO se muestra el pad de firma.
- `signature_required: true`: el chofer DEBE recoger la firma del cliente en un pad digital
  antes de poder cerrar el POD. Sin firma → no se puede completar la entrega.

**Cambios en la app:**
- Leer `field.signature_required` del app-config (ya se recarga periódicamente).
- Si es `true`: mostrar un paso de firma (canvas táctil) en el flujo de POD, ANTES de enviar.
- Adjuntar la imagen de la firma como parte de la evidencia del POD (campo adicional en el POST).
- Si es `false`: ocultar completamente el paso de firma (flujo actual sin cambios).

**Nota:** El admin puede activar/desactivar la firma en cualquier momento desde
Configuración → Delivery → "Require customer signature". El cambio se refleja en el próximo
ciclo de polling del app-config.

---

## 0.3 — Reprogramación desde el chofer

### El chofer puede reprogramar pedidos de su ruta

El endpoint existente `POST /app/shipments/reschedule` ahora acepta el rol `chofer`.

**Restricciones del chofer:**
- Solo puede enviar `shipment_ids` (reprogramación puntual, no masiva por camión/ciudad).
- Máximo 5 pedidos por request.
- Solo puede reprogramar pedidos asignados a su ruta (el backend valida el scope).

**Cambios en la app:**
- En la pantalla de detalle del pedido (parada de la ruta): agregar botón "Reprogramar" para
  el chofer.
- Flujo: el chofer selecciona la nueva fecha → preview → confirmar.
- Usar los mismos endpoints:
  - `POST /app/shipments/reschedule/preview` con `{ "scope": { "shipment_ids": ["..."] }, "target_date": "YYYY-MM-DD" }`
  - `POST /app/shipments/reschedule` para aplicar.
- Manejar el error `driver_batch_limit` (403) si intenta más de 5 a la vez.
- Manejar el error `out_of_scope_assignment` (403) si el pedido no es de su ruta.

---

## 0.4 — Saltar parada y reordenar ruta

### Nuevo estado de parada: `SKIPPED`

El chofer puede saltar una parada temporalmente y volver a ella más tarde.

**Nuevo enum `RouteStopStatus`:**
```
PENDING    → por atender (actual)
SKIPPED    → saltada temporalmente (NUEVO)
COMPLETED  → entregada
FAILED     → intento fallido
RESCHEDULED → sacada por incidente mayor
```

`SKIPPED` NO es terminal: la parada sigue en la ruta y el chofer puede retomar la.

### Endpoints (implementados)

**Saltar parada:**
```
POST /app/deliveries/{shipmentId}/skip
Body: { "occurred_at": "2026-12-01T10:30:00-04:00", "reason": "cerrado temporalmente" }
Response: 200 { "data": { <DriverRouteStop> } }
```
`reason` es opcional. `occurred_at` es obligatorio (reloj del dispositivo).

**Retomar parada saltada:**
```
POST /app/deliveries/{shipmentId}/unskip
Body: { "occurred_at": "2026-12-01T10:35:00-04:00" }
Response: 200 { "data": { <DriverRouteStop> } }
```

**Reordenar paradas:**
```
POST /app/vehicles/{vehicleId}/route/reorder
Body: { "shipment_ids": ["ship-3", "ship-1", "ship-2"], "occurred_at": "2026-12-01T10:40:00-04:00" }
Response: 200 { "data": { <DriverRoute> } }
```
- Debe enviar TODAS las paradas pendientes + saltadas en el nuevo orden.
- Las paradas terminales (completadas/fallidas/replanificadas) no se incluyen.
- Error 422 si falta alguna parada o sobra alguna.

### Cambios en la app:

**Pantalla de ruta del chofer:**
- Mostrar las paradas `SKIPPED` con un indicador visual diferente (ej. icono de salto, color gris/amarillo).
- `currentStop` del backend ya SALTA las paradas con status `SKIPPED` → la "parada actual" es la siguiente `PENDING`.
- En `remainingStops`: incluye tanto `PENDING` como `SKIPPED`.

**Acciones por parada:**
- Parada `PENDING`: puede hacer entrega (POD), fallar, o **saltar** (nuevo botón).
- Parada `SKIPPED`: puede **retomar** (vuelve a PENDING) o hacer entrega/fallo directamente
  (el backend acepta POD/fail sobre paradas SKIPPED).

**Reordenar (drag & drop):**
- En la lista de paradas pendientes, el chofer puede arrastrar para reordenar.
- Al soltar, enviar el nuevo orden al backend con `POST /app/driver/route/reorder`.
- Solo las paradas con `needsAttention` (PENDING + SKIPPED) son arrastrables.
- Las paradas terminales se muestran fijas arriba (ya completadas/fallidas).

**Eventos por socket:**
- `execution.route_stop_skipped` → actualizar la parada a SKIPPED en la UI.
- `execution.route_stop_unskipped` → actualizar la parada a PENDING.
- `execution.route_stops_reordered` → recargar la lista de paradas en el nuevo orden.

---

## Resumen de nuevos estados/valores

| Concepto | Valor | Dónde |
|---|---|---|
| Estado de envío | `PARTIALLY_DELIVERED` | ShipmentStatus, VisibleStatus |
| Estado de parada | `SKIPPED` | RouteStopStatus |
| Config app | `field.signature_required` | GET /app/app-config |
| Error chofer | `driver_batch_limit` (403) | POST reschedule |

## Eventos nuevos por outbox/socket

| Evento | Payload clave |
|---|---|
| `execution.shipment_partially_delivered` | shipment_id, delivered_unit_ids, total_units |
| `execution.route_stop_skipped` | route_id, shipment_id, reason, stops_remaining |
| `execution.route_stop_unskipped` | route_id, shipment_id, stops_remaining |
| `execution.route_stops_reordered` | route_id, new_order (list de shipment_ids) |
