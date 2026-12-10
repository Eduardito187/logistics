# Guía de integración backend ⇄ app Flutter

**Documento de contrato de API.** Cubre todo lo construido/cambiado en el backend logístico Dismac
**desde el viernes 20‑nov‑2026** (última interacción registrada con la app Flutter) hasta hoy
**09‑dic‑2026**. Pensado para que la app Flutter se conecte, autentique y opere contra el backend sin
suposiciones: cada endpoint lista método, ruta, body/query y forma exacta de la respuesta, tomados del
código real (controllers + FormRequest `rules()` + ReadModel `toArray()`), no de memoria.

> Regla de lectura: cuando este documento y `openapi/v1.yaml` difieran, manda el código (este doc).
> Reportar la divergencia como bug de doc, no como cambio de contrato.

---

## 0. Lo imprescindible (leer primero)

### 0.1 Base URL y puertas

- **Base:** `/api/v1`
- **Puerta de la app (todo lo del operador móvil):** `/api/v1/app/*`
  - Middleware del grupo: `auth:sanctum` + `device` + (opcional) `idempotency`.
- **Puerta de canales (checkout / alta de pedidos, lo consume el e‑commerce/servicio):** `/api/v1/channels/*`
  - La app **no** crea pedidos; los **lee** vía `app/orders/lookup` + tracking + detalle de envío.
- **Backend de desarrollo:** `http://localhost:8110`

### 0.2 Cabeceras que la app DEBE mandar

| Cabecera | Valor | Efecto |
|---|---|---|
| `Authorization` | `Bearer <token>` | Token personal Sanctum. Obligatorio en todo `/app/*` protegido. |
| `Accept` | `application/json` | Necesario para recibir JSON y los errores `application/problem+json`. |
| `X-App-Version` | p.ej. `1.8.0` | Versión instalada. Si es menor al mínimo del server → **426** en todo `/app/*` salvo `app-config`. |
| `X-App-Build` | entero | Build instalado. |
| `X-App-Platform` | `android` \| `ios` \| `web` | Plataforma; el mínimo puede variar por plataforma. |
| `Idempotency-Key` | uuid/clave estable | **Opt‑in.** Solo se exige en rutas del grupo `idempotency` y en escrituras de escaneo. Sin la cabecera, pasa de largo. |

- **No hay** cabecera de device. El binding de dispositivo va por **body** (`device.*`) en login/verify; después el token ya lleva el `device_id`.
- Toda respuesta `/app/*` devuelve `X-Min-App-Version` cuando hay mínimo configurado.

### 0.3 Token Sanctum

- Tipo `Bearer`. Campo `token` (texto plano) + `token_type: "Bearer"`.
- Vida: `SANCTUM_TOKEN_EXPIRATION` (default **720 min / 12 h**); `null` = sin expiración.
- `expires_at` ISO‑8601 cuando hay expiración.
- **Un token vivo por device:** login/refresh rota y borra los tokens previos de ese device. Nombre del token: `app:<device.uuid>`.

### 0.4 Contrato de error — RFC 7807 `application/problem+json`

Todo error (de toda la plataforma) llega con este envelope:

```json
{
  "type": "/problems/<code>",
  "title": "Resumen legible",
  "status": 422,
  "code": "business_rule_violation",
  "detail": "motivo (opcional)",
  "error": { "code": "...", "message": "..." },
  "instance": "/api/v1/...",
  "errors": { "campo": ["..."] }
}
```

- **Ramificar por `code`** (string máquina), nunca por `title`.
- El motivo está **duplicado** en `detail` Y en `error.message` (por diseño; `error` siempre presente).
- `errors` solo aparece en validación 422 (mapa campo→mensajes de Laravel).
- Puede traer extensiones a nivel raíz (`plan_id`, `min_app_version`, `retry_after`, etc.).

**Catálogo de `code` → HTTP** (base, `ErrorCode`):

- **400** `bad_request`, `invalid_idempotency_key`
- **401** `unauthenticated`, `missing_credentials`, `invalid_credentials`, `device_revoked`, `session_superseded`
- **403** `forbidden`, `insufficient_role`, `insufficient_scope`, `out_of_scope_city`, `out_of_scope_node`, `out_of_scope_assignment`
- **404** `not_found` · **405** `method_not_allowed`
- **409** `conflict`, `idempotency_key_in_progress`, `idempotency_key_reused`
- **413** `payload_too_large` · **415** `unsupported_media_type`
- **422** `validation_failed`, `business_rule_violation`
- **426** `upgrade_required` · **429** `rate_limited` · **500** `server_error` · **503** `service_unavailable`

Los contextos agregan `code`s de dominio dentro del mismo envelope: `tracking_not_found`, `order_not_found`,
`label_already_emitted`, `tariff_not_found`, `evidence_upload_failed`, `position_rejected`, `date_blocked`,
`slot_blocked`, `scope_too_large`, `driver_batch_limit`, `not_a_store_drop`, `not_a_transfer`, etc.

### 0.5 Paginación — **opt‑in** (`ApiPagination`)

Por defecto una lista devuelve la **colección completa** y **sin** `meta`. Se activa paginación cuando el
request trae `cursor` **o** `page` **o** `per_page`.

- `per_page` default 50, acotado [1, 200]. `cursor` = base64 opaco de un offset.
- **Meta cursor:** `{ count, per_page, has_more, next_cursor }`
- **Meta offset:** `{ count, page, per_page, total, total_pages, next_page, prev_page }`
- Algunas listas **exigen** paginación (asignaciones de carrier, settlements). Otras agregan claves extra
  a `meta` (`count_by_status`, `unread`, `date`, `shipment_id`).

### 0.6 Fechas, zona horaria y enums

- ISO‑8601 con offset en todo. El "hoy" de negocio es **`America/La_Paz`**.
- Params de solo fecha: `Y-m-d`. Horas: `H:i`.
- **Enums de estado case‑insensitive** (`CaseInsensitiveEnum`): los filtros de estado aceptan cualquier caja.
- Los filtros `status` aceptan **CSV** (`status=A,B`), repetido (`status[]=A&status[]=B`) o string único.

---

## 1. Autenticación y sesión  (`/api/v1/app/auth/*`)

