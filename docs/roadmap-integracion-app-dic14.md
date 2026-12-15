# Roadmap de integración app ↔ backend — auditoría dic 2026

> Estado del backend al 2026-12-14: 6 puntos de auditoría implementados y verificados en verde
> (Pint, PHPStan nivel 8, Pest de paquetes afectados), más el fix del advisory de `laravel/pint`.
> Este documento es el plan para integrar esos cambios de punta a punta, incluyendo lo que la
> **app Flutter** y el **storefront** deben hacer, y la secuencia de despliegue.

## 0. Qué cambió en el backend (resumen con impacto por cliente)

| # | Cambio | ¿Impacta a la app/cliente? | Acción del cliente |
|---|--------|----------------------------|--------------------|
| 1 | **Alcance (`order.scope`) en lecturas** antes abiertas | **SÍ (app Flutter)** | Manejar `403 out_of_scope_*` |
| 1b | **IDOR `GET /channels/orders/{order}`** ahora exige cliente | **SÍ (storefront)** | Enviar `X-Customer-Id` |
| 2 | Índices restaurados al particionar (outbox, scan events) | No | — (solo ops, ver §4) |
| 3 | Paginación empujada a SQL en 8 listados | No (shape idéntico) | — (opcional usar `meta`) |
| 4 | +83 tests en replenishment | No | — |
| 5 | Read models cross-context por QueryBus | No (byte-idéntico) | — |
| 6 | Mails (`PasswordOtp`, `SurveyInvitation`) → `ShouldQueue` | No | — (ops: colas, ver §4) |

Solo **dos** cambios exigen trabajo del lado del cliente: §1 (app Flutter) y §1b (storefront). El resto es
transparente (mismo contrato) o puramente operativo.

---

## Fase 1 — App Flutter: manejar el 403 de alcance (`out_of_scope_*`)

**Contexto.** Varias **lecturas** de la puerta `/api/v1/app/*` que antes estaban abiertas ahora exigen que
el envío/pedido esté dentro del alcance del usuario autenticado (su **ciudad**, su **tienda/nodo** o su
**asignación**). El alcance se deriva del token — **la app NO manda ningún header nuevo**. Oficina / Admin /
Supervisor pasan siempre. Un chofer/preparador/planificador que pida un envío fuera de su alcance ahora
recibe **403** en vez de los datos.

**Endpoints recién protegidos (lecturas):**

| Método | Ruta (`/api/v1/app/...`) | Antes | Ahora |
|--------|--------------------------|-------|-------|
| GET | `deliveries/{shipmentId}` (estado + escaneos) | abierto | `order.scope` |
| GET | `deliveries/{shipmentId}/evidence` (URL firmada) | abierto | `order.scope` |
| GET | `tracking/shipments/{shipmentId}` (show) | abierto | `order.scope` |
| GET | `tracking/shipments/{shipmentId}/units` | abierto | `order.scope` |
| POST | `tracking/shipments/{shipmentId}/position` (GPS) | abierto | `order.scope` (anti-spoof) |
| GET | `orders/{orderNumber}/labels` · `.../labels/zpl` | abierto | `order.scope` |
| GET | `orders/{orderNumber}/dispatch-lines` | abierto | `order.scope` |
| GET | `labels/{labelId}/resolve` | abierto | alcance in-controller |

> Las **escrituras** de operación (scans, POD, failed, arrived, skip, etc.) ya tenían `order.scope` desde
> antes; su comportamiento no cambia.

**Contrato del 403** (RFC 7807, igual que el resto de errores de la API):

```json
{
  "type": "about:blank",
  "title": "Forbidden",
  "status": 403,
  "detail": "El envío está fuera de tu alcance (ciudad).",
  "error": { "code": "out_of_scope_city", "message": "El envío está fuera de tu alcance (ciudad)." }
}
```

Códigos posibles: `out_of_scope_city`, `out_of_scope_node`, `out_of_scope_assignment`.

**Tareas de la app:**

- [ ] Interceptor HTTP: detectar `403` con `error.code` que empiece en `out_of_scope_` y tratarlo como un
      estado de negocio esperado (NO como error genérico ni como sesión caída → **no desloguear**).
- [ ] UI: ocultar/deshabilitar la ficha del envío fuera de alcance y mostrar un mensaje claro
      ("Este envío no está en tu ciudad/ruta asignada"). Usar `error.message` tal cual (ya viene en español).
- [ ] Revisar pantallas que hoy abren un envío por deep-link / escaneo de QR de un pedido ajeno: deben
      degradar al 403 sin romper la navegación.
