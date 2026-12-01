# Roadmap consolidado — Modelo operativo de fulfillment (post-retroalimentación)

> **Para quién:** el dueño del proyecto y el equipo de producto/ingeniería de la plataforma logística Dismac.
> Consolida la retroalimentación de la presentación inicial y **las decisiones que el dueño tomó sobre ella**
> (2026-11-21), y la convierte en un plan de construcción de largo alcance (~1 año), por capas transversales.
>
> **Cómo leer:** cada tema marca el estado real del código con **EXISTE** / **PARCIAL** / **FALTA**, con
> referencias `archivo:línea` verificadas del árbol actual. Nada está implementado por aparecer acá: es el plan.

Fecha de consolidación: 2026-11-21 · Incorpora las decisiones D1–D6 (sección 7).

---

## 1. Contexto y método

Tras presentar el proyecto, llegó retroalimentación operativa (entrega, tercerización, picking mayorista,
almacén). Este roadmap: (1) **expande** cada punto a requisitos; (2) lo **contrasta** con el código actual
(mapeo con 4 exploraciones de estado real); (3) lo **ordena por capa transversal** —cimientos compartidos
primero, luego cada negocio (cliente final → mayorista/corporativo → servicio técnico).

**Por qué por capa transversal (decisión del dueño):** los tres negocios comparten la mecánica de fondo
(unidad/bulto, entrega parcial, tercerización, ubicación de producto, configuración por municipio/turno).
Construir esa base una vez evita reescribir el despacho tres veces y hace que cerrar cliente final deje lista
medio mayorista. Se cierra cliente final (flota propia y tercerizado, Olas 1–2) apenas la base mínima está
lista, antes de abrir mayorista/corporativo (Ola 4) y servicio técnico (Ola 5).

**Relación con otros roadmaps:** `docs/roadmap-ecommerce-b2b-b2c-c2c.md`, `docs/roadmap-estructura-escalabilidad.md`,
`docs/roadmap-alta-disponibilidad-escala.md`, `docs/roadmap-calificacion-cupones-automatizacion-etiquetas.md`.

---

## 2. Principios y decisiones de diseño (aplican a todas las olas)

- **DDD + CQRS + Clean Architecture, un package por bounded context**, extraíble a microservicio (ADR 001/008).
- **I/O externo por outbox transaccional**, idempotente; nada de HTTP síncrono en un request de usuario.
- **UUID v7** de identidad; **nunca** se muestra un UUID al usuario. El número de pedido legible es el
  correlativo externo del servicio (ya resuelto, `order_reference`).