Rutas públicas con throttling; las protegidas usan `auth:sanctum`+`device`. Validación inline (sin FormRequest).

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| POST | `auth/login` (`throttle:10,1`) | `email`*, `password`*, `device.fingerprint`*(≤255), `device.platform`?, `device.client_kind`?(`web\|app`), `device.name`?, `device.push_token`?(≤512) | Sin 2FA: `{ token, token_type:"Bearer", expires_at, user, device }`. Con 2FA: `{ two_factor_required:true, challenge_id, expires_in:300 }` |
| POST | `auth/2fa/verify` (`throttle:10,1`) | `challenge_id`*, `code`*(TOTP o recovery) | = login exitoso. Código malo → 422 campo `code` (reintentable) |
| POST | `auth/2fa/enroll` | — | `{ secret, otpauth_uri, recovery_codes:string[] }` |
| POST | `auth/2fa/confirm` | `code`* | `{ message }` |
| POST | `auth/2fa/disable` | `code` **o** `password` (uno) | `{ message }` |
| POST | `auth/password/forgot` (`throttle:5,1`) | `email`* | Siempre 200 `{ message }` (sin enumeración) |
| POST | `auth/password/reset` (`throttle:10,1`) | `email`*, `code`*(OTP 6 díg), `password`*(≥8) | `{ message }` |
| POST | `auth/logout` | — | `{ message:"Signed out." }` (borra el token actual) |
| POST | `auth/refresh` | — | `{ token, token_type, expires_at }` (sin user/device) |
| GET | `auth/me` | — | `{ user, device, abilities:string[] }` |

**`user`** = `{ id:int, name, email, roles:string[], node, city, city_name, carrier }`
**`device`** = `{ uuid, platform, name, last_seen_at }`

### Devices

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| GET | `devices` | — | `{ data: Device[] }` |
| PUT | `devices/current/push-token` | `push_token`(nullable, ≤512) | **204** |
| DELETE | `devices/{uuid}` | — | `{ message:"Device revoked." }` |
| PATCH | `devices/{uuid}` (idempotency) | `name`(nullable, ≤80; `current`=device del token) | `{ data: Device }` |

**`Device`** = `{ uuid, platform, name, display_name, model, os_version, app_version, app_build, last_seen_at, last_ip, revoked:bool, is_current:bool }`

### Config de la app y preferencias

| Método | Ruta | Notas |
|---|---|---|
| GET | `app-config` | **PÚBLICO** (`throttle:60,1`, nunca 426). `Cache-Control: public, max-age=300`, `Vary: X-App-Platform` |
| GET/PUT | `me/preferences` (idempotency) | GET → `{ data:{ preferences:{}, updated_at } }`; PUT body `preferences`*(array), `updated_at`? → `{ data:{ preferences, updated_at, ignored_keys } }` (last‑write‑wins por clave; valor null borra) |
| POST | `outbox-failures` (idempotency) | Reporta fallos del outbox local de la app. Ver abajo |

**`app-config`** → `{ data:{ platform, version:{min_app_version, latest_app_version, update_url, enforced, min_app_versions:{default,android,ios,web}}, feature_flags:{}, map:{tile_url, attribution, max_zoom}, support:{email,phone,whatsapp,hours}, polling:{notifications_seconds, tasks_seconds, location_seconds, outbox_drain_seconds, app_config_seconds}, field:{geofence_radius_m, signature_required} } }`

> La app debe leer `polling.*` para temporizar refrescos cuando el socket no cubra una pantalla, y
> `version.*` para el flujo de actualización obligatoria.

**`outbox-failures`** (POST, **202**): `failures[]`*(1..100): `.id`*(≤64, distinct), `.queue`*(`action|photo`),
`.kind`*(≤80), `.reason`*(`rejected|retries_exhausted|invalid_payload|unknown_kind`), `.status`?(100‑599),
`.problem_code`?, `.endpoint`?, `.attempts`?, `.occurred_at`* → `{ data:{ accepted:true, received, stored, duplicates } }`.

### Flujo de actualización obligatoria (426)

Si la versión instalada < mínimo del server, **todo** `/app/*` (menos `app-config`) responde **426**:
`code=upgrade_required`, extensiones `min_app_version`, `installed_version`, `update_url`. La app debe
detectar 426 globalmente y mostrar el muro de actualización apuntando a `update_url`.

---

## 2. Pedidos: lookup y detalle

### 2.1 Alta de pedidos / checkout — puerta **channels** (no la usa la app operativa)

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| POST | `channels/checkout` | `cart_id`*(uuid), `order_reference`?(≤64), `ship_to:{customer_name*, address_text*, reference?, phone?, email?}`* | **202** `{ data:{ accepted:true, cart_id } }` |
| POST | `channels/orders` | `customer_id`?, `order_reference`?(correlativo externo ≤64), `currency`?(def BOB), `financing`?(`cash\|credit_with_initial\|credit_without_initial`), `ship_to`*, `lines[]`*(≥1): `sku*, product_name*, unit_price_cents*(≥0), quantity*(≥1)` | **202** `{ data:{ accepted:true, customer_name, currency } }` |
| GET | `channels/orders/{order}` | — | `{ data: OrderView }` — 404 `order_not_found` |
| POST | `channels/orders/{order}/cancel` | `reason`?(≤500) | **202** `{ data:{ accepted:true, order_id } }` |

**`order_reference`** = correlativo **legible externo** del servicio origen (no UUID). Si no llega, se usa UUID como fallback.

### 2.2 Lookup de pedidos — puerta **app** (lectura abierta, sin scope)

- **GET `app/orders/lookup`** — `q`*(≤120). Match **EXACTO** por código de pedido / `order_reference` /
  id de etiqueta escaneada. (Match parcial por nombre/documento solo para roles admin/supervisor/tienda.)
  - → `{ data:[OrderLookupView], meta:{ count, matched_by:"code"|"label"|"search", matched_shipment_id } }`. 404 si vacío.
  - **`OrderLookupView`** = `ShipmentView` completo + `order_reference`, `destination_node:{id,name}`,
    `tracking:{stage, stops_before, eta_at, vehicle_plate, current_node}`, `can_process:bool`.

> Este es el buscador principal de la app. El código de pedido se matchea de forma exacta y numérica.

---

## 3. Envíos (shipments) — puerta **app**

Lista y detalle de envíos. El objeto central es **`ShipmentView`**.

| Método | Ruta | Notas |
|---|---|---|
| GET | `shipments` | Lista filtrable + paginable |
| GET | `shipments/summary` | KPIs agregados por fecha/nodo/modo |
| GET | `shipments/low-confidence-addresses` | Envíos con dirección de baja confianza |
| POST | `shipments/reschedule/preview` / `shipments/reschedule` | Reprogramación (preview vs aplicar) |
| GET | `shipments/{shipment}/balance` | Saldo de unidades entregadas/pendientes |
| GET | `shipments/{shipment}/legs` | Tramos multi‑leg con control points |
| GET | `shipments/{shipment}` | Detalle enriquecido (origen + evidencia) |
| POST | `shipments/{shipment}/geocode` | Re‑geocodificar (`order.scope`) |
| POST | `shipments/{shipment}/customer-pickup` | Entrega de mostrador (`order.scope`, roles tienda/sup/admin/plan) |
| PUT | `shipments/{shipment}/cod` | Set contra‑entrega |
| PUT | `shipments/{shipment}/service-level` | Cambiar nivel de servicio |
| GET | `business-accounts/{account}/balance` | Saldo por cuenta B2B |
| GET | `kpis/daily` | KPIs diarios por flota/nodo/chofer |

### 3.1 `GET shipments` — query (todo opcional)

