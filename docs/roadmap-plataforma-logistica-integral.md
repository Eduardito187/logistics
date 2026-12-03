# Roadmap consolidado — Plataforma logística integral Dismac (visión 2026-12)

> **Escrito para:** el dueño del proyecto y el equipo (artefacto de decisión y planificación).
> **Estado:** este documento NO ejecuta nada; consolida la visión acordada tras las reuniones y la
> traduce a un plan por olas, marcando cada tema **EXISTE / PARCIAL / FALTA** contra el código real.

## 1. Contexto y método

Tras varias reuniones se decidió que la plataforma debe cubrir, como mínimo: los **6 puntos de control de
entrega** del diagrama "Necesidad de puntos de control en operaciones logísticas", la lista de **NECESIDADES**
operativas, y una apuesta ambiciosa de **WMS robusto** (ingreso/control de stock por escaneo del código de
barras de fábrica) con un **gemelo 3D del almacén** que indique la **ubicación exacta** de cada producto.

**Método (igual que los roadmaps previos):** 4 agentes mapearon el estado real del código (archivo:línea)
antes de escribir. Este doc marca cada tema EXISTE/PARCIAL/FALTA y **referencia** los roadmaps existentes sin
duplicarlos:
- `docs/roadmap-modelo-operativo-fulfillment.md` — olas 0-6, YA IMPLEMENTADAS (ver memoria interna). Cliente
  final → mayorista → servicio técnico, tercerizado/DPN, WMS base, B2B, valorización, OMS/SAP.
- `docs/roadmap-ecommerce-b2b-b2c-c2c.md`, `docs/roadmap-estructura-escalabilidad.md`,
  `docs/roadmap-alta-disponibilidad-escala.md`, `docs/marketplace-dropship-roadmap.md` (ADR 017).

**Importante:** una parte grande de esta visión **YA está construida**. Este roadmap se centra en los
**frentes nuevos** y en **cerrar huecos**; lo existente se marca para no reconstruirlo.

---

## 2. Mapa de estado actual (resumen ejecutivo)

**Cimientos robustos que YA existen** (no reconstruir):

| Capacidad | Estado | Dónde |
|---|---|---|
| Monolito modular DDD/CQRS + outbox transaccional + UUID v7 | EXISTE | `packages/logistics/*`, ADR 002/008 |
| Última milla flota propia (POD foto/firma, parcial por bulto) | EXISTE | `execution` |
| Multi-tramo hub-and-spoke (propio/tercerizado) + corredores | EXISTE | `shipments` (ShipmentItinerary/ShipmentLeg), `network` (CorridorType) |
| Transportistas tercerizados + viajes + tarifas por corredor | EXISTE | `carriers` (Tariff, CarrierTrip) |
| Modalidad de transporte por pedido (propia/tercero/cliente-retira) | EXISTE | `shipments` TransportMode (OLA 4.2) |
| Promesa de entrega + cupos por municipio + calendario de despacho | EXISTE | `promise`, `capacity` |
| Ventanas horarias + turnos configurables por municipio | EXISTE | `capacity` ServiceShift/ShiftCatalog |
| GPS en vivo de la flota + viajes + geocercas + alertas + ETAs | EXISTE | `telemetry` (LiveFleetMap) |
| Optimización de ruta (OSRM/VROOM/VRP Clarke-Wright) | EXISTE | `planning` (RoutingBackend) |
| Optimización de carga por kg + m3 (bin-packing acumulativo) | EXISTE | `planning` PackingBin; flota con Capacity kg+m3 |
| WMS: maestro de ubicaciones zona/pasillo/estante/bin + inventario por ubicación | EXISTE | `warehouse` (OLA 3.1) |
| barcode de producto → SKU + picking por escaneo + reserva/pick | EXISTE | `warehouse` ProductBarcode/ResolveBarcode; `execution` PickTask/ConfirmPick |
| Inventario con dueño (propio/consignación) + ATP + ledger | EXISTE | `inventory` StockLot + Ownership (ADR 017) |
| Recepción de proveedores marketplace (ASN + GoodsReceipt + QC) → stock | EXISTE | `inbound` → `inventory` |
| Picking mayorista/corporativo/dropship/sellers + saldo "x de n" | EXISTE | olas 3.2/4.3/4.4/4.5 |
| Servicio técnico (orden, agenda, evidencia) + valorización de devoluciones | EXISTE | `service`, `warehouse` (OLA 5) |
| Notificaciones multicanal (FCM/Telegram/Email/SMS) por outbox, cascada configurable | EXISTE | `notifications` |
| Cockpits/KPIs: Control Tower, Analytics, Reports (CSV), Transport Mgmt, Fleet cost, Last-mile, Settlements | EXISTE | `app/Filament`, cockpits por contexto |
| Catálogo: SKU, categorías, variantes, medidas físicas (peso/L×A×H), medios | EXISTE | `commerce/catalog` |