- **Offline-first en terreno**: la app de chofer/preparador/**transportadora** opera sin red; fotos y escaneos
  se encolan y concilian. Ninguna captura bloqueante por conectividad.
- **Comportamiento configurable, estilo Magento** (`/admin/configuration`, ver patrón existente): turnos,
  horarios, municipios y el switch de firma son **configuración**, no código. Una config cambia el
  comportamiento de **todos los pedidos y de la app** al instante.
- **WMS PROPIO, no dependencia de terceros (decisión D4):** el objetivo es **reemplazar** Lisa/SAP para la
  ubicación de productos, no integrarse a ellos. Refuerza el principio de la plataforma "vive fuera de SAP".
- **Migraciones aditivas e idempotentes**; nunca destructivas. **Producto siempre con nombre + SKU** (nunca
  "bulto" suelto). Admin en inglés; comentarios y docs en español; contrato OpenAPI en el mismo cambio.

---

## 3. Mapa de estado actual (resumen ejecutivo)

| Tema | Veredicto | Nota (incluye la decisión tomada) |
|---|---|---|
| POD con foto / firma | **PARCIAL** | Hoy el POD exige `confirmation` (QR/texto); la foto es obligatoria **no bloqueante**; la firma es evidencia opcional. **D-firma:** la foto será la prueba y la firma pasa a **switch de configuración global** (on/off) que refleja a todos los pedidos y a la app. |
| Reprogramar (día/turno/hora) | **PARCIAL** | Existe fecha + ventana HH:MM–HH:MM, solo admin. **D1:** turnos **configurables** (horarios + municipios), para entrega **y para transportadoras**; presets siguiente día / siguiente turno / hora puntual; reprogramar desde la app del chofer. |
| Saltos / orden flexible | **PARCIAL** | Completar/fallar por `shipmentId` → atención fuera de orden *de facto*; falta acción "saltar y dejar pendiente" y reordenar en ruta. |
| Chofer+ayudante cargan; un corporativo por camión | **PARCIAL** | Tripulación existe. **D6:** "un corporativo por camión" = **regla dura** (costos); un camión se dedica a un cliente; lo carga/descarga **un usuario responsable + sus ayudantes**. |
| Tercerización (carrier/handoff/"entregado a transportadora") | **EXISTE** | Carrier + CarrierTrip + handoff propio + estado `HANDED_TO_CARRIER`. |
| Multi-tramo hub-and-spoke (propio/tercerizado por depto) | **EXISTE (núcleo)** | Itinerario por tramos; madurez parcial (sin reruteo dinámico). |
| POD del tercerizado (fotos del tercero) | **FALTA** | **D2:** lo sube el **tercerizado desde la app, con usuario "transportadora"**; podrá elegir la **hora de entrega** o usar la actual, y se comunica a la app. |
| "Llegó a la ciudad, el proveedor te contactará" | **FALTA** | Sin estado ni notificación de llegada tercerizada. |
| Carga a empresa / consolidación multi-empresa | **FALTA → reencuadrado** | **D3:** la empresa es **un cliente B2B más**; la diferencia es la **modalidad de transporte** (nosotros mandamos el camión / ella manda el suyo) y debe soportar **entrega parcial** (p. ej. 80 de 100). NO es un TMS multi-tenant; lo que DPN consolide con otras empresas es negocio de DPN, fuera de nuestro alcance. |
| Picking (qué recoger) | **PARCIAL** | Escaneo de preparación en desuso; sin worklist ni picking por ubicación. |
| Entregas parciales (80 de 100, saldo pendiente) | **FALTA** | POD terminal cierra el envío; `shipment_units` sin estado por bulto. **Cimiento más apalancado** (D3 lo exige). |
| Recojo en almacén: escanear → entregado → cierra | **EXISTE (mostrador)** | POD de mostrador cierra sin QR del cliente; falta extenderlo con saldo por bulto. |
| Registro entregado vs pendiente ("x de n") | **FALTA** | No hay saldo por SKU/bulto para pedidos de cliente. |
| Mayorista / corporativo (B2B) | **FALTA** | No existe tipo de cliente B2B. |
| Modalidad de transporte elegible | **PARCIAL** | Propio/tercerizado es decisión **interna**; "cliente manda su camión" **FALTA**. |
| WMS / ubicación de productos | **FALTA** | Solo estante por recepción. **D4:** construir **WMS propio de reemplazo** (no integrar Lisa/SAP). |
| Código de barras de producto | **PARCIAL** | SKU es central; el escaneo de terreno es de **etiqueta de bulto** (QR/Code128), no de código de barras de producto. |
| Servicio técnico / instalación / reparación / devolución | **FALTA** | **D5:** alcance **amplio** — instalación, entrega, despacho, reparaciones, devoluciones, y **valorización fraccional (p. ej. 0.5)** de ítems reparados/devueltos para **liquidaciones de bodega**. "Pensar en grande". |
| SAP/OMS: importar pedidos | **PARCIAL** | Checkout→`order_paid`→shipment productivo; el SAP connector importa a DTOs pero **no los persiste**. Alineado con no depender de SAP (D4). |

---

## 4. Expansión de la retroalimentación (requisitos, ya con decisiones)

### R1 — Tres negocios: cliente final, mayorista/corporativo, servicio técnico
Un motor de fulfillment para los tres. Prioridad: cliente final (flota propia + tercerizado) → mayorista/
corporativo → servicio técnico (que es amplio, ver R9).

### R2 — Reprogramación flexible con saltos y turnos configurables  ·  (D1)
El chofer y la oficina reprograman a **siguiente día**, **siguiente turno** u **hora específica**, y **saltan**
paradas dejándolas **pendientes**. Los **turnos y sus horarios son configurables por municipio**, tanto para
entregas propias como para **transportadoras**.

### R3 — Carga por tripulación; un corporativo por camión  ·  (D6)
Chofer + ayudante cargan. **Un camión se dedica a un cliente corporativo** (regla dura por costos). La carga/
descarga la hace **un usuario responsable + sus ayudantes** (no se mezclan responsables ni clientes en el viaje).

### R4 — Empresa como cliente B2B + modalidad de transporte + parcialidad  ·  (D3)
La "empresa" a la que llega carga es **un cliente B2B más**. La diferencia es cómo se transporta: **nosotros
mandamos el camión** o **la empresa manda el suyo**. Debe poder **entregar parcialmente** (ej.: pide 100
heladeras, se entregan 80 → 80 entregadas, 20 pendientes). No se modela un TMS multi-tenant; la consolidación
que haga la transportadora con otras empresas es su negocio, fuera de la plataforma.

### R5 — Tercerización al cliente final: prueba del tercero, hora y coordinación  ·  (D2)
El **tercerizado sube la foto de entrega desde la app con usuario "transportadora"**, pudiendo **elegir la hora
de entrega** o usar la actual, y eso se comunica a la app. Al **llegar a la ciudad**, el sistema refleja el
estado y avisa ("tu proveedor te contactará"). Las transportadoras tienen **turnos/municipios configurables**.

### R6 — POD foto; firma configurable  ·  (D-firma)
La **foto** es la prueba de entrega. La **firma del cliente** pasa a un **switch de configuración global** para
activarla/desactivarla; la misma config aplica a **todos los pedidos y a la app** de entregas.

### R7 — Picking, recojo y entregas parciales mayorista
Picking de lo que se despacha; en **recojo en almacén**, escanear el producto lo marca **entregado** y al
completar **cierra el picking**; se registra **lo entregado vs lo pendiente** ("x de n") porque puede ser
total o **parcial**. (Cimiento común con R4: la parcialidad por bulto.)

### R8 — Modalidad "cliente manda su camión / nosotros / tercerizamos"  ·  (D3)
Modalidad de transporte **por pedido/cliente**: el cliente retira con **su propio camión**, **flota propia**, o
**tercerizado**. Hoy propio/tercerizado es interno; "cliente manda su camión" falta.

### R9 — Servicio técnico amplio + valorización para liquidaciones  ·  (D5)
No es solo entregar: **instalación, entrega, despacho, reparaciones y devoluciones**. Los ítems reparados o
devueltos se **valorizan fraccionalmente** (ej.: un teléfono reparado/devuelto = **0.5**) para las
**liquidaciones de bodega**. Pensar en grande: órdenes de servicio, estados de condición del activo,
reingreso a stock con valor ajustado.

### R10 — WMS propio (reemplazo, no integración)  ·  (D4)
La **ubicación de productos** la gobierna un **WMS propio** que **reemplaza** a Lisa/SAP (no dependemos de
ellos). Ubicaciones (zona/pasillo/estante/bin), picking por ubicación, escaneo de código de barras de producto,
y TMS/tracks de transporte.

---

## 5. Roadmap por olas

```
            Q1                     Q2                     Q3                     Q4
 OLA 0  ███████ cimientos transversales
 OLA 1       ███████ cliente final — flota propia
 OLA 2             ███████ cliente final — tercerizado / DPN
 OLA 3        ████████████████████ WMS propio + picking + TMS (track transversal)
 OLA 4                      ██████████ mayorista / corporativo B2B
 OLA 5                                  ████████████ servicio técnico (amplio)
 OLA 6  ████ OMS/SAP: ingreso de pedidos (transversal)
```

> Cada ola: **objetivo**, **estado actual**, **alcance/entregables** (por bounded context), **dependencias**,
> **riesgos**, **DoD**. Trimestres orientativos; se solapan donde no hay dependencia.

---

### OLA 0 — Cimientos transversales (Q1)

#### 0.1 — Unidad/bulto con estado propio + entrega PARCIAL no-terminal  ·  (R4, R7 — **pieza más apalancada**)
- **Estado:** `shipment_units` **sin estado por bulto**
  (`shipments/database/migrations/2026_10_13_000603_create_shipment_units_table.php`); el POD es **terminal** y
  cierra el envío completo (`execution/src/Domain/Model/Delivery.php` `recordProofOfDeliveryForUnits()`), aun
  recibiendo solo algunos `unitIds`. Faltantes solo en traspasos internos, no re-entregables.
- **Alcance:** estado por bulto en `shipment_units` (pendiente/preparado/cargado/entregado/devuelto); POD **por
  bulto** que NO cierra el envío si quedan pendientes → estado **`PartiallyDelivered`** (no terminal) y
  re-entrega del saldo; saldo "entregado vs pendiente" por SKU/bulto derivado; proyección a `tracking` y aviso
  en `notifications`; OpenAPI aditivo. **Ejemplo guía (D3): 100 pedidas → 80 entregadas + 20 pendientes.**
- **Dependencias:** ninguna. **Habilita:** 0.4, OLA 2 (parcial tercerizado), OLA 4 (mayorista), R7 completo.
- **Riesgos:** toca las 4 máquinas de estado sincronizadas por outbox (sensible) → cubrir con tests de
  lifecycle. La idempotencia de escaneo por bulto ya existe y se reutiliza.
- **DoD:** un envío de N bultos se entrega en 2+ visitas; cada POD cierra solo sus bultos; queda
  `PartiallyDelivered` hasta el último; el saldo "x de n" es consultable y notificado.

#### 0.2 — POD foto + firma configurable (switch global)  ·  (R6)
- **Estado:** firma = `EvidenceKind::Signature` opcional (`execution/src/Domain/ValueObject/EvidenceKind.php`);
  POD exige `confirmation` (QR/texto); foto obligatoria no bloqueante.
- **Alcance:** la **foto** pasa a ser la prueba del cliente final (offline-first); **configuración global
  `pod.require_signature` (on/off)** estilo Magento (`/admin/configuration`), que refleja a **todos los pedidos
  y a la app** de entregas; cuando está off, no se pide ni captura firma; cuando on, se exige. Limpiar textos
  que nombran "firma" como confirmación.
- **Dependencias:** usa el patrón de configuración existente (ver memoria de configuración estilo Magento).
- **Riesgos:** conservar evidencias históricas con firma (no borrar); coordinar el contrato con la app.
- **DoD:** un solo switch activa/desactiva la firma en todos los pedidos y en la app; con firma off, el POD se
  cierra con foto; sin ruta que exija firma por código.

#### 0.3 — Turnos configurables (entrega y transportadoras) + reprogramación flexible  ·  (R2, D1)
- **Estado:** `RescheduleShipmentDelivery` exige **fecha + ventana HH:MM–HH:MM**; sin turnos ni presets; solo
  admin (`shipments/.../RescheduleShipmentsController.php`). Existe calendario de despacho por municipio y cupos.
- **Alcance:**
  - `capacity`/`shipments`: **catálogo de turnos configurable** (nombre + horario) **por municipio**, para
    **entregas** y para **transportadoras** (cada carrier/municipio con sus turnos/horarios de servicio), en
    `/admin/configuration`.
  - presets de reprogramación: **siguiente día**, **siguiente turno**, **hora específica**, derivados
    server-side contra calendario + cupos + turnos.
  - app chofer: endpoint de **reprogramación desde la app** (por rol), reusando el comando de dominio.
- **Dependencias:** calendario/cupos (existen). **Relación:** 0.4, OLA 2 (turnos de transportadora).
- **DoD:** turnos y horarios se configuran por municipio para entrega y transportadora; el chofer reprograma a
  siguiente día / siguiente turno / hora puntual respetando bloqueos y cupos.

#### 0.4 — Saltos de ubicación: saltar y dejar pendiente + reordenar en ruta  ·  (R2)
- **Estado:** secuencia fija por plan; completar/fallar por `shipmentId` (atención fuera de orden de facto); sin
  acción "saltar y dejar pendiente" ni reordenar en terreno (`execution/src/Domain/Model/VehicleRoute.php`).
- **Alcance:** acción de dominio **`skipStop`** (deja la parada pendiente/omitida con motivo+hora, sin fallarla)
  + **reordenar en ruta** con resecuenciado seguro; UI en la app del chofer; `route.updated`.
- **Dependencias:** 0.3 (una parada saltada suele reprogramarse).
- **DoD:** el chofer salta, sigue, y la saltada queda pendiente (no fallada), retomable o reprogramable, sin
  romper contadores "parada N de M".

---

### OLA 1 — Cliente final: flota propia (Q1–Q2)

#### 1.1 — Entrega fallida con salida (reprograma / reintento / retorno a almacén)
- **Estado:** catálogo de motivos **EXISTE**; tras el fallo la entrega queda **terminal** sin salida automática
  (`Delivery.php` `recordFailed`; compensación solo si es atribuible a la empresa).
- **Alcance:** ruta de salida elegible tras el fallo — reprograma (reusa 0.3), reintento en jornada, o **retorno
  a almacén** (reingreso a recepción/stock); reglas por motivo.
- **Dependencias:** 0.3, 0.1. **DoD:** un fallo no queda sin salida; el envío sigue su ciclo.

#### 1.2 — Tripulación chofer+ayudante en carga; un corporativo por camión  ·  (R3, D6)
- **Estado:** tripulación y carga por bulto escaneado existen; **dedicación de camión a un cliente FALTA**.
- **Alcance:** `fleet`/`planning`: **viaje/camión dedicado a un cliente** (restricción dura de planificación: no
  se le asignan otros pedidos/clientes); la carga/descarga la ejecuta **un usuario responsable + sus ayudantes**
  (rol ayudante ya existe). Necesita identidad de cliente estable (mínimo acá; completo en OLA 4).
- **Dependencias:** identidad mínima de cliente. **DoD:** un camión se marca dedicado a un corporativo; el
  planificador no le mezcla otros pedidos; un responsable + ayudantes cargan y queda registrado.

#### 1.3 — Reprogramación y saltos en la operación de cliente final
- Puesta en operación real de 0.3 + 0.4 en el flujo cliente-final (app chofer, avisos al cliente). **DoD:** el
  reparto a domicilio opera con reprogramación por turno/hora y saltos, con notificación al cliente.

---

### OLA 2 — Cliente final: tercerizado / DPN (Q2–Q3)

Cierra el cliente final por el camino tercerizado, con lo que define D2 y D5-arrival.

#### 2.1 — POD del tercerizado desde la app (usuario transportadora) con hora  ·  (R5, D2)
- **Estado:** **FALTA.** `CarrierTrip.close()` cierra sin evidencia; nadie reacciona a `carrier_trip_closed`.
- **Alcance:** app con **usuario "transportadora"** donde el tercerizado **sube la foto de entrega** y **elige la
  hora de entrega o usa la actual**; comando que asocia la prueba al envío del viaje; evento
  `carrier_shipment_delivered` → `tracking` cierra el envío con evidencia del tercero y la hora elegida;
  `notifications` avisa al cliente; se comunica a la app.
- **Dependencias:** usa el modelo de evidencia (0.2 lo reencuadra a foto); 0.1 si la entrega es parcial.
- **Riesgos:** gestión de credenciales/alcance del usuario transportadora (no ve más que sus viajes).
- **DoD:** un tercerizado cierra su entrega con **foto + hora** desde la app; el cliente ve la evidencia; el
  viaje ya no cierra a ciegas.

#### 2.2 — Coordinación de llegada: "llegó a tu ciudad, el proveedor te contactará"  ·  (R5)
- **Estado:** **FALTA.** Sin estado ni notificación de llegada tercerizada.
- **Alcance:** `tracking`: estado **"en destino / en coordinación"** al llegar el tramo tercerizado a la ciudad;
  `notifications`: `MessageType` nuevo con el contacto del proveedor. Usa multi-tramo (EXISTE) para el hito.
- **Dependencias:** 2.1. **DoD:** al llegar, el cliente recibe el aviso de coordinación y el estado lo refleja.

#### 2.3 — Turnos/municipios de transportadora en la operación  ·  (D1)
- Pone en operación los turnos de transportadora (0.3) para programar handoffs y ventanas del tercero por
  municipio. **DoD:** el tercerizado opera dentro de sus turnos/municipios configurados.

---

### OLA 3 — WMS propio + picking + TMS (track transversal, Q2–Q4)  ·  (R7, R10, D4)

Decisión D4: **construir WMS propio que reemplace a Lisa/SAP**, no integrarse. Corre en paralelo; alimenta
picking (OLA 4) pero no lo bloquea del todo.

#### 3.1 — Maestro de ubicaciones de almacén (WMS propio)
- **Estado:** solo estante por recepción (`execution_node_reception_unit_locations`); sin maestro de
  ubicaciones. Lisa/SAP NO integrados (y por D4 **no** se integrarán).
- **Alcance:** nuevo contexto/package **`warehouse`** (WMS): maestro de **ubicaciones** (zona/pasillo/estante/bin)
  por nodo, asignación de producto→ubicación, inventario por ubicación. Es el reemplazo propio de Lisa.
- **Dependencias:** ninguna. **Habilita:** 3.2, 3.3. **DoD:** cada nodo tiene ubicaciones consultables y
  producto ubicado sin depender de terceros.

#### 3.2 — Picking worklist (qué recoger y de dónde)
- **Estado:** **PARCIAL** (escaneo de preparación en desuso; sin worklist).
- **Alcance:** `warehouse`/`execution`: **lista de picking** por pedido/ola (qué SKUs/bultos, de qué ubicación),
  confirmación por escaneo y cierre del picking al completar; reusa estado por bulto (0.1).
- **Dependencias:** 0.1, 3.1. **DoD:** el preparador recibe worklist con ubicaciones, escanea y el picking se
  cierra al completar.

#### 3.3 — Escaneo de código de barras de producto
- **Estado:** **PARCIAL** (se escanea etiqueta de bulto, no código de barras de producto).
- **Alcance:** `labels`/`warehouse`: lectura del **código de barras de producto** (GTIN/EAN/SKU) en
  picking/recepción, mapeado a SKU, además de la etiqueta de bulto.
- **Dependencias:** 3.2. **DoD:** picking valida por código de barras de producto, no solo por etiqueta de bulto.

#### 3.4 — TMS / tracks de transporte
- **Estado:** rutas/viajes/carriers/telemetría existen; "TMS" como gestión formal, no.
- **Alcance:** vista unificada de **gestión de transporte** (propio + tercero) con tracks y costos; consolida lo
  existente sin reconstruir. Cruza con `docs/roadmap-estructura-escalabilidad.md`.
- **Dependencias:** OLA 2. **DoD:** gestión de transporte unificada con tracks y costos.

---

### OLA 4 — Mayorista / Corporativo B2B (Q3–Q4)  ·  (R4, R8, D3)

"Mayorista y corporativo son similares": un mismo **cliente B2B**. La "empresa" que recibe carga es un cliente
B2B más (D3); lo distinto es la modalidad de transporte y la escala de la parcialidad.

#### 4.1 — Cliente B2B (mayorista/corporativo/empresa)
- **Estado:** **FALTA** (no hay tipo de cliente; `FulfillmentMode` es propiedad del producto).
- **Alcance:** concepto de **cliente B2B** (cuenta) con sus condiciones; el pedido lo referencia; soporta la
  **dedicación de camión** (1.2). Coordina con `docs/roadmap-ecommerce-b2b-b2c-c2c.md`.
- **Dependencias:** identidad de cliente de 1.2. **DoD:** existe el cliente B2B con pedidos y dedicación.

#### 4.2 — Modalidad de transporte elegible (su camión / nosotros / tercerizamos)  ·  (R8, D3)
- **Estado:** **PARCIAL** (propio/tercerizado interno; "cliente manda su camión" FALTA).
- **Alcance:** `shipments`: **modalidad por pedido/cliente** — (a) **cliente retira con su propio camión** (el
  pedido se cierra al cargar en su vehículo, con prueba firmada/foto del cliente, no del chofer), (b) **flota
  propia**, (c) **tercerizado** (OLA 2). 
- **Dependencias:** 4.1, OLA 2. **DoD:** un pedido B2B elige su modalidad y el flujo se adapta.

#### 4.3 — Picking + entrega parcial a escala (80 de 100)  ·  (R4, R7, D3)
- **Estado:** cimientos listos (0.1 parcial, 3.2 picking).
- **Alcance:** picking + parciales en flujo mayorista (volúmenes grandes, varias entregas por pedido) con el
  **ejemplo guía 100→80+20**; saldo "x de n" por cliente.
- **Dependencias:** 0.1, 3.2. **DoD:** un pedido mayorista se prepara por picking y se entrega en partes con
  saldo visible.

#### 4.4 — Recojo en almacén: escanear → cierra picking + saldo pendiente  ·  (R7)
- **Estado:** recojo-escanear→cierra **EXISTE** (mostrador); el saldo por bulto llega con 0.1.
- **Alcance:** extender a mayorista: escanear marca entregado y al completar cierra el picking; lo no entregado
  queda pendiente del cliente.
- **Dependencias:** 0.1, 3.2. **DoD:** en recojo mayorista, escanear cierra lo entregado y deja saldo registrado.

#### 4.5 — "Pendiente de entregas de x o n" (saldo/backorder por cliente)
- **Estado:** **FALTA.**
- **Alcance:** vista y reportes de **saldo pendiente por cliente/mayorista** ("x de n") con el ciclo de
  re-entrega del saldo (reusa 0.1). **DoD:** el cliente/oficina ve entregado vs faltante por pedido y SKU.

---

### OLA 5 — Servicio técnico amplio + valorización de devoluciones (Q4)  ·  (R9, D5)

"Pensar en grande": no es entregar una caja; cubre instalación, entrega, despacho, reparaciones y devoluciones,
con valorización fraccional para liquidaciones de bodega.

#### 5.1 — Orden de servicio y agenda técnica
- **Estado:** **FALTA** (no existe nada técnico).
- **Alcance:** nuevo bounded context **`service`** con **orden de servicio** (instalación / entrega / despacho /
  reparación), agenda de técnico, estados propios (agendado / en sitio / resuelto / reprogramado), evidencia
  (foto, checklist técnico), reprogramación (reusa 0.3). Puede nacer de un pedido (instalar lo entregado) o
  independiente.
- **Dependencias:** OLA 0 (reprogramación, evidencia-foto), identidad de cliente (OLA 4).
- **DoD:** se agenda y ejecuta una visita técnica con evidencia y estados, separada de la entrega.

#### 5.2 — Devoluciones y reparaciones con valorización fraccional para liquidación de bodega  ·  (D5)
- **Estado:** **FALTA.** Hay devolución parcial en tracking (returns), pero no un modelo de **condición/valor**
  del activo devuelto/reparado ni su impacto en bodega.
- **Alcance:** `service`/`warehouse`: modelar la **condición y el valor** de un ítem devuelto o reparado (ej.:
  teléfono reparado/devuelto = **0.5**), su **reingreso a stock con valor ajustado**, y la **liquidación de
  bodega** que lo consume. Catálogo de factores de valorización configurable.
- **Dependencias:** 5.1, WMS (OLA 3) para el reingreso a ubicación.
- **DoD:** un ítem devuelto/reparado se valoriza (p. ej. 0.5), reingresa a bodega con ese valor y aparece en la
  liquidación.

---

### OLA 6 — OMS: ingreso de pedidos (transversal, Q1 en paralelo)

#### 6.1 — Completar el ingreso de pedidos (independencia de SAP)  ·  (D4)
- **Estado:** **PARCIAL.** Checkout→`order_paid`→shipment productivo; el `sap-connector` importa pedidos a DTOs
  pero **no los persiste** (`ImportSapOrdersHandler.php`, `ImportSapOrdersJob.php` solo loguea el conteo).
- **Alcance:** consolidar el **OMS propio** como fuente de pedidos (el número legible ya llega por
  `order_reference` externo del servicio). Si durante la transición se sigue leyendo SAP, cerrar el circuito
  importado→`ReceiveShipment` (idempotente); la dirección estratégica (D4) es **no depender de SAP**.
- **Dependencias:** ninguna. **DoD:** los pedidos entran y crean envíos reales por la vía propia; la lectura de
  SAP, si se mantiene, es transicional y no una dependencia.

---

## 6. Secuencia y camino crítico

- **Pieza más apalancada:** **OLA 0.1 (entrega parcial por bulto)**. Sin ella no hay picking mayorista, saldo
  "x de n" (R7) ni el caso 100→80+20 (D3). Es el primer entregable.
- **OLA 3 (WMS propio)** es ahora un **build grande** (ya no una integración): arrancar el maestro de
  ubicaciones (3.1) temprano porque bloquea el picking por ubicación (3.2/4.3).
- **OLA 5 (servicio técnico + valorización)** es el alcance más amplio y nuevo; depende de OLA 0, OLA 3 (reingreso
  a bodega) y OLA 4 (cliente). Va al final pero conviene bocetar su dominio en paralelo.
- **OLA 2 (tercerizado)** cierra cuando 0.1/0.2 están; el usuario "transportadora" y la hora de entrega (D2) son
  autocontenidos.
- **OLA 6 (OMS)** es independiente y de alto valor: puede ir ya, en paralelo con OLA 0.

---

## 7. Decisiones tomadas (2026-11-21)

- **D1 — Turnos:** **configurables** (nombre + horarios) **por municipio**, tanto para entregas como para
  **transportadoras**. → OLA 0.3 / OLA 2.3.
- **D2 — Prueba del tercerizado:** la sube el **tercerizado desde la app con usuario "transportadora"**; elige la
  **hora de entrega** o usa la actual; se comunica a la app. → OLA 2.1.
- **D3 — "Consolidación multi-empresa":** la empresa es **un cliente B2B más**; difiere en la **modalidad de
  transporte** (nosotros/ella manda camión) y exige **entrega parcial** (100→80+20). NO es un TMS multi-tenant. →
  OLA 0.1, OLA 4.
- **D4 — Lisa/SAP:** **no** usarlos ni depender de ellos; **construir un WMS propio de reemplazo**. → OLA 3 (y
  refuerza OLA 6).
- **D5 — Servicio técnico:** **amplio** — instalación, entrega, despacho, reparaciones, devoluciones; con
  **valorización fraccional (0.5)** de reparados/devueltos para **liquidaciones de bodega**. "Pensar en grande". →
  OLA 5.
- **D6 — Un corporativo por camión:** **regla dura** (costos); un camión dedicado a un cliente; carga/descarga
  **un usuario responsable + sus ayudantes**. → OLA 1.2.
- **Firma:** **switch de configuración global** on/off que aplica a todos los pedidos y a la app; la foto es la
  prueba. → OLA 0.2.

### Decisiones aún por afinar (menores, no bloquean el arranque)
- Catálogo exacto de turnos por municipio (nombres/horarios) — insumo de negocio para 0.3.
- Factores de valorización de devoluciones (qué categorías valen 0.5, 0.3, etc.) — insumo para 5.2.
- Alcance del usuario "transportadora" (qué ve/hace en la app) — detalle de 2.1.

---

## 8. Glosario

- **Bulto / unidad:** `shipment_unit`, la pieza física escaneable (N de M). El producto es SKU + nombre.
- **POD:** prueba de entrega; la prueba es **foto**; la firma es un switch de configuración (R6).
- **Handoff:** escaneo propio al dejar la carga en el almacén del tercero → "entregado a la transportadora".
- **Usuario transportadora:** rol de la app para el tercerizado; sube foto + hora de entrega (D2).
- **Tramo (leg):** segmento del itinerario hub-and-spoke; propio o tercerizado.
- **Entrega parcial:** entregar parte de los bultos dejando el saldo pendiente y re-entregable (100→80+20).
- **Turno:** franja horaria **configurable por municipio** para entrega y transportadora (D1).
- **WMS propio:** reemplazo de Lisa/SAP para ubicación de productos (D4).
- **Valorización fraccional:** valor ajustado (p. ej. 0.5) de un ítem reparado/devuelto para liquidar bodega (D5).

---

*Plan consolidado con las decisiones del dueño (2026-11-21). No implica trabajo desplegado. Se actualiza a medida
que las olas avanzan y los insumos menores (turnos, factores de valorización) se definan.*