`status`(CSV/`status[]`, case‑insens), `source`, `destination_node_id`(uuid; ignorado para rol tienda),
`delivery_date_from`/`delivery_date_to`, `delivery_date`, `delivery_mode`(`home_delivery|store_pickup|transfer`),
`include=count_by_status`, `pending_preparation`, `q`(≤120), `ready_for_pickup`, `city`(≤80), `vehicle_id`;
paginación `cursor` o `page`/`per_page`.

### 3.2 `ShipmentView`

```
id, source, external_id, customer_name, customer_id, transport_mode(def own_fleet),
business_account_id, cod_amount_cents, cod_currency, service_level(def standard), sla_minutes,
customer_document_id, customer_phone, customer_email, address_text, address_reference, lat, lng,
address_confidence_score, address_confidence_level, status, delivery_date,
delivery_window_start, delivery_window_end, destination_node_id, lines[], delivery_mode,
address_parts{street,number,neighborhood,reference,city}, short_address
```

Condicionalmente agrega:
- `progress{vehicle_id, plate, assigned_at, prepared_at, loaded_at, delivered_at, labels_emitted_count, execution_status, ready_for_pickup_at}`
- `origin_node{id,name}`, `origin_department`, `destination_department`
- `delivery_evidence{signature, photo, document, with_shortage, missing_count}`

**`lines[]`** = `{ id, sku, product_name, quantity, image_url, price, currency }`

> Regla dura del proyecto: **nunca** mostrar "bulto" ni valores vacíos; siempre `product_name` + `sku`.

### 3.3 Detalles de endpoints clave

- **GET `shipments/summary`** — `date` | `date_from`+`date_to`, `destination_node_id`, `delivery_mode`
  → `{ data:{ date_from, date_to, total, by_status{}, by_execution_status{}, active_plans, open_alerts, units_total, generated_at } }`
- **POST `shipments/reschedule/preview`** (roles sup/plan/admin/chofer) / **POST `shipments/reschedule`** (plan/admin/chofer):
  - Body: `scope:{ shipment_ids[≤500] | vehicle_id | city, route_date? }`* (exactamente uno), `new_date`(Y‑m‑d, req sin preset),
    `window_start`/`window_end`(H:i), `shift_id`?, `preset`?(`next_day|next_shift|specific_time`), `municipality_id`?, `reason`?, `notify_customer`?:bool.
  - → `{ data:{ new_date, window_start, window_end, shift_id, preset, municipality_id, count, skipped_count, shipments:[{shipment_id, external_id, customer_name, status, current_date, current_window_start, current_window_end}], skipped:[{shipment_id, external_id, reason}], applied:bool, failed?:[] } }`
  - Errores: `invalid_scope`(422), `insufficient_role`/`driver_batch_limit`(403), `out_of_scope_*`(403), `date_blocked`/`slot_blocked`/`shift_not_found`/`preset_unresolvable`/`scope_too_large`(422).
- **GET `shipments/{shipment}/balance`** → `{ data:{ shipment_id, order_reference, status, total_units, delivered_units, pending_units, lines:[{sku, product_name, total, delivered, pending}] } }`
- **GET `shipments/{shipment}/legs`** (multileg) → `{ data:[{ seq, haulage_mode, status, from_node_name, to_node_name, from_department, to_department, carrier_name, control_point:(not_started|in_transit|arrived|delivered), control_point_label, departed_at, arrived_at }], meta:{count, shipment_id} }`
- **POST `shipments/{shipment}/customer-pickup`** — `proof_kind`*(`photo|signature`), `proof_reference`*(≤2048), `captured_by`*(≤255), `occurred_at`? → `{ data:{ shipment_id, status:"DELIVERED", balance } }`. 409 si el modo no es pickup.
- **PUT `shipments/{shipment}/cod`** — `cod_amount_cents`*(nullable ≥0), `cod_currency`?(size3) → `{ data:{ shipment_id, cod_amount_cents, cod_currency } }`
- **PUT `shipments/{shipment}/service-level`** — `service_level`*(`standard|express|same_day`), `sla_minutes`?(≥0) → `{ data:{ shipment_id, service_level, sla_minutes } }`
- **GET `kpis/daily`** — `date`?, (oficina) `node_id`/`vehicle_id`/`driver_id` → `{ data:{ date, scope:(fleet|node|driver), deliveries_total, delivered, failed, rescheduled, pending, on_time_rate, first_attempt_success_rate, avg_stop_minutes, km, failed_by_reason:[{reason,count}], generated_at } }`. 403 `insufficient_role`.

---

## 4. Tracking

| Método | Ruta | Puerta | Respuesta |
|---|---|---|---|
| GET | `tracking/shipments/{shipmentId}` | app | `{ data:{ id, shipment_id, shipment_external_id, token, status, remaining_stops, route_position, eta, last_position:{lat,lng,reported_at}, position_is_live:bool, at_store_at, ready_for_pickup:bool } }` — 404 `tracking_not_found` |
| GET | `tracking/shipments/{shipmentId}/units` | app | `{ data:{ shipment_id, units:[{ id, unit_id, shipment_id, status, last_location_id, last_seen_at, label, sku(≠null), product_name(def "Producto"), product_image_url, piece_index, piece_total, label_id, location }] } }` |
| POST | `tracking/shipments/{shipmentId}/position` | app + integraciones | **202** `{ data:{ shipment_id, accepted:true } }` |
| GET | `tracking/by-order/{reference}` | channels | `{ data: PublicTrackingView }` — ref = order ref ext / order UUID / shipment UUID. 404 `tracking_not_found`, 410 `tracking_link_expired` |
| GET | `tracking/{token}` | channels | `{ data:{ status, remaining_stops, route_position, eta, last_position, position_is_live, stops_message(ES), at_store_at, ready_for_pickup } }` (sin PII/ids) |
| GET | `tracking/{token}/units` | channels | `{ data:{ units:[{ label, status, status_message }] } }` |

**`POST tracking/shipments/{shipmentId}/position`** — `lat`*(−90..90), `lng`*(−180..180), `reported_at`*(ISO),
`speed_mps`?(≥0), `heading_deg`?(0..360), `accuracy_m`?(≥0). **OJO: `lat`/`lng`, no `latitude`/`longitude`.**

> **Telemetría GPS para off‑route/reroute:** este endpoint de tracking registra posición del envío. Para que
> el motor evalúe salida de ruta y recalcule, el GPS del vehículo debe ir con `vehicle_id` por el ingest de
> telemetría (ver §11). No confundir: posición del envío ≠ ping de telemetría del vehículo.

---

## 5. Planes y rutas