**Frentes NUEVOS o con hueco (lo que este roadmap ataca):** compras/importaciones a proveedor, depósito
transitorio aduanero, productos calientes (ABC), GTIN/EAN en catálogo, cobro en destino (COD), entrega express
(SLA), abastecimiento/reposición como entidad, zonas como eje, WhatsApp + mensajería interna, reportería
formal + catálogo de KPIs, ingreso de stock por escaneo de fábrica, reconciliación inventory↔warehouse, y el
**gemelo 3D del almacén**.

---

## 3. Los 6 puntos de control de entrega (del diagrama) → estado

El sistema debe modelar y controlar estas 6 casuísticas. Mapeo contra lo que hay:

1. **Almacén → transporte (camión/auto/moto) → cliente final.** **EXISTE.** Última milla flota propia; el tipo
   de vehículo (moto/auto/camión) se modela por `VehicleClass`/Capacity en `fleet`.
2. **Almacén → transporte → tiendas Dismac → cliente final.** **PARCIAL.** Multi-tramo cubre CD→Tienda
   (`CorridorType::CdToStore`) y el recojo/entrega desde mostrador existe; falta atar "entrega a sucursal para
   que la sucursal entregue al cliente" como flujo con su control de estado por tramo (hoy es itinerario +
   store-drop). Ver F7.
3. **Tiendas Dismac → transporte → cliente final.** **EXISTE (parcial).** Despacho desde tienda + corredor
   StoreToClient vía itinerario; refinar visibilidad por tramo.
4. **Almacén → transportadora (interdepartamental/estatal) → almacenes regionales → transporte → cliente.**
   **EXISTE (núcleo).** Multi-tramo + `NodeType::CarrierHub`/almacén regional + tercerizado (OLA 2). Afinar
   "almacén secundario/regional" como nodo con su recepción.
5. **Almacén → transporte → agencia de terceros (interdept) → transporte/cliente.** **PARCIAL.** El tercerizado
   (OLA 2, `carrier_trip` + handoff + POD del tercero) cubre el grueso; "agencia" ≈ carrier hub. Falta el caso
   "la agencia entrega directo al cliente" como variante explícita (hoy se modela como tramo third_party).
6. **Recojo desde MÚLTIPLES comercios → consolida en almacén y/o entrega a cliente.** **FALTA (mayormente).**
   No existe un flujo de **pickup multi-origen** (una ruta que recoge en N comercios) ni la **consolidación**
   en almacén como paso. Es el hueco más claro de los 6. Ver F7/OLA E.

**DoD de la sección (lo que pide el dueño):** las 6 casuísticas deben poder **configurarse, coordinarse y
controlarse** con puntos de control por tramo. Las casuísticas 1/3/4 están; 2/5 se refinan; **la 6 se construye**.

---

## 4. NECESIDADES (lista del dueño) → EXISTE / PARCIAL / FALTA