- [ ] GPS (`POST .../position`): si el envío sale del alcance (p. ej. tras un reassign), parar el envío de
      posiciones de ese envío al recibir 403; no reintentar en loop.
- [ ] QA de regresión con los 3 roles reales (chofer, preparador, planificador) en **dos ciudades
      distintas**: confirmar que el flujo propio pasa y el cruzado da 403 manejado.

---

## Fase 2 — Storefront (puerta `channels`): declarar el cliente en la lectura de pedidos

**Contexto.** `GET /api/v1/channels/orders/{order}` tenía un IDOR: con la credencial de canal se podía leer
**cualquier** pedido por id. La puerta `channels` autentica **por canal** (`X-Channel-Key`/`X-Channel-Secret`),
no por cliente, así que el dueño del pedido **no se puede derivar del token**: el canal debe declararlo.

**Cambio de contrato (único que rompe):** la lectura ahora exige el cliente dueño del pedido vía header
**`X-Customer-Id`** (respaldo: query `customer_id`) — el mismo id con que el storefront creó el pedido
(`PlaceOrder.customer_id`). Si no se declara, o es de otro cliente, o no existe → **404 idéntico** (no revela
si el pedido existe).

**Tareas del storefront:**

- [ ] En toda llamada a `GET /channels/orders/{order}`, enviar `X-Customer-Id: <customerId>` (el del usuario
      logueado en el storefront, el mismo que se mandó en `POST /channels/orders`).
- [ ] Manejar el `404` como "pedido no encontrado" (sin distinguir ajeno/inexistente).
- [ ] QA: pedido propio → 200; pedido de otro cliente con mi `X-Customer-Id` → 404; sin header → 404.

> OpenAPI (`openapi/v1.yaml`) ya documenta el header `X-Customer-Id`, el query `customer_id` y el nuevo 404.

---

## Fase 3 — Backend: puerta de calidad

- [ ] **Suite completa** (la corre el dueño — regla `owner-runs-full-suite`):
      `docker compose exec -T app php -d memory_limit=-1 ./vendor/bin/pest`.
- [ ] Confirmar `composer audit --locked` limpio (ya verificado: Pint v1.32.4).

---

## Fase 4 — Operaciones (pre-deploy, no es código)

- [ ] **Worker de colas** escuchando las colas de los mails nuevos:
      `--queue=mail-otp,mail,default` (si no, los correos de OTP y de encuesta quedan encolados sin salir).
- [ ] **Índices en prod**: las migraciones nuevas restauran índices sobre el **padre particionado**. En los
      volúmenes actuales corre instantáneo. Para una tabla ya enorme, construir por partición hoja con
      `CREATE INDEX CONCURRENTLY` + `ATTACH PARTITION` en ventana (CONCURRENTLY no corre dentro de la
      transacción de la migración ni directo sobre el padre).
- [ ] Correr migraciones con la conexión directa: `php artisan migrate --force --database=pgsql_direct`.

---

## Fase 5 — Despliegue (orden sugerido)

Promoción por entornos `dev → staging → producción`:

1. **Backend primero** a staging, con el 403 de alcance y el 404 de pedidos activos.
2. **App Flutter** con el manejo del 403 (Fase 1) — puede ir en paralelo al deploy de backend porque el 403
   ya se maneja como estado esperado; pero **no** liberar la app vieja contra el backend nuevo sin el
   interceptor, o un envío fuera de alcance se verá como error genérico.
3. **Storefront** con `X-Customer-Id` (Fase 2) **antes o junto** al deploy de backend a producción: es el
   único cambio que rompe si el cliente no lo acompaña. Coordinar la ventana.
4. Smoke test en staging: un envío propio y uno ajeno por cada rol; un pedido con y sin `X-Customer-Id`.

---

## Resumen de responsabilidades

| Equipo | Qué hace | Bloqueante de prod |
|--------|----------|--------------------|
| Backend | Suite completa + migraciones | Sí |
| Ops | Worker con colas de mail + índices | Sí (mail) / No (índices hoy) |
| App Flutter | Interceptor + UI del 403 `out_of_scope_*` | Recomendado (UX) |
| Storefront | Header `X-Customer-Id` en lectura de pedidos | **Sí** (contrato) |

> Para el detalle técnico de cada punto, ver la memoria de la auditoría (`audit-fixes-dic14-6points`) y, para
> el modelo de alcance por ciudad/rol, la ruta `routes/api/*.php` + el middleware `EnsureOrderScope`.