### 5.1 Planning  (`/api/v1/app/plans`)

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| GET | `plans` | `date`(req sin date_from), `date_from`/`date_to`(≤31d), `vehicle_id`, `q`(≤120 placa/chofer/nodo), `status`(CSV o `status[]`), paginación | `{ data:[PlanView], meta }` |
| POST | `plans` | `plan_date`*, `vehicle_id`*, `depart_at`*(ISO), `stops[]`*(≥1):`shipment_id*, latitude?, longitude?`, `optimize`?:bool | **201** `{ data: PlanView }`; 409 con extensión `plan_id` si el vehículo ya tiene plan |
| POST | `plans/auto` | `plan_date`*, `strategy`*(`optimization|slots`), `params?{depart_at, capacity_slack, default_weight_kg_per_package, default_volume_m3_per_package, origin_node_id}` | **202** `{ data: AutoPlanRunView }` |
| GET | `plans/auto` | `date`*, `strategy`* | `{ data:{ id, plan_date, strategy, status, requested_at, completed_at, trucks_planned, stops_planned, unassigned_count, failure_reason } }` |
| GET | `plans/candidates` | `date`*, `vehicle_id`*, `q`?, `depart_at`?, `selected`(CSV/array uuid) | `{ data:[TripCandidateView], meta:{ (page|count), date, anchor:{kind,name}, capacity:{used_units,max_units,used_kg,max_kg,used_m3,max_m3} } }` |
| POST | `plans/suggest-sequence` | `date`*, `vehicle_id`*, `depart_at`?, `shipment_ids[]`*(1..500 uuid) | `{ data:{ ordered_shipment_ids[], stops:[{shipment_id, sequence, eta_at, within_window}], distance_km, duration_minutes, changed:bool, warnings:[{code, shipment_id, detail}] } }` (codes `window_missed`, `over_capacity`, `out_of_department`, `missing_location`) |
| POST | `plans/{planId}/stops` | `shipment_id`*, `latitude`?, `longitude`? | `{ data: PlanView }`. 409 si PUBLISHED |
| DELETE | `plans/{planId}/stops/{shipmentId}` | — | `{ data: PlanView }` |
| DELETE | `plans/{planId}` | — | **204** |
| PUT | `plans/{planId}/sequence` | `ordered_shipment_ids[]`*(uuid distinct) | `{ data: PlanView }` |
| POST | `plans/{planId}/publish` | — | `{ data: PlanView }` (status PUBLISHED; dispara auto‑tripulación + armado de ruta) |
| GET | `plans/{planId}` | — | `{ data: PlanView }` |
| GET | `plans/{planId}/eta` | — | `{ data:{ plan_id, status, stops:[{shipment_id, sequence, eta_at, eta_minutes, order_reference, customer_name, short_address, delivery_mode, units_total, time_window}] } }` |

**`PlanView`** = `id, plan_date, vehicle_id, plate, driver_name, origin_node{id,name}, distance_km, duration_minutes, status, execution_status(NOT_STARTED|IN_PROGRESS|COMPLETED|null), stops[PlannedStopView], route_geometry`

**`PlannedStopView`** = `id, shipment_id, order_reference, customer_name, short_address, delivery_mode, units_total, time_window{from,to}, address, service_level, priority(0/1/2), sequence, eta_at, eta_minutes, lane, load_order`

**`TripCandidateView`** = `shipment_id, order_reference, customer_name, short_address, delivery_mode, units_total, lat, lng, distance_km_from_anchor, time_window, weight_kg, volume_m3, fits:bool, fits_reason, suggested:bool, suggested_reason`

### 5.2 Ruta del chofer  (execution; middleware `vehicle.crew`)

`vehicle.crew` = la oficina, o la tripulación de ese camión para ese día.

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| GET | `vehicles/{vehicleId}/route` | `date`?(Y‑m‑d; ausente = ruta ABIERTA actual, sobrevive la medianoche) | `{ data: DriverRouteView }`. 404 `not_found` si no hay ruta abierta |
| GET | `vehicles/{vehicleId}/deliveries` | `status`(CSV), `open=true`, paginación | `{ data:[DeliveryView], meta }` |
| POST | `vehicles/{vehicleId}/route` | `route_date`*, `stops`?(si no, del plan publicado) | **201** `{ data: DriverRouteView }` |
| POST | `vehicles/{vehicleId}/route/start` · `/route/close` | `occurred_at`*, `route_date`?, `odometer_km`?(0..9999999), `lat`?/`lng`? | `{ data:{ ...resumen de ruta, start_odometer_km, close_odometer_km, pending_stops } }`. Cerrar NO exige todo entregado |
| POST | `vehicles/{vehicleId}/route/reorder` | `shipment_ids[]`*(uuid), `occurred_at`* | `{ data: DriverRouteView }` |
| POST | `vehicles/{vehicleId}/incidents` | `severity`*(MINOR\|MAJOR), `type`*(BREAKDOWN\|ACCIDENT), `route_id`?, `note`?, `lat`?/`lng`?, `occurred_at`? | **202** `{ data: DriverRouteView }` |

**`DriverRouteView`** = `id, vehicle_id, route_date, status, started_at, closed_at, total_stops, completed_stops, failed_stops, rescheduled_stops, stops_remaining, current_stop:RouteStopView, stops:[RouteStopView], route_geometry, off_route:bool, off_route_since, reroute_geometry:[{lat,lng}]`

**`RouteStopView`** = `id, shipment_id, sequence, order_reference, customer_name, address, eta_at, lat, lng, status, settled_at, arrived_at, arrival_source, customer_phone, address_reference, items[], unit_ids[], units_total, destination, delivery_mode, destination_node_id, destination_node_name, pod_confirmation, pod_photo_url, stop_type(delivery|pickup), pickup_node_id, consolidation_node_id`

> **Medianoche:** si la app pide `vehicles/{id}/route` sin `?date`, recibe la ruta abierta aunque empezara
> ayer. No usar la fecha local del teléfono para pedir la ruta en curso.

### 5.3 Tripulaciones (crews)  (`/api/v1/app/fleet/*`)

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| GET | `fleet/crews` | `date`?, `vehicle_id`?, `driver_id`? + paginación | `{ data:[{ id, vehicle_plate, helpers[]... }], meta }` |
| POST | `fleet/crews` (roles plan/chofer/admin/sup) | `driver_id`*, `helper_ids[]`?, `vehicle_id`*, `assembled_for`*(Y‑m‑d), `shift_starts_at`?/`shift_ends_at`?(en par), `replace`?:bool | `{ data:{ status:"ok", driver_id, vehicle_id, assembled_for, crew_id, outcome:(created|replaced|unchanged), vehicle_plate, previous_vehicle_plate, helpers[] } }`. **409 `conflict`** si el camión ya es de otro chofer ese día; `replace:true` fuerza |
| PUT | `fleet/crews/{crewId}` | mismo body (solo edición) | 200 |
| DELETE | `fleet/crews/{crewId}` | — | `{ data:{ status:"ok", crew_id } }` |
| GET | `fleet/my-crew` | `date`? (ausente = asignación abierta, sobrevive medianoche) | `{ data:{ crew_id, date, vehicle:{id,plate,capacity_kg,capacity_m3,status}, driver:{id,name,license_number}, helpers:[{id,name}], shift:{starts_at,ends_at}, route_id, route_status } }`. 404 si la cuenta no está vinculada |