| Necesidad | Estado | Nota |
|---|---|---|
| Registro de flotas propias y tercerizadas | EXISTE | `fleet` (propia) + `carriers` (tercero) |
| Capacidad de carga m3 | EXISTE | `fleet` Capacity (kg + m3) |
| Tarifas por tipo de transporte | EXISTE | `carriers` Tariff (corredor + clase de vehículo) |
| Optimización de rutas | EXISTE | `planning` OSRM/VROOM/VRP |
| Optimización de carga | PARCIAL | bin-packing kg/m3 acumulativo; falta packing volumétrico 3D (F11) |
| Ventanas horarias y/o zonas | PARCIAL | ventanas/turnos por **municipio** OK; **zona** como eje → F7 |
| Monitoreo GPS en tiempo real de la flota | EXISTE | `telemetry` LiveFleetMap |
| Cobro en destino | **FALTA** | F5 (COD de punta a punta) |
| Entrega de mercadería (modalidades) | EXISTE | TransportMode (propia/tercero/cliente-retira) |
| Entrega Express | **FALTA** | F6 (nivel de servicio + SLA) |
| Pedidos con mercadería propia o externa | EXISTE | Ownership (owned/FBD/dropship), marketplace |
| Abastecimiento a sucursales locales | PARCIAL | corredores CD→Tienda/Tienda→Tienda; falta "orden de reposición" (F7) |
| Abastecimiento interdepartamental | EXISTE (parcial) | multi-tramo CD→CD; refinar nodo regional |
| Comunicación interna + externa (WhatsApp/SMS) | PARCIAL | SMS/Telegram/Email/FCM OK; **WhatsApp y mensajería interna FALTAN** (F8) |
| Reportes, indicadores, KPIs | PARCIAL | cockpits + export CSV; falta reportería formal + catálogo de KPIs (F9) |

---

## 5. Frentes nuevos (detalle de alcance)

Cada frente lista: objetivo, estado, alcance, dependencias, DoD. Todo respeta las reglas del repo (DDD/CQRS,
Domain PHP puro, outbox, migraciones aditivas e idempotentes, UUID v7, admin en inglés, producto nombre+SKU,
error RFC 7807, sin UUID visible en admin).

### F1 — Compras / Importaciones (nuevo contexto `procurement`)
- **Estado:** FALTA. No hay `Supplier` ni `PurchaseOrder`. `inbound` solo modela sellers (FBD) y **rechaza
  stock propio**; `sap-connector` importa pedidos de venta y traspasos, no compras.
- **Alcance:** contexto nuevo **`procurement`**: agregado `Supplier` (proveedor: razón social, NIT, país,
  moneda, incoterm por defecto, contacto), `PurchaseOrder` (nota de compra: proveedor, líneas SKU×cantidad×
  costo, moneda, incoterm, estado borrador→aprobada→recibida parcial/total→cerrada), y **recepción contra PO**.
  Generalizar `inbound.GoodsReceipt` (o un flujo paralelo) para aceptar recepción de **stock propio**
  (`Ownership::owned`) contra una PO, reusando el puente `GoodsReceived→ReceiveStock` (que ya soporta owned).
- **Dependencias:** catálogo (F4 para SKU/GTIN). **DoD:** se emite una nota de compra a un proveedor, se recibe
  (total o parcial) contra ella, y el stock propio ingresa a `inventory` con trazabilidad (proveedor, nº PO).

### F2 — Depósito transitorio aduanero (ley Bolivia)
- **Estado:** FALTA total.
- **Alcance:** modelar el **régimen aduanero** de una importación: nuevo `NodeType::BondedWarehouse` (depósito
  transitorio) en `network`; estado de `StockLot`/recepción **"en depósito transitorio / no disponible hasta
  nacionalizar"** (hoy el lote entra directo a `available`); **plazos** del régimen transitorio con alertas de
  vencimiento; **documentos** (DUI/póliza/manifiesto) adjuntos; evento de **nacionalización** que libera el
  stock a disponible. Integra con F1 (la importación llega al depósito transitorio antes de nacionalizar).
