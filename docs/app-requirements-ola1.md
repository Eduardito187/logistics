# Requerimientos para la App Flutter — OLA 1 (Cerrar cliente final)

Fecha: 2026-12-01
Autor: Backend (generado automáticamente)

Estos cambios del backend requieren adaptaciones en la app Flutter para funcionar correctamente.
Prerequisito: OLA 0 implementada (entrega parcial, firma configurable, skip/reorder, reschedule).

---

## 1.1 — Resolución de entrega fallida

### Nuevo concepto: salida tras el fallo

Cuando el chofer marca una entrega como fallida, ahora debe elegir **qué pasa después**:

| Resolución | Valor | Qué hace |
|---|---|---|
| Reprogramar | `RESCHEDULED` | Se reprograma para otra fecha (requiere `target_date`) |
| Reintentar hoy | `RETRY_TODAY` | El chofer vuelve a intentar en la misma jornada |
| Devolver al almacén | `RETURN_TO_WAREHOUSE` | El envío regresa al almacén |

### Resoluciones configurables por motivo

Cada motivo de fallo ahora trae en el catálogo (`GET /app/config/failure-reasons`) dos campos nuevos:

```json
{
  "code": "CUSTOMER_ABSENT",
  "label": "Customer absent",
  "active": true,
  "requires_photo": false,
  "requires_note": true,
  "note_label": "Describe the situation",
  "sort_order": 1,
  "allowed_resolutions": ["RESCHEDULED", "RETRY_TODAY"],
  "default_resolution": "RESCHEDULED"
}
```

- `allowed_resolutions`: lista de resoluciones que el chofer puede elegir para este motivo.
  Si está **vacía**, mostrar TODAS las resoluciones (retrocompatible con motivos existentes).
- `default_resolution`: la resolución preseleccionada en la app. Puede ser `null`.

### Flujo en la app (propuesta)

1. El chofer marca la entrega como fallida → elige motivo (ya existe).
2. **NUEVO**: se muestra un segundo paso / bottom sheet con las resoluciones permitidas
   para ese motivo (filtrado por `allowed_resolutions`, o todas si vacío).
3. Si la resolución elegida es `RESCHEDULED`, mostrar un date picker para `target_date`.
4. Se envía `POST /app/deliveries/{shipmentId}/resolve-failure`.

**Nota**: este paso puede hacerse en la misma pantalla del fallo (como segundo paso)
o como una acción separada en la lista de entregas fallidas.

### Endpoint: `POST /app/deliveries/{shipmentId}/resolve-failure`

**Roles**: `chofer`, `supervisor`, `planificador`, `admin`
**Middleware**: `order.scope` (el chofer solo ve sus envíos)

**Request:**
```json
{
  "resolution": "RESCHEDULED",
  "target_date": "2026-12-05"
}
```

| Campo | Tipo | Requerido | Notas |
|---|---|---|---|
| `resolution` | string | Sí | `RESCHEDULED`, `RETRY_TODAY`, `RETURN_TO_WAREHOUSE` |
| `target_date` | string (YYYY-MM-DD) | Solo si RESCHEDULED | Fecha de la re-entrega |

**Response 200:** el estado actual de la entrega (mismo shape que `GET /app/deliveries/{shipmentId}`):
```json
{
  "data": {
    "id": "uuid",
    "shipment_id": "uuid",
    "status": "FAILED",
    "failure_reason": "CUSTOMER_ABSENT",
    "failure_resolution": "RESCHEDULED",
    "failure_resolved_by": "user-uuid",
    "failure_resolution_target_date": "2026-12-05",
    "..."
  }
}
```

**Errores (RFC 7807):**
- `422` si la entrega no está en `FAILED`
- `422` si se intenta cambiar una resolución ya aplicada
- `422` si `RESCHEDULED` sin `target_date`

### Campos nuevos en el estado de la entrega

Los siguientes campos se agregan a la respuesta de `GET /app/deliveries/{shipmentId}` y a
`POST /app/deliveries/{shipmentId}/resolve-failure`:

| Campo | Tipo | Notas |
|---|---|---|
| `failure_resolution` | string \| null | La resolución elegida, `null` si no resuelta aún |
| `failure_resolved_by` | string \| null | ID del usuario que resolvió |
| `failure_resolution_target_date` | string \| null | Fecha YYYY-MM-DD (solo RESCHEDULED) |

### Evento por socket

Nombre: `execution.delivery_failure_resolved` (llega por el canal del envío)

```json
{
  "delivery_id": "uuid",
  "shipment_id": "uuid",
  "resolution": "RESCHEDULED",
  "failure_reason": "CUSTOMER_ABSENT",
  "target_date": "2026-12-05",
  "resolved_by": "user-uuid"
}
```

### Cambios en la app

- Agregar el enum `FailureResolution` con 3 valores: `RESCHEDULED`, `RETRY_TODAY`, `RETURN_TO_WAREHOUSE`.
- Parsear `allowed_resolutions` y `default_resolution` del catálogo de motivos.
- Tras marcar fallo, mostrar las resoluciones disponibles (según el motivo) y enviar la resolución.
- Mostrar en la lista de entregas fallidas la resolución elegida (badge o etiqueta).
- Escuchar `execution.delivery_failure_resolved` para actualizar el estado local.

---

## 1.2 — Identidad de cliente y vehículo dedicado

### Campo `customer_id` en envíos y pedidos

El backend ahora propaga `customer_id` (UUID estable del cliente corporativo/B2B) desde la
orden de comercio al envío. Este campo viaja en:

- `GET /app/deliveries` y `GET /app/deliveries/{shipmentId}` → campo `customer_id` (uuid | null).
- `GET /app/orders` → campo `customer_id` (uuid | null).

**Para la app:** campo informativo (read-only). Se puede usar para agrupar envíos del mismo
cliente o mostrar una etiqueta "Cliente corporativo" si `customer_id` no es null.

### Vehículo dedicado

Un vehículo puede estar dedicado a un cliente corporativo. El planificador del backend ya
restringe que un camión dedicado solo cargue envíos de su cliente. **La app no necesita
cambios para esto** — es una restricción de planning transparente.

**Dato nuevo en la tripulación (si se muestra):**
- `dedicated_customer_name` (string | null) en la ficha del vehículo.

---

## 1.3 — Notificaciones de skip/reorder/reschedule al cliente

Los eventos de OLA 0 (skip, reorder, reschedule del chofer) ahora disparan notificaciones
al cliente final. **La app NO necesita cambios**: las notificaciones salen por el backend
vía outbox → `DomainEventNotificationDispatcher` → canales configurados (FCM, email, SMS).

Eventos mapeados en el backend:
- `shipments.shipment_rescheduled` → notificación `RESCHEDULED` al cliente.
- `execution.route_stop_skipped` → notificación `DELIVERY_SKIPPED` al cliente.

La app puede, opcionalmente, escuchar por socket para mostrar un toast al chofer
confirmando que el cliente fue notificado.