- **Regla:** un chofer = un camión por día. Vincular por `users.driver_id` (chofer) / `users.helper_id` (ayudante).
- **Auto‑tripulación al publicar:** publicar un plan arma la tripulación del día (arrastra el último chofer del camión) y el armado de ruta. **No existe** `GET /vehicle/{id}/crew` — `vehicle.crew` es middleware.

---

## 6. Asignación de vehículo

- **POST `app/orders/{orderNumber}/vehicle`** (`order.scope`) — `vehicle_id`*(uuid).
  - Abre la entrega (OpenDelivery) **o la MUEVE** si estaba en vuelo (una ya con POD/cerrada no se mueve); desengancha de la ruta previa.
  - → 200 `{ data:{ order_reference, vehicle_id, plate, shipments:[{shipment_id, status}] } }`
  - **422 `business_rule_violation`** si el vehículo no existe / no está operativo (status ≠ available|in_service) / no apto por checklist pre‑viaje; 404 si no hay pedido.
- El odómetro se captura en `route/start` y `route/close` (`odometer_km`). Reasignar vehículo = mover vía este mismo endpoint (desengancha de la ruta vieja). No hay endpoint de "desenganche" suelto.

---

## 7. Entregas / POD / carga  (execution)

> **Actor del escaneo (`device_id`/`user_id`) SIEMPRE sale del token Sanctum**, no del body. Los valores de
> body son fallback legacy.

Respuesta compartida **`DeliveryView`**:

```
{ data:{ id, shipment_id, vehicle_id,
  status(PENDING|PREPARED|LOADED|IN_TRANSIT|PARTIALLY_DELIVERED|DELIVERED|FAILED),
  reference, order_reference, customer_name, address, short_address,
  units_total, unit_ids[], units_loaded, units_delivered,
  pod_confirmation, pod_photo_url, pod_photo_path, pod_photo_paths[], pod_photo_pending:bool,
  store_dropped_at, store_drop_node_id, store_drop_missing_units[{unit_id,reason}],
  with_shortage:bool, shortage_closed_at, shortage_close_reason,
  failure_reason, failure_resolution, failure_resolved_by, failure_resolution_target_date,
  scans:[ScanEventView], evidence:[{kind,url,captured_at,validation_status}] } }
```

**`ScanEventView`** = `{ id, delivery_id, type, unit_id, lat, lng, device_id, user_id, occurred_at, idempotency_key, accuracy_m }`

**baseRules de escaneo:** `shipment_id`*(uuid), `unit_id`*(≤64 — id de ETIQUETA escaneada, normalizado a `shipment_unit.id` en el edge), `lat`*, `lng`*, `occurred_at`*, `idempotency_key`* (cabecera o body).

| Método | Ruta | Body extra | Nota |
|---|---|---|---|
| GET | `deliveries/{shipmentId}` | — | 404 `delivery_not_found` |
| POST | `deliveries/scans/preparation` (`order.scope`) | + `vehicle_id`* | |
| POST | `deliveries/scans/load` (`order.scope`) | — | |
| POST | `deliveries/scans/unload` (`order.scope`) | + `node_id`* | |
| POST | `deliveries/scans/node-reception` (`enforce.store.node:body.node_id`) | + `node_id`* | |
| POST | `deliveries/scans/batch` | `items[]`*(1..200): `{idempotency_key*(1..128), kind*(preparation|load|unload|departure|arrival|proof_of_delivery|failed), occurred_at*, payload?}` | **207** `{ data:[{index, idempotency_key, kind, shipment_id, result:(accepted|duplicate|rejected), problem}], meta:{count, accepted, duplicate, rejected} }` |
| POST | `deliveries/proof-of-delivery` (`order.scope`) · `deliveries/{shipmentId}/complete` | ver abajo | POD |
| POST | `deliveries/failed` (`order.scope`) | baseRules + `reason`*(code del catálogo), `note`?, `photo_path`?, `has_photo`? | 422 si reason inactivo/desconocido o falta foto/nota requerida |
| POST | `deliveries/{shipmentId}/resolve-failure` (roles chofer/sup/plan/admin, `order.scope`) | `resolution`*(RESCHEDULED\|RETRY_TODAY\|RETURN_TO_WAREHOUSE), `target_date`?(req para reschedule) | |
| POST | `deliveries/{shipmentId}/store-drop` (`order.scope`) | `node_id`?, `photo_path`?, `occurred_at`?, `lat`?/`lng`?, `missing_units[]`{unit_id*, reason*(not_arrived|damaged|wrong_store|other)} | 422 `not_a_store_drop`/`wrong_store`. Deja "listo para retiro", no entregado |
| POST | `deliveries/{shipmentId}/carrier-handoff` (`order.scope`) | `carrier_hub_node_id`*, `carrier_id`?, `occurred_at`?, `lat`?/`lng`?, `idempotency_key`* | "entregado al transportista", NO entregado |
| POST | `deliveries/{shipmentId}/close-transfer` (roles sup/admin, `order.scope`) | `reason`*(5..500) | DELIVERED con `with_shortage=true`. 422 `not_a_transfer` |
| POST | `deliveries/{shipmentId}/arrived` (`order.scope`) | `occurred_at`*, `source`*(geofence\|manual), `lat`?/`lng`?, `accuracy_m`? | → `{ data: RouteStopView }` (primera llegada gana) |
| POST | `deliveries/{shipmentId}/skip` · `/unskip` (roles chofer/sup/admin, `order.scope`) | skip: `occurred_at`*, `reason`?; unskip: `occurred_at`* | → RouteStopView |
| POST | `deliveries/{shipmentId}/issues` (`order.scope`) | `type`*(DELAY\|ACCESS\|CUSTOMER_REQUEST\|ADDRESS_UNCLEAR\|OTHER), `note`?, `lat`?/`lng`?, `occurred_at`*, `photo_path`? | **202** `{ data:{ shipment_id, type, status:"REPORTED" } }` (no cierra entrega) |
| POST | `deliveries/photos` (multipart) | `shipment_id`*, `photo`*(imagen ≤10MB), `kind`?(pod\|damage), `idempotency_key`? | **201** `{ data:{ kind, disk, path, url } }`. 500 `evidence_upload_failed` |
| POST | `deliveries/evidence` (multipart) | `shipment_id`*, `kind`*(pod\|damage\|signature\|id_document), `photo`*(≤8MB), `customer_id`?, `document_id`?, `customer_name`?, `customer_phone`?, `lat`?/`lng`?, `captured_at`? | **201** `{ data:[DeliveryEvidenceView] }`. 422 `evidence_unreadable` |
| GET | `deliveries/{shipmentId}/evidence` | — | `{ data:[{ id, shipment_id, kind, validation_status(pending|ok|review|mismatch), validation_detail, sha256, storage:{disk,path}, customer:{id,document_id,name,phone}, location:{lat,lng}, captured_at, validated_at, url }] }` |