- **Dependencias:** F1. **DoD:** una importación queda "retenida" en depósito transitorio con su plazo y
  documentos; al nacionalizar, su stock pasa a disponible y es despachable; vencer el plazo alerta.

### F3 — Productos calientes / clasificación ABC / velocity
- **Estado:** FALTA. Ni flag de prioridad en catálogo ni métrica de rotación.
- **Alcance:** atributo de **prioridad/rotación** en `catalog/Product` (manual: hot/normal) y/o métrica
  **velocity (ABC)** derivada en `inventory` (ventas/salidas por período). Usar la clasificación para priorizar
  **recepción**, **slotting** (ubicar lo caliente cerca de salida, F11) y **reposición**.
- **Dependencias:** F4, F11 (para slotting). **DoD:** un producto se marca/clasifica como caliente y eso influye
  en su ubicación sugerida y en los tableros de reposición.

### F4 — Catálogo: GTIN/EAN + proveedor
- **Estado:** PARCIAL. SKU/categorías/variantes/medidas físicas EXISTEN; **GTIN/EAN no es atributo del catálogo**
  (hoy el barcode→SKU se infiere en `warehouse`/`execution`); sin referencia a proveedor.
- **Alcance:** agregar **GTIN/EAN** (uno o varios: caja/unidad) a `Product`/`ProductVariant` como atributo de
  primera clase, y **referencia a proveedor** (F1). Sincronizar con `warehouse_product_barcodes` (el mapeo de
  escaneo) para que el código de fábrica del catálogo sea la fuente de verdad del escaneo.
- **Dependencias:** ninguna dura. **DoD:** un producto del catálogo lleva su(s) código(s) de barras de fábrica
  y su proveedor; el escaneo en recepción/picking resuelve contra ese dato.

### F5 — Cobro en destino (COD)
- **Estado:** FALTA total.
- **Alcance:** **monto a cobrar + moneda** en el envío/entrega (heredable del pedido o la cuenta); **captura del
  cobro en el POD** (`execution` ProofOfDelivery/DeliveryEvidence gana **medio de pago** + monto cobrado +
  moneda), con **múltiples medios** (efectivo / QR / transferencia / tarjeta); evento `payment_collected` al
  outbox; **rendición por AMBAS vías (decidido):** por `settlement` (reusa la liquidación del transportista)
  **y** por un **módulo de tesorería/caja** aparte — configurable, no excluyente. Reglas por modalidad (propia
  vs tercerizada).
- **Dependencias:** ninguna dura. **DoD:** un pedido COD se entrega registrando el cobro (monto/medio) en el
  POD, y se puede conciliar la caja del chofer/transportista por jornada.

### F6 — Entrega express / nivel de servicio (SLA)
- **Estado:** FALTA.
- **Alcance:** **nivel de servicio por pedido** (`standard | express | same_day`) con su **SLA** (tiempo
  objetivo); efecto en **promise** (priorización de cupo/slot) y en **planning** (prioridad de secuenciación o
  nueva `PlanStrategy`). Indicadores de cumplimiento de SLA (F9).
- **Dependencias:** promise/planning (existen). **DoD:** un pedido express se prioriza en la promesa y en la
  ruta; se mide el cumplimiento del SLA.

### F7 — Abastecimiento/reposición como entidad + zonas + casuística 6
- **Estado:** PARCIAL. Corredores (CD→Tienda, Tienda→Tienda, Tienda→CD) y multi-tramo existen; zona como
  polígono existe en `coverage` pero no gobierna cupos; la casuística 6 (recojo multi-comercio) FALTA.
- **Alcance:**
  - **Orden de abastecimiento/reposición** como entidad de primera clase (hoy es un modo derivado + traspaso
    SAP): origen/destino (almacén↔sucursal, sucursal↔sucursal), líneas, estado, y su ejecución por el
    itinerario multi-tramo ya existente.
  - **Zona como eje de cupos/ventanas (DECIDIDO):** elevar `coverage.Zone` a scope de `capacity` junto al
    municipio — el motor de cupos/calendario/ventanas opera por municipio **y** por zona (polígono).
  - **Casuística 6 — recojo multi-origen + consolidación:** una ruta que **recoge en N comercios**, consolida
    en almacén (o entrega directo). Nuevo flujo de **pickup** (N orígenes → 1 ruta → consolidación/entrega),
    reusando telemetry/ruteo.