**POD (`proof-of-delivery` / `{shipmentId}/complete`):** `shipment_id`*, `unit_id`(req sin unit_ids) | `unit_ids[]`(1..500 distinct),
GPS opcional (`lat`/`lng` o `location:{lat,lng,accuracy_m,captured_at}`), `confirmation`*(≤512; opcional para carrier externo y mostrador),
`photo_url`?/`photo_path`?/`photo_paths[]`(1..20)/`photo` inline(≤10MB), `evidence_ids[]`?, `payment?{method:(cash|qr|transfer|card), amount_cents≥1, currency}`,
baseRules `occurred_at`/`idempotency_key`.

> **Foto "obligatoria pero asíncrona":** el POD no se bloquea por la foto. Si mandás `photo_path`, debe existir
> en el disco de evidencias o da 422. Flujo recomendado: subir con `deliveries/photos` → usar el `path` devuelto
> como `photo_path` en el POD.

> **`deliveries/failed`:** la app debe primero `GET config/failure-reasons` (§7.1) y mandar el `code` slug del
> catálogo. Reason inactivo/desconocido o foto/nota faltante → 422.

### 7.1 Catálogo de motivos de no‑entrega

- **GET `app/config/failure-reasons`** → catálogo activo configurable por admin.
- Admin CRUD: `GET/POST/PUT/DELETE app/admin/failure-reasons`.

### 7.2 Recepciones de nodo / Picking

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| POST | `node-receptions` | `shipment_id`*, `occurred_at`* (resto server‑side; opcional origin/destination/kinds/expected) | **201** `{ data: NodeReceptionView }` |
| GET | `node-receptions` | `node_id`?, `status`?(open\|reconciled), paginación | `{ data:[NodeReceptionSummaryView], meta }` |
| POST | `node-receptions/{shipmentId}/units/location` · `/units/{unitId}/location` (`enforce.store.node:body.node_id`) | `node_id`*, `location`*(1..64), `occurred_at`*, `unit_ids[]`(req sin `{unitId}`) | NodeReceptionView |
| GET | `node-receptions/{shipmentId}/{nodeId}` (`enforce.store.node:route.nodeId`) | — | 404 `node_reception_not_found` |
| POST | `node-receptions/units` (`enforce.store.node:body.destination_node_id`) | baseRules(unit_id) + `destination_node_id`*, GPS opc | NodeReceptionView |
| POST | `node-receptions/reconcile` (`enforce.store.node:body.destination_node_id`) | `shipment_id`*, `destination_node_id`*, `occurred_at`*, `notes`?, `photo_path`?, `missing[]`{unit_id*, reason*}, `surplus[]`{unit_id*, belongs_to_shipment_id?} | NodeReceptionView |
| POST/GET | `picking/{shipmentId}` · POST `picking/{shipmentId}/confirm` (roles prep/sup/plan/admin) | confirm: `unit_id`?/`barcode`?/`occurred_at`? (≥1 de unit_id/barcode) | `{ data: PickWorklistView }` |

**`NodeReceptionView`** = `id, shipment_id, origin_node_id, destination_node_id, corridor, status, expected_unit_ids[], received_unit_ids[], missing_unit_ids[], surplus_unit_ids[], expected_count, received_count, missing_count, surplus_count, complete:bool, opened_at, reconciled_at, units[{unit_id, sku, product_name, product_image_url, unit_index, unit_total, piece_index, piece_total, location, located_at}], reconciliation{notes, photo_path, missing, surplus}`

**`PickWorklistView`** = `id, shipment_id, node_id, status, opened_at, closed_at, summary{total, picked, pending_pick, delivered, pending_delivery}, lines[{unit_id, sku, product_name, product_label, location_id, location_code, quantity, picked:bool, picked_at, delivered:bool}]`

---

## 8. Etiquetas (labels)  (`/api/v1/app/*`)

> **Nombres de campo del payload real:** `key_id` (NO `k`), `qr_content` (NO `qr`/`payload`), anidados
> `unit:{index,total}` y `piece:{index,total}` (NO planos `unit_index`).

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| GET | `orders/{orderNumber}/labels` | — | `{ data:[EmittedLabelView] }` (deduplicado por bulto físico) |
| POST | `orders/{orderNumber}/labels` (`order.scope`) | opcional (batch explícito = origin+destination+≥1 line; si no, emite por pedido autorizado+pendiente; abiertas key_id:0): `origin`?, `destination`?, `lines[]`?{sku, name, quantity≥1, pieces_per_unit?} | **201** `{ data:[EmittedLabelView] }`. 409 `label_already_emitted` |
| GET | `orders/{orderNumber}/labels/zpl` | — | texto crudo `application/x-zpl` |
| GET | `orders/{orderNumber}/dispatch-lines` | — | `{ order_reference, destinations:[{shipment_reference, destination, line_count}], data:[{ sku, product_name, image_url, quantity, pieces_per_unit, line_number, origin, destination, shipment_id, shipment_reference, authorized:bool, authorized_reason, authorized_reason_code:(not_assigned|vehicle_unfit), label_status }] }` |
| GET | `labels/{labelId}/resolve` | — | `{ label_id, resolved:bool, order_number, unit_id, shipment_id, sku, product_name, line_number, unit{index,total}, piece{index,total}, customer_name, customer_document_id, customer_phone, destination_node_id }` (fallback online; **no** envuelto en `data`) |
| GET | `labels/public-keys` | — | `{ data:{ open:bool, active_key_id:int\|null, keys:[{id:int, public_key:base64 Ed25519}] } }` |
| GET | `printers` | (scope por nodo/rol) | `{ data:[{ id, name, model, host, port, language:(zpl|other), node_id, node_name, location }] }` |
| POST | `labels/verify` (execution) | `payload`*(≤4096), `signature`*(≤512 base64url), `key_id`*(int≥1) | 200 `{ data:{ valid:bool, result } }` (etiqueta mala = 200, es hecho de negocio) |

**`EmittedLabelView`** = `order_number, label_id(ULID), key_id(int; 0 = ABIERTA/sin firma), sku, line_number, qr_content(JSON firmado), zpl, emitted_at(epoch), product_name, image_url, origin{code,name}, destination{type,name,address}, unit_id, shipment_id, unit{index,total}, piece{index,total}`

> **Etiquetas abiertas:** `labels/public-keys` con `open:true` significa que la app **NO** debe verificar la
> firma del QR; valida por pertenencia/registro (clave `k:0`). No hay reimpresión ni revocación. La emisión es
> automática al adjuntar la parada a la ruta (reactor `route_stop_attached`) + barrido cron.

---

## 9. Tiempo real (Soketi / protocolo Pusher)

| Método | Ruta | Body | Respuesta |
|---|---|---|---|
| GET | `app/broadcasting/config` | — | `{ enabled:bool, key:string\|null (clave pública de la app), cluster, path:"/app", channels:{ <topic>:["private-<channel>"] } }` |
| POST | `app/broadcasting/auth` | `socket_id`*(regex `\d+\.\d+`), `channel_name`*(con prefijo, p.ej. `private-user.42`) | 200 `{ auth:"<key>:<hmac>", channel_data? }`. 503 si realtime off, 403 `forbidden` si no puede unirse |

- Conectar a `ws(s)://<host API>/app/<key>`. `channels` = **exactamente** los canales a los que este usuario
  puede suscribirse. Topic ausente = sin realtime en esa pantalla (la app sigue con refresco temporizado).
- `enabled:false` = el entorno no tiene realtime.

### 9.1 Nombres de canal y quién se une

- Personal: `private-user.{id}` (int; solo ese usuario).
- Por topic, UN canal por dimensión/rol: `<topic>.all` (oficina), `<topic>.city.<dept_code>` (p.ej. `santa_cruz`),
  `<topic>.node.<uuid>`, `<topic>.driver.<uuid>`, `<topic>.carrier.<uuid>`.
- **Matriz de topics:** `fleet` all=Admin/Sup, city=Planificador · `planning` ídem · `tracking` all=Admin/Sup,
  city=Plan/Prep, node=Tienda, driver=Chofer, carrier=Transportista · `picking` all=oficina, city=Prep/Plan ·
  `store` all=oficina, node=Tienda · `operations` all=oficina, city=Plan · `loading` all=oficina, city=Prep, driver=Chofer.
- El backend emite cada hecho a **todos** los canales que cubren la entidad; la app se suscribe a su único canal
  por topic y filtra por id del payload.

### 9.2 Eventos (name = `broadcastAs`, payload = `broadcastWith`)

| Evento | Canal | Payload |
|---|---|---|
| `inbox.updated` | `private-user.{id}` | `{ unread:int }` — refresca badge |
| `staff.message` | `private-user.{id}` | `{ thread_id }` |
| `route.updated` | `private-user.{id}` de cada tripulante | `{ route_id:uuid\|null, vehicle_id, off_route?:bool, rerouted?:bool, stops?:[{shipment_id, eta_at}] }` → re‑fetch `GET app/vehicles/{id}/route` |
| `tracking.updated` | `private-order.{shipment_id}` + `private-tracking.<dim>` | `{ shipment_id, order_reference:string\|null, status, event }` |
| `loading.updated` | `private-loading.<dim>` | `{ vehicle_id, shipment_id:string\|null }` |
| `picking.updated` | `private-picking.<dim>` | `{ shipment_id, order_reference, plan_id, vehicle_id }` |
| `store.updated` | `private-store.node.{uuid}` | `{ node_id, shipment_id:string\|null }` |
| `dashboard.updated` | `private-operations.*` | `{ plan_date }` |
| `alerts.updated` | topic `operations` | alertas de telemetría |

> Todos los eventos son señales: el payload es primitivo, **solo dispara re‑fetch**; el contenido nunca viaja
> por el socket. Con `BROADCAST_CONNECTION=null|log` no se emite nada.

---

## 10. Staff / admin‑en‑app, bandeja y mensajería

> `{userId}` aquí es **entero** (no UUID).

### 10.1 Broadcasts y bandeja

| Método | Ruta | Rol | Body/Query | Respuesta |
|---|---|---|---|---|
| POST | `broadcasts` | admin | `audience:{role?, node_id?, user_ids?:int[≤500]}`*, `title`*(≤120), `body`*(≤1000), `link`?(≤500) | **201** `{ data:{ id:uuid7, recipient_count } }` |
| GET | `broadcasts` | sup/admin | paginación | item `{ id, title, body, link, sent_at, audience, recipient_count, read_count, sent_by:{id,name} }` |
| GET | `inbox` | cualquiera | `?unread=true\|false` + paginación | item `{ kind:"notice"\|"alert"\|"document", id, title, body, link, sent_at, read:bool, read_at, severity }`; `meta.unread`:int |
| POST | `inbox/read-all` | — | — | `{ data:{ marked:int } }` |
| POST | `inbox/{broadcastId}/read` | — | — | `{ data:{ id, read:true } }` |

### 10.2 Mensajería (hilos)

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| POST | `messages` | `thread_id`?(uuid), `audience:{role?, node_id?, user_ids?}`, `title`?(≤120), `body`*(≤1000), `link`? | **201** `{ data:{ id, thread_id, participant_count } }` |
| GET | `messages/threads` | paginación | item `{ thread_id, last_message:Message, participants:[{id,name}], unread:int }` |
| GET | `messages/threads/{threadId}` | — | mensajes viejo→nuevo + `read:bool`; `meta.unread`, `meta.thread_id` |
| POST | `messages/threads/{threadId}/read` | — | `{ data:{ thread_id, marked } }` |

**`Message`** = `{ id, thread_id, reply_to_id, title, body, link, sent_at, sent_by:{id,name} }`

### 10.3 Directorio de staff (roles sup/admin)

| Método | Ruta | Body/Query | Respuesta |
|---|---|---|---|
| GET | `staff` | `q`?, `role`?, `node_id`?, `without_node`?, `city`?, `without_city`? + paginación | summary (ver abajo) |
| GET | `staff/{userId}` | — | `{ data: Profile }` = summary + `{ created_at, personal:{...}, driver:DriverBlock, current_vehicle:{crew_id, vehicle_id, plate, assembled_for}, devices[] }` |
| GET | `staff/{userId}/documents` | paginación | doc `{ id, source:"staff"\|"fleet", document_type, reference, issued_on, expires_on, expired:bool, note, side, mime_type, url, created_at }` |
| POST | `staff/{userId}/documents` (multipart) | `document_type`*(≤60), `reference`?, `issued_on`?, `expires_on`?, `note`?, `side`?(front\|back), `file`*(pdf/jpg/png/webp ≤10MB) | **201** `{ data: Document }` |
| GET | `staff/{userId}/activity` | `type`?(scan\|assignment\|checklist\|device), `from`?, `to`? + paginación | `{ type, at, title, detail, (plate, previous_plate) }` |
| GET | `staff/{userId}/photos` | — | `{ kind:"profile"\|"document", url, at, label, side }` |
| PUT | `staff/{userId}/node` | `node_id`(nullable uuid) | `{ data: Profile }` (también fija city = dept del nodo) |
| PUT | `staff/{userId}/profile` | `phone`?, `phone_secondary`?, `national_id`?, `birth_date`?(antes de hoy), `address`?, `emergency_contact_name`?, `emergency_contact_phone`?, `city`? | `{ data: Profile }` |
| POST | `staff/{userId}/photo` (multipart) | `photo`*(imagen ≤8MB) | **201** `{ data: Profile }` |

**staff summary** = `{ id:int, name, email, roles[], node:{id,name,type,city}, city, city_name, driver_id, carrier_id, phone, national_id, photo_url }`