- **Dependencias:** multi-tramo (existe). **DoD:** se emite una orden de reposición y se ejecuta por ruta; una
  ruta de recojo consolida varios comercios en almacén o entrega al cliente.

### F8 — Comunicación: WhatsApp + mensajería interna
- **Estado:** PARCIAL. WhatsApp se quitó por costo (reactivable); mensajería interna staff↔staff FALTA.
- **Alcance (decidido — multicanal como hoy):** (a) **WhatsApp** como un `Channel` más, siguiendo el patrón
  multicanal actual (enum + `WhatsAppChannelSender` + registro en `RoutingChannelSender`/provider + cascada/
  seeder/admin), con el **proveedor pluggable** (self-host / API) para no atarse a uno — la plataforma ya
  maneja Telegram/SMS/Email/FCM así; (b) **mensajería interna** entre operadores (hilo/bandeja/no-leídos por
  usuario operativo) sobre la infra Soketi ya existente, reusando el patrón de la bandeja del cliente.
- **Dependencias:** ninguna dura. **DoD:** un aviso al cliente puede salir por WhatsApp; los operadores tienen
  una bandeja interna con no-leídos y tiempo real.

### F9 — Reportería formal + catálogo de KPIs
- **Estado:** PARCIAL. Muchos cockpits + export CSV; sin módulo parametrizable ni catálogo único de KPIs.
- **Alcance:** módulo de **reportes parametrizable** (filtros, PDF/XLSX, programación y envío por correo más
  allá del digest diario) reusando `ReportBuilder`/`cockpit_daily_summary`/snapshots; y un **catálogo de KPIs**
  con definiciones y **metas** versionadas (cumplimiento SLA, % entregas a tiempo, costo por km, efectividad,
  ocupación de flota, rotación de stock).
- **Dependencias:** F6 (SLA), F3 (rotación). **DoD:** un usuario arma/programa un reporte con filtros y formato;
  los KPIs tienen definición y meta, y se ven contra el real.

### F10 — WMS robusto: ingreso por escaneo de fábrica + reconciliación de stock
- **Estado:** PARCIAL. Picking por escaneo de producto EXISTE; **ingreso de stock por escaneo FALTA**; hay
  **doble fuente** (`inventory` con dueño/ATP vs `warehouse` físico por ubicación) sin reconciliación.
- **Alcance:**
  - **Put-away por escaneo del código de fábrica:** comando `warehouse` que, al escanear el EAN, resuelve
    `ResolveBarcode→SKU` y **ubica** la cantidad en una ubicación (sugerida por slotting, F11), descontando/
    cuadrando contra la recepción (F1). Mismo rigor que el picking.
  - **Reconciliación `inventory`↔`warehouse`:** definir la relación entre el lote con dueño/ATP (`inventory`)
    y el stock físico por ubicación (`warehouse`): al recibir, ubicar; al pickear, descontar ambos; conteos
    cíclicos que concilien físico vs lógico.
- **Dependencias:** F1, F4, F11 (slotting). **DoD:** recibir mercadería = escanear su código de fábrica y
  ubicarla; el stock físico por ubicación cuadra con el lógico (dueño/ATP); conteo cíclico detecta diferencias.

### F11 — Gemelo 3D del almacén + ubicación exacta + slotting (la pieza estrella)
- **Estado:** PARCIAL. La **ubicación exacta textual YA existe** (`GetLocationsForSku` + `LocationPath.label()`
  → "A · 01 · 03 · B"). FALTA la **capa espacial** (coordenadas), el **visor 3D** y el **slotting**.