---

## 11. Alcance (scope), telemetría, carriers y watch

### 11.1 Scope por ciudad / nodo / asignación

- **Ciudad** (`users.city`): las escrituras llevan middleware `order.scope` → 403 `out_of_scope_city` /
  `out_of_scope_node` / `out_of_scope_assignment` cuando el envío queda fuera de la ciudad/tienda/asignación del
  usuario. Las lecturas abiertas (`orders/lookup`, tracking público) **no** llevan scope.
- Reschedule aplica `out_of_scope_city`, `insufficient_role`, `driver_batch_limit`, `scope_too_large`.
- Los códigos de ciudad son slugs de departamento (`santa_cruz`, `la_paz`, …).

### 11.2 Telemetría GPS del vehículo

- **POST `app/telemetry/pings`** con `vehicle_id` — es el ingest que alimenta off‑route y recálculo de ruta.
  Acepta `speed_mps`. (Buffered; puede responder 429/`Retry-After`.)
- No confundir con `tracking/shipments/{id}/position` (posición del envío, no dispara reroute del vehículo).

### 11.3 Carriers (tercerización)  (`/api/v1/app/carriers/*`, cada uno con `EnsureCarrierScope`)

Scope por `users.carrier_id`. Modos: LIST (fuerza `?carrier_id` al propio), TRIP/SETTLEMENT (verifica que el
recurso sea del carrier), CARRIER, OFFICE (403 para rol carrier). Oficina = Admin/Supervisor cruza carriers.

| Método | Ruta | Modo | Notas |
|---|---|---|---|
| GET | `carriers` | LIST | `?status=active\|suspended` → `{ data:[{ id, name, tax_id, status, average_rating, rating_count, documents }] }` |
| GET | `carriers/me/assignments` | LIST (paginación obligatoria) | `?carrier_id`(oficina), `status`(CSV scheduled,in_progress,closed,cancelled) → viajes con envíos y unidades |
| GET | `carriers/corridors` | LIST | corredores con `vehicle_classes[]` |
| POST | `carriers/trips/{tripId}/start` · `/close` | TRIP | → `CarrierTripView{ trip_id, carrier_id, reference, status, scheduled_at, started_at, closed_at, cancelled_at, shipments_count }` |
| POST | `carriers/trips/{tripId}/arrived` | TRIP | `destination_municipality`?(≤120), `arrived_at`? |
| POST | `carriers/trips/{tripId}/photos` (multipart) | TRIP | `shipment_id`*, `photo`*(≤10MB), `kind`?, `idempotency_key`? → **201** `{ data:{ kind, disk, path, url } }` |
| POST | `carriers/trips/{tripId}/shipments/{shipmentId}/delivery` | TRIP | `photo_url`?(≤2048), `evidence_id`?, `delivered_at`? → CarrierTripView (idempotente por trip+shipment) |
| GET | `carriers/{carrierId}/tariff` | CARRIER | `corridor_from, corridor_to, corridor_type, vehicle_class` → TariffView. 404 `tariff_not_found` |
| GET | `carriers/tariffs/cheapest` | OFFICE | mismo query → TariffView |
| GET | `carriers/assignment` | OFFICE | `corridor_from, corridor_to, corridor_type, volume_m3` → `{ data:{ volume_m3, vehicle_class, tariff } }` |
| GET | `carriers/settlements` | LIST (paginación obligatoria) | liquidaciones |
| GET | `carriers/settlements/{settlementId}` | SETTLEMENT | 404 `settlement_not_found` |
| POST | `carriers/settlements/{settlementId}/approve` · `/pay` · `/dispute` | OFFICE/OFFICE/SETTLEMENT | approve/pay/dispute → **202** |

### 11.4 Watch (smartwatch)

- **GET `app/watch/summary`** — `date`? (def hoy La Paz); vincula por `users.driver_id`/`users.helper_id`.
  - → `{ data:{ has_route:bool, vehicle_plate, stop_number:int\|null, stops_total, stops_remaining, next_stop:{order_reference, customer_name, address, eta_iso}\|null, off_route:bool\|null, unread_notifications:int } }`
  - Degradado (todo null/0) si no vinculado / sin ruta. **Solo existe `watch/summary`**; Fase 2 aún no.

### 11.5 Warehouse (ubicaciones por SKU)

- **GET `app/warehouse/locations`** — `sku`*(≤120), `node_id`?(uuid), `with_stock`?(def true) → paginado:
  `{ data:[{ location_id, node_id, code, sku, quantity, zone, aisle, rack, bin, path_label(p.ej. "A · 01 · 03 · B"), pos_x, pos_y, pos_z, dim_w, dim_d, dim_h }], meta }`.

---

## 12. Divergencias y notas finales para el equipo Flutter

1. **Nombres de campo de etiqueta:** el payload real usa `key_id` / `qr_content` / `unit{index,total}` /
   `piece{index,total}` — no los planos `k` / `qr` / `unit_index` que a veces se asumían.
2. **Checkout/alta de pedido** viven en la puerta **channels** (`/api/v1/channels`), no en la de la app. Las
   lecturas de pedido de la app van por `orders/lookup` + tracking + detalle de envío en la puerta app.
3. `LookupOrders`, `dispatch-lines`, `labels/{id}/resolve` y `shipments/{id}/legs` arman su **propio** envelope
   de nivel superior (no el genérico `{data}`); las formas de arriba lo reflejan.
4. No hay FormRequest bajo `app/Http/Requests` (vacío): la validación de auth/staff/app‑config es inline; los
   endpoints de paquete sí usan FormRequests en cada `Presentation/Http/Request/`.
5. Las formas salen de controllers + FormRequest + ReadModel (verdad de runtime). Los paths de
   `openapi/v1.yaml` están presentes pero **no** se verificaron campo por campo: tratá cualquier divergencia
   con OpenAPI como bug de doc, no como override del código.

### Cuentas de prueba (dev)

`*@dismac.test` / `password123` — un usuario por rol: admin, supervisor, chofer, preparador, tienda,
transportista, planificador, tripulante. (Chofer↔vehículo ya vinculados; datos sembrados ~14 días.)

### Checklist de arranque de la app

1. `GET app-config` (público) → leer `version.*`, `polling.*`, `map.*`, `field.*`.
2. `POST auth/login` (con `device.fingerprint`) → guardar `token`; manejar `two_factor_required`.
3. Interceptor global: 426 → muro de actualización; 401 `device_revoked`/`session_superseded` → logout; parsear `error.code`.
4. `GET app/broadcasting/config` → suscribir solo los `channels` devueltos; autorizar con `broadcasting/auth`; si `enabled:false` usar `polling.*`.
5. Según rol: chofer → `fleet/my-crew` + `vehicles/{id}/route` (sin `?date`); preparador → `picking/*`; tienda → `node-receptions/*`; oficina → `plans/*` + `shipments/*`.