- **Alcance, POR FASES (ambicioso, de lo útil-ya a lo vistoso):**
  - **11.1 — Modelo espacial:** agregar a `warehouse_locations` **coordenadas (x,y,z)** + **dimensiones del
    bin** + geometría del nodo (layout del almacén configurable y mapeable, como pide el dueño). Aditivo.
  - **11.2 — Ubicación exacta "dónde está":** endpoint/pantalla que, dado un SKU o un escaneo, responde la
    ubicación y la **resalta** (texto + mini-mapa 2D del pasillo). Reusa lo textual que ya existe.
  - **11.3 — Slotting:** reglas de **asignación óptima de bin** (producto caliente cerca de salida —F3—, por
    tamaño/peso/rotación), que alimentan el put-away (F10) y el picking.
  - **11.4 — Visor 3D (en el ADMIN, decidido):** gemelo 3D del almacén (Three.js/WebGL **en el admin Filament**,
    por fluidez) que pinta las ubicaciones desde las coordenadas (11.1) y **marca el bin** de un producto
    buscado. Cliente-side; el backend sirve el layout + inventario por ubicación (ya existe). Geometría por
    **coordenadas de bin** configurables/mapeables (no CAD pesado), para mantenerlo liviano y fluido.
  - **11.5 — Packing COMBINADO (decidido):** por capas — heurística **kg/m3** (hoy en `PackingBin`) como base
    siempre disponible **+** packing **volumétrico geométrico** (dimensiones de bulto / apilado, con las medidas
    L×A×H que el catálogo ya tiene) como refinamiento; degrada a la heurística si faltan dimensiones. Cierra
    "optimización de carga".
- **Dependencias:** warehouse (existe), F3 (caliente), F4 (dimensiones del producto ya están en catálogo).
  **DoD por fase:** 11.1 cada ubicación tiene coordenadas; 11.2 el sistema dice y resalta dónde está un
  producto; 11.3 el put-away sugiere el mejor bin; 11.4 se ve el almacén en 3D con el producto marcado; 11.5 la
  carga del camión se arma por volumen real.

### Transversales / operativos (menores)
- **Rotación FIFO/FEFO (confirmado):** reglas de salida de stock por orden de ingreso (FIFO) y por vencimiento
  más próximo (FEFO) en el picking/put-away. `inventory` ya lleva `receivedAt` por lote (base FIFO lista);
  **falta agregar fecha de vencimiento al lote** para FEFO. Se integra en OLA I/II (datos maestros + entrada).
- **Logo + manual de usuario + branding**: entregables de diseño/documentación (no de dominio).

---

## 6. Roadmap por olas (secuencia por dependencia y valor)

Cada ola = frente(s) coherentes; se construyen con olas de agentes por package disjunto (skill
`agent-backlog-waves`), el coordinador integra lo compartido, y el dueño corre la suite. Todo aditivo.

- **OLA I — Datos maestros (cimiento):** F4 (GTIN/EAN + proveedor en catálogo) · F3 (flag producto caliente /
  ABC) · FIFO/FEFO base. *Habilita todo lo demás; bajo riesgo.*
- **OLA II — Entrada de mercadería:** F1 (procurement: Supplier + PurchaseOrder + recepción de stock propio) ·
  F10.1 (put-away por escaneo del código de fábrica) · F10.2 (reconciliación inventory↔warehouse, conteo
  cíclico).
- **OLA III — Aduana:** F2 (depósito transitorio aduanero: NodeType bonded, estado "no disponible hasta
  nacionalizar", plazos, documentos, evento de nacionalización). *Depende de F1.*
- **OLA IV — Comercial/entrega:** F5 (cobro en destino COD) · F6 (express/SLA) · F7 (orden de abastecimiento/
  reposición de primera clase + casuística 6 recojo multi-comercio + consolidación).
- **OLA V — Visibilidad y comunicación:** F8 (WhatsApp + mensajería interna staff) · F9 (reportería
  parametrizable + catálogo de KPIs con metas, incl. SLA de F6 y rotación de F3).
- **OLA VI — Almacén 3D (estrella, por fases):** F11.1 modelo espacial → F11.2 ubicación exacta visual →
  F11.3 slotting → F11.4 visor 3D → F11.5 packing volumétrico. *La más vistosa y la de mayor trabajo frontend.*
- **OLA VII — Cierre de los 6 puntos de control:** refinar casuísticas 2 y 5 (visibilidad por tramo,
  almacén regional/agencia como nodo con recepción), y validar las 6 end-to-end con sus puntos de control.

**Camino crítico:** OLA I (datos) desbloquea F1/F10/F11; F1 desbloquea F2; F3+F4 desbloquean el slotting de F11.
Las olas IV y V son relativamente independientes y pueden solaparse.

---

## 7. Decisiones (resueltas por el dueño, 2026-12)

1. **Zona como eje de cupos/ventanas (F7): SÍ.** La **zona** (polígono en `coverage`) se **eleva a eje de
   capacidad junto al municipio** — `capacity`/`promise` deben poder gestionar cupos y ventanas tanto por
   municipio como por zona. No se elimina municipio; se suma zona como scope de primera clase.
2. **FIFO/FEFO: confirmado.** "FIFA" era **FIFO/FEFO** (rotación de stock). Entra como regla de salida en
   put-away/picking (base lista: `inventory` lleva `receivedAt` por lote; falta fecha de vencimiento para FEFO).
3. **Depósito transitorio (F2): SÍ, con documentos y plazos.** Se modelan documentos aduaneros (DUI, póliza,
   manifiesto) y **plazos legales** del régimen transitorio, con alertas de vencimiento y evento de
   nacionalización que libera el stock. (Documentos/plazos exactos se afinan con el área legal al construir la ola.)
4. **Cobro en destino (F5): soportar AMBAS.** **Múltiples medios de pago** (efectivo / QR / transferencia /
   tarjeta) y **ambas rendiciones**: por `settlement` (reusa la liquidación del transportista) **y** por un
   módulo de tesorería/caja aparte — configurable, no excluyente.
5. **Comunicación (F8): múltiples canales, como hoy.** Se agrega **WhatsApp** siguiendo el patrón multicanal
   actual (igual que Telegram/SMS/Email/FCM): enum `Channel` + `WhatsAppChannelSender` + ruteo + cascada, con
   el proveedor **pluggable** (self-host / API) para no atarse a uno. La arquitectura ya es multicanal.
6. **Gemelo 3D (F11): en el ADMIN (Filament).** El visor 3D vive en el admin (mejor y más fluido). Geometría
   por **coordenadas de bin** configurables/mapeables (no modelo CAD pesado) para mantenerlo liviano y fluido.
7. **Packing volumétrico (F11.5): COMBINADO (decisión delegada al asistente).** Enfoque por capas: heurística
   **kg/m3** como base siempre disponible (rápida) **+** packing **volumétrico geométrico** (dimensiones de
   bulto / apilado) como refinamiento donde aporta. Lo mejor de ambos, degradando a la heurística si faltan
   dimensiones.

---

## 8. Glosario y referencias

- **Punto de control de entrega:** hito verificable de un tramo (carga, handoff, llegada, POD) con su estado.
- **Depósito transitorio:** almacén aduanero donde la mercadería importada espera nacionalización.
- **Slotting:** asignación óptima de la ubicación (bin) de un producto según rotación/tamaño/peso.
- **FIFO/FEFO:** salida de stock por orden de ingreso / por vencimiento más próximo.
- Roadmaps relacionados: `roadmap-modelo-operativo-fulfillment.md` (olas 0-6, hechas),
  `roadmap-ecommerce-b2b-b2c-c2c.md`, `roadmap-estructura-escalabilidad.md`,
  `roadmap-alta-disponibilidad-escala.md`, `marketplace-dropship-roadmap.md` (ADR 017).

> **Nada de este documento está implementado ni commiteado por sí mismo: es el plan.** Las olas se ejecutan
> después, una por una, con verificación por gates (el dueño corre la suite completa).
