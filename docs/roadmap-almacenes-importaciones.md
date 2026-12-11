# Roadmap — Almacenes (WMS) e Importaciones (Comex/Aduana)

> Auditoría estricta y pesimista del 2026-12-10 sobre `packages/logistics/warehouse` (almacenes) y
> `packages/logistics/customs` + costuras con `inbound`/`procurement` (importaciones). 201 observaciones
> numeradas (`W-###` almacenes, `I-###` importaciones) con severidad P0–P3, evidencia `archivo:línea` y
> recomendación. Este documento es el plan de trabajo; cada ítem es trazable por su ID.
>
> **Severidades:** P0 = bug/riesgo de producción o vacío que invalida la meta del módulo · P1 = falta
> estructural de alto impacto · P2 = mejora importante · P3 = pulido/consistencia.

---

## 0. Veredicto ejecutivo

**Almacenes (`warehouse`):** dominio sólido en FORMA (DDD/CQRS limpio, UUID v7, outbox, gemelo 3D, slotting,
valorización), pero le falta la mayor parte del **WMS operativo real** y tiene un **agujero de concurrencia P0**
(`W-001`) que contradice la meta "procesos transaccionales simultáneos", y **no existe API de campo** para la
app (`W-054`): put-away/pick/conteo solo se operan desde el admin de oficina. Los movimientos de inventario
**no se propagan a SAP** (`W-080`).

**Importaciones (`customs`):** está construido como un **"goods receipt" renombrado a aduana**, no como un
módulo de comercio exterior. Modela la custodia física (algo entró a un depósito con un plazo y "se
nacionaliza") pero **no modela el despacho aduanero boliviano**: ni DUI, ni régimen, ni partida NANDINA, ni
liquidación de tributos (GA/IVA/ICE/IEHD), ni despachante, ni **landed cost** (`I-001`, `I-002`, `I-089`). El
costo que entra al inventario al nacionalizar está **subvaluado** (sin tributos ni flete) y **no llega a SAP**
(`I-039`, `I-083`). El flujo end-to-end procurement→customs→inbound→inventory está **desconectado** y hay
**riesgo de doble conteo de stock** (`I-040`, `I-082`).

**Prioridad transversal:** cerrar primero los **P0** de ambos (concurrencia WMS, API de campo, doble conteo de
importaciones, tributos/landed cost) antes de agregar funcionalidad nueva.

---

# PARTE A — ALMACENES (WMS)

## A.0 Estado actual (lo que SÍ existe)
Maestro de ubicaciones (`WarehouseLocation`: rack/shelf/cabinet, ruta zona/pasillo/estante/bin, geometría 3D
`BinGeometry`, código único por nodo) · inventario por ubicación (`LocationStock`: locate/adjust/reserve/
confirmPick/releaseReservation, no-negatividad, disponible = qty − reserved, ledger append-only
`warehouse_stock_movements`) · put-away por escaneo (`PutAwayScannedStock`, barcode→SKU) · conteo cíclico
(`RecordCycleCount` con historial) · mapeo de barcodes sincronizado del catálogo vía outbox · gemelo 3D
(`GetWarehouseLayout(+At)`, `AutoLayoutNodeBins`, `BuildWarehouseFromBlueprint`, heatmaps rotación/antigüedad)
· slotting (`SlottingPolicy`, `SuggestBinForPutAway`) · valorización fraccional y liquidación de bodega ·
`TransactionalCommandBus` (atomicidad cambio+outbox) · ~30 unit + 5 feature · 1 endpoint app
(`GET /app/warehouse/locations`).

## A.1 Dominio
- **W-001 | P0 BUG | Lost update en reserve/confirm/adjust (sin locking).** `EloquentLocationStockRepository::findByLocationAndSku` + `save` con `updateOrCreate`; ningún `lockForUpdate`. Dos `ReservePick` concurrentes sobre-reservan. → `SELECT … FOR UPDATE` o columna `version` con lock optimista + reintento.
- **W-002 | P1 | Reservas no identificables.** `reserve/confirmPick/releaseReservation` solo mueven el contador agregado `reserved`; sin pick-id/order-id. → tabla `PickReservation(id, location, sku, qty, pick_ref, status, expires_at)`.
- **W-003 | P1 | Sin FEFO/FIFO/lote/serie/vencimiento.** `LocationStock` es `(location, sku, qty, reserved)`. → dimensión lote/serie en agregado y ledger.
- **W-004 | P1 | Sin movimiento entre bins (relocate/transfer).** No hay comando para mover stock bin→bin ni inter-nodo. → `TransferStock` atómico de doble asiento.
- **W-005 | P1 | Capacidad del bin NO se aplica.** `BinGeometry` tiene `maxWeightKg`/`maxVolumeM3` y slotting los usa para SUGERIR, pero put-away/adjust/locate nunca validan al sumar. → invariante de capacidad.
- **W-006 | P2 | Sin reglas de mezcla de SKU/lote por bin** (un-SKU-por-bin, incompatibilidades, segregación por lote).
- **W-007 | P2 | `LocationKind` es solo presentacional** (rack/shelf/cabinet); no modela función (picking/reserva/recepción/staging/cuarentena/devoluciones).
- **W-008 | P2 | Sin cuarentena/bloqueo de inventario** (hold/quarantine/damaged); una merma se ajusta a negativo sin retención.
- **W-009 | P2 | Ajuste sin catálogo de motivos ni aprobación** (`adjust` recibe `reason` string libre). → motivo enumerado + umbral de aprobación.
- **W-010 | P2 | Conteo cíclico sin plan/ABC/recuento** (ad-hoc; sin tareas por ABC/aleatorio/excepción, conteo ciego, recuento, aprobación de varianza).
- **W-011 | P2 | El conteo auto-ubica stock con sistema=0.** `RecordCycleCountHandler` da de alta inventario si el SKU no existía → inventario fantasma por typo. → exigir SKU existente o marcar "hallazgo".
- **W-012 | P2 | Reingreso valorizado NO repone stock físico.** `RecordValuedReentryHandler` solo registra valor; nunca toca `warehouse_location_inventory`. → emitir también put-away.
- **W-013 | P2 | `WarehouseLiquidation::confirm` sin anulación/reapertura** (Open→Confirmed terminal).
- **W-014 | P3 | `ProductBarcode` sin `pack_level`** (each/inner/case); sin factor de conversión caja→unidades.
- **W-015 | P3 | `WarehouseLocation::changeKind` no emite evento** (rompe simetría cambio=evento; aceptable por ser presentacional).
- **W-016 | P3 | `Money` división entera trunca** (`multiplyByBasisPoints` con `intdiv`): sesgo de centavos; documentar.
- **W-017 | P2 | Sin kardex por SKU como query de dominio** (`GetStockMovements`).
- **W-018 | P3 | Evento de discrepancia de conteo ausente** (varianza > umbral).

## A.2 Aplicación / CQRS
- **W-019 | P1 | Comandos de pick sin referencia de orden/envío** (`(location, sku, qty)` sin pick_ref/order_id); no cierra ciclo con shipments/execution.
- **W-020 | P1 | `ReservePick` sin idempotencia** (retry duplica reserva). → clave por pick_ref.
- **W-021 | P1 | Sin expiración de reservas** (fuga permanente de disponible). → TTL + barrido.
- **W-022 | P2 | `GetPickPlanForSku` subóptimo** (ordena por "más disponible", no FEFO/cercanía/recorrido).
- **W-023 | P2 | Sin wave/batch picking ni listas de picking** (agregado `PickList/PickTask`).
- **W-024 | P2 | Sin reabastecimiento interno** (reserva→pick-face al agotarse).
- **W-025 | P2 | Sin cross-dock.**
- **W-026 | P2 | `ListPhysicalOnHandByNode` sin paginación** (limit 1000, trunca).
- **W-027 | P3 | Queries con limit/offset sin total/cursor** (offset profundo caro). → keyset.
- **W-028 | P3 | Falta query de preview de reingresos pendientes por nodo** antes de liquidar.

## A.3 Infraestructura / persistencia
- **W-029 | P1 BUG perf | `oldestStockAtByLocation` lee TODO el ledger del nodo en memoria** (heatmap antigüedad). → ventana + agregación SQL o snapshot.
- **W-030 | P1 perf | `occupancyAt`/`distinctSkusAt` reconstruyen saldo escaneando todo el ledger** (time-travel). → snapshots diarios + delta.
- **W-031 | P1 | Índices del ledger insuficientes.** Falta `(node_id, occurred_at)` y/o `(node_id, location_id, occurred_at)`.
- **W-032 | P2 | `inventoryByLocation`/`locationsForSku` sin índice ideal por `sku` solo.**
- **W-033 | P2 | `save` con `updateOrCreate` reescribe fila completa** (impide update atómico `reserved = reserved + ?`; ligado a W-001).
- **W-034 | P2 | `appendMovement` reusa `LocationStockId` como id de movimiento** (falta `StockMovementId`).
- **W-035 | P2 | Ledger sin actor** (user/device); contradice `scan-actor-from-sanctum-token`.
- **W-036 | P2 | `catalogDimensions`/`velocityClass` acoplan por nombre de tabla** (`commerce_products.canonical_sku`); frágil ante rename, sin test de contrato.
- **W-037 | P2 | `CONTENTS_CAP=6` y `ROTATION_WINDOW_DAYS=30` hardcode** (→ settings).
- **W-038 | P3 | `warehouse_node_layouts` sin multi-planta** (un layout por nodo).
- **W-039 | P3 | Columna `level` agregada pero no usada** (columna muerta).
- **W-040 | P3 | Octane OK** (`WarehouseNodeNames`/`WarehouseProductNames` usan Cache, no estática). Mantener la regla si se agregan memoizadores.

## A.4 Presentación admin (Filament v4)
- **W-041 | P1 BUG | Grupo de navegación `Move goods` vs docblocks "Network"** y la IA de 5 grupos; código y doc divergen. → unificar a grupo válido.
- **W-042 | P1 | CRUD plano, no cockpit** (sin panel de salud/ocupación/bins sobre capacidad/discrepancias/ficha de ubicación).
- **W-043 | P1 | Cycle count: SKU es TextInput libre** (viola regla 5 select real y nombre+SKU; causa W-011). → select buscable de productos.
- **W-044 | P1 | Cycle count no captura quién contó** (`counted_by` siempre null pese a existir en tabla/evento/readmodel). → inyectar `auth()->user()`.
- **W-045 | P2 | Put-away/cycle count no muestran resultado enriquecido** (ubicación resultante, saldo nuevo) para operarios no técnicos.
- **W-046 | P2 | Selects de ubicación con `limit(500)` client-side** (no búsqueda server-side real). → `getSearchResultsUsing`.
- **W-047 | P2 | Put-away sin "recepción esperada"/ASN** (captura a mano, no valida contra lo esperado).
- **W-048 | P2 | `WarehouseLocationResource` sin edición de ruta/geometría** (solo alta; no corrige código mal cargado salvo desactivar).
- **W-049 | P2 | Sin bulk actions útiles** (activar/desactivar en lote, importar ubicaciones por CSV desde el Resource).
- **W-050 | P2 | `ProductBarcodeResource` sin reasignar SKU** pese a existir `reassignTo` en el agregado.
- **W-051 | P2 | Empty states OK pero sin flujo guiado** (onboarding "crea ubicaciones → mapea barcodes → put-away").
- **W-052 | P3 | i18n: "Almacen" sin tilde** (es.json 1740, 1395). → corregir acentos.
- **W-053 | P1 | Gating solo `OfficeOnly`, sin rol de almacén** (cualquier oficina ajusta inventario de cualquier nodo). → capacidad por rol.

## A.5 API (app/channels) + OpenAPI
- **W-054 | P0 BUG funcional | No existe API de put-away/pick/conteo para la app.** Único endpoint: `GET /app/warehouse/locations`. El operario de campo con scanner no tiene endpoints. → exponer comandos como `/app/warehouse/*` con idempotencia y actor del token.
- **W-055 | P1 | `ResolveBarcode` sin endpoint** (la app no resuelve un código escaneado a SKU/nombre).
- **W-056 | P1 | Layout 3D no expuesto a la app** (`GetWarehouseLayout(+At)` solo alimenta Filament).
- **W-057 | P2 | OpenAPI: solo 1 path de warehouse** (documentar al agregar endpoints).
- **W-058 | P2 | `/app/warehouse/locations` sin scope por ciudad/nodo** (solo `appBearer`; contradice `city-scope-by-role`).
- **W-059 | P3 | `with_stock` acepta strings "true"/"false"/1/0** (normalizar/documentar).

## A.6 Tests y cobertura
- **W-060 | P1 | Sin test de concurrencia de reservas** (W-001 pasaría inadvertido).
- **W-061 | P1 | Features son solo "render" de Resources** (sin e2e put-away/pick contra DB+ledger+outbox).
- **W-062 | P2 | Sin test de rollback transaccional** (fallo tras `save` revierte ledger+outbox).
- **W-063 | P2 | Sin test de borde de los time-travel heatmaps** (saldo 0, deltas que cruzan la fecha, nodo sin layout).
- **W-064 | P2 | Dispatchers de outbox poco testeados** (REMOVE de barcode W-073; `RecordValuedReentryOnServiceResolved` malformado/idempotencia).
- **W-065 | P2 | Sin test de capacidad/sobrellenado** (W-005).
- **W-066 | P3 | Cobertura de `adjust` a 0 y a negativo** (fijar el borde explícitamente).

## A.7 Performance a escala
- **W-067 | P1 | (ver W-029/W-030/W-031)** gemelo 3D y time-travel no escalan sin snapshots ni índices.
- **W-068 | P2 | `warehouseLayout` hace 5 consultas agregadas por render** sin caché. → cachear read model (forma primitiva, regla 7) con invalidación por evento.
- **W-069 | P2 | `locationOptions`/`map()` recomputan por página** (vigilar estampida de caché; lock).
- **W-070 | P2 | `physicalOnHandByNode` sin índice de cobertura** con las sumas.
- **W-071 | P3 | Verificar columnas `uuid` nativas** (ok con `$table->uuid()`).

## A.8 Seguridad / alcance
- **W-072 | P1 | Cualquier oficina ajusta inventario de cualquier nodo** (sin RBAC por capacidad ni scope por nodo/ciudad). → capacidad `warehouse.adjust` + scope por nodo.
- **W-073 | P2 BUG | `SyncCatalogBarcodesDispatcher` nunca elimina mapeos obsoletos** (solo upsert); si el catálogo quita un GTIN, el mapeo viejo resuelve a SKU equivocado. → reconciliar/marcar inactivo.
- **W-074 | P2 | Barcode global por defecto** (`nodeId: null`); dos nodos con el mismo código para distinto SKU colisionan (barcode único global).
- **W-075 | P3 | `CreateLocationHandler` TOCTOU** (`codeExists`+insert sin lock; la carrera lanza `PDOException` crudo, no RFC 7807). → capturar violación de unicidad y traducir.

## A.9 Observabilidad
- **W-076 | P2 | Sin métricas de salud del almacén** (% ocupación, bins sobre capacidad, ubicaciones sin geometría, SKUs sin barcode, reservas colgadas, antigüedad media).
- **W-077 | P2 | Sin alertas de discrepancia de conteo** (shrinkage > umbral).
- **W-078 | P2 | Sin alerta de bins sobre capacidad** (coherente con W-005).
- **W-079 | P3 | Sin reporte ABC accionable** ("SKUs clase A mal ubicados → reslotting").

## A.10 Integraciones
- **W-080 | P1 BUG/RIESGO | Movimientos del WMS NO llegan a SAP** (ningún consumidor de `warehouse.location_stock`/`cycle_count`/`valued_reentry`). → dispatcher outbox warehouse→SAP, o documentar explícitamente que el WMS no sincroniza stock con el ERP.
- **W-081 | P2 | Sin integración con impresoras de etiquetas** (put-away/recepción no imprime etiqueta de ubicación/LPN; el package `labels` existe).
- **W-082 | P2 | Sin LPN/contenedores/pallets** (unidad de manejo base de todo WMS).
- **W-083 | P2 | WMS externo (LISA) no integrado** (memoria `roadmap-b2b-b2c-c2c`).
- **W-084 | P3 | Gemelo 3D camión vs almacén: cm vs m** (gotcha `warehouse-truck-3d-visualization`; verificar escalas en el visor).

## A.11 Huecos vs un WMS líder
- **W-085 | P1 | Recepción (inbound) con ASN/OC** (hoy solo put-away manual).
- **W-086 | P1 | LPN/pallets/totes** (W-082).
- **W-087 | P1 | Lote/serie/vencimiento/FEFO** (W-003).
- **W-088 | P1 | Reservas identificables + expiración** (W-002, W-021).
- **W-089 | P1 | Movimiento inter-bin/inter-nodo** (W-004).
- **W-090 | P2 | Olas/lotes de picking, tareas por operario/zona** (W-023).
- **W-091 | P2 | Reabastecimiento de pick-face** (W-024).
- **W-092 | P2 | Cross-dock** (W-025).
- **W-093 | P2 | Packing/consolidación de salida/staging.**
- **W-094 | P2 | Devoluciones a bodega (RMA inbound) con inspección** (W-012).
- **W-095 | P2 | Cuarentena/bloqueo/disposición de dañados** (W-008).
- **W-096 | P2 | Conteo cíclico planificado por ABC + aprobación de varianza** (W-010).
- **W-097 | P2 | Valorización/costeo del on-hand** (costo promedio/FIFO; hoy solo valor de reingresos).
- **W-098 | P2 | Optimización de recorrido de picking** (W-022).
- **W-099 | P3 | Reslotting automático por rotación.**
- **W-100 | P3 | Reportes/export** (inventario, movimientos, discrepancias).
- **W-101 | P3 | Multi-propietario del stock (owned/FBD/dropship) en el bin.**

---

# PARTE B — IMPORTACIONES (Comex / Aduana)

## B.0 Estado actual (lo que SÍ existe)
`customs` es un bounded context pequeño y bien formado: un agregado `BondedEntry` (entrada en depósito
transitorio), ciclo de 3 estados (`in_bond → nationalized | cancelled`), cabecera (reference `BOND-000123`,
nodo bonded, almacén destino, moneda ISO-3, incoterm?, supplierId?, purchaseOrderNumber?, deadline, status) +
líneas `BondedLine` (sku, qty, unit_cost_cents) y documentos `CustomsDocument` (dui/poliza/manifiesto/other)
como JSONB. 5 comandos, 2 queries, 1 read model (`BondedEntryView` con `days_to_deadline`/`overdue`). 1 tabla,
eventos al outbox (el de nacionalización lo consume `inventory` para crear stock), 6 endpoints REST
`/integrations/customs/bonded-entries*` en OpenAPI, scheduler diario de alertas de plazo, i18n EN→ES completa,
Filament con semáforo de deadline. Tests: 2 unit + 1 feature (se salta sin pgsql) + VOs.

## B.1 Dominio aduanero
- **I-001 | P0 | Tributos de importación NO modelados** (GA/IVA importación 14.94%/ICE/IEHD). El costo nacionalizado está subvaluado. → liquidación de tributos por línea sumada al costo.
- **I-002 | P0 | Landed cost / costeo de importación ausente** (flete internacional, seguro, tributos, despacho, almacenaje prorrateados CIF→costo nacionalizado). Función central del módulo.
- **I-003 | P1 | DUI no es entidad de primera clase** (es un `type` de documento con `reference` string). → agregado/entidad DUI con número oficial, fecha de aceptación, aduana, régimen, ítems y tributos.
- **I-004 | P1 | Régimen aduanero no modelado** (importación a consumo/admisión temporal/depósito/reexportación/RITEX). El plazo depende del régimen.
- **I-005 | P1 | Partida arancelaria NANDINA ausente** (sin ella no se liquida GA ni se clasifica).
- **I-006 | P1 | Despachante / agencia despachante ausente.**
- **I-007 | P1 | Falta fecha de admisión/entrada al depósito** (`admittedAt`); el `deadline` entra a mano sin base de cálculo.
- **I-008 | P1 | Máquina de estados demasiado plana** (3 estados colapsan tránsito→arribo→depósito→DUI presentada→aforo→tributos pagados→nacionalizada).
- **I-009 | P1 | Abandono por vencimiento no modelado** (solo email; la entrada queda `in_bond` para siempre). → estado/transición "abandonada".
- **I-010 | P1 | Multas y recargos ausentes** (mora/contravención).
- **I-011 | P1 | Multimoneda sin tipo de cambio** (currency a nivel cabecera; sin TC ni conversión USD→BOB).
- **I-012 | P1 | Sin FOB/CIF/flete/seguro** (valor en aduana = base imponible).
- **I-013 | P2 | Sin pesos ni bultos por ítem** (relevante para manifiesto y flete).
- **I-014 | P2 | Trazabilidad documento→ítem→SKU inexistente** (el documento cubre la entrada entera).
- **I-015 | P1 | Nacionalización todo-o-nada** (`nationalize()` toma todas las líneas; sin parcial ni por lotes).
- **I-016 | P2 | Sin cantidad aceptada/rechazada** (`accepted = quantity`; sin merma/avería/rechazo aduanero).
- **I-017 | P2 | `duiReference()` devuelve solo la primera DUI** (pierde el resto; sin unicidad).
- **I-018 | P2 | Deadline sin zona horaria Bolivia (UTC-4)** (off-by-one en vencimientos). → tz America/La_Paz.
- **I-019 | P3 | Incoterm sin validación de dominio** (string libre vs 5 opciones en Filament vs `max:16` en API).
- **I-020 | P2 | Sin aduana / recinto / almacén aduanero concreto** (de ingreso: Arica/Iquique/El Alto/Tambo Quemado…).
- **I-021 | P3 | Reversa/corrección de nacionalización imposible** (estados terminales).
- **I-022 | P2 | Sin país de origen / proveedor del exterior tipado** (requisito para régimen preferencial/CAN).

## B.2 Aplicación / CQRS
- **I-023 | P1 | `RegisterBondedEntry` sin idempotencia** (re-POST duplica entradas; sin clave ni dedupe por PO/DUI).
- **I-024 | P1 | Validación de líneas duplicada en 3 sitios** (agregado + handler + request). → centralizar en el agregado.
- **I-025 | P1 | Falta comando "liquidar tributos"** (derivado de I-001).
- **I-026 | P1 | Falta comando "asignar despachante"** (derivado de I-006).
- **I-027 | P1 | Falta comando "registrar DUI / presentar declaración"** (hoy entra como documento genérico).
- **I-028 | P1 | Falta vínculo explícito a OC/ASN** (`purchaseOrderNumber` string, nunca validado ni enlazado).
- **I-029 | P2 | ReadModels de tablero ausentes** (en tránsito/por vencer/por nacionalizar; contadores/métricas).
- **I-030 | P1 BUG escala | `List` pagina en memoria** (`filter()` trae todo y pagina el array completo). → filtrar/paginar en SQL.
- **I-031 | P2 | `AlertExpiringDeadlinesHandler` stateful/no readonly** (propiedades mutables; fuga/carrera en singleton/Octane). → devolver DTO de resultado.
- **I-032 | P2 | Ventana de alerta única sin umbral por régimen** (15/7 días hardcode).
- **I-033 | P2 | `GetBondedEntry` solo por UUID, no por reference** (la identidad de negocio es `BOND-###`).
- **I-034 | P3 | `AttachCustomsDocument` sin dedupe ni formato de DUI.**
- **I-035 | P2 | Cancel/nacionalización sin actor auditado** (user/device/fecha; contradice `scan-actor`).

## B.3 Infraestructura
- **I-036 | P1 BUG | `nextReference()` no atómico** (`max+1` en PHP; altas simultáneas colisionan contra el UNIQUE → 500). → secuencia Postgres o reintento.
- **I-037 | P1 BUG escala | `nextReference()` full scan a PHP** (`pluck('reference')` de toda la tabla por alta). → `MAX(substring)` en SQL o secuencia.
- **I-038 | P1 | Búsqueda por DUI/proveedor imposible: sin índices** (solo `bonded_node_id`/`deadline`/`status`; documents/lines JSONB sin GIN).
- **I-039 | P1 | Costeo nacionalizado NO llega a SAP** (`customs.goods_nationalized` solo a inventory, y sin tributos).
- **I-040 | P0 | RIESGO doble conteo de stock** (procurement.purchase_order_received y customs.goods_nationalized crean stock con refs distintas; el dedupe por ref no lo atrapa). → definir camino único para importados.
- **I-041 | P2 | `GoodsNationalized.expires_at` siempre null** (FEFO/perecederos no soportados pese a que inventory lo acepta).
- **I-042 | P2 | `BondedEntryRecord` con `$guarded = []`** (mass-assignment abierto).
- **I-043 | P3 | `deadline` cast `date` + `format('Y-m-d')`** (pierde hora; con I-018 da off-by-one).
- **I-044 | P3 | Sin caché de ReadModels** (si se agrega, forma primitiva — regla 7).
- **I-045 | P3 | `supplier_id`/`destination_warehouse_id` sin validación blanda de existencia** (correcto sin FK por diseño, pero permite datos huérfanos).

## B.4 Presentación admin (Filament v4)
- **I-046 | P1 | CRUD plano, no cockpit de importaciones** (sin tablero en tránsito/en depósito/por vencer/por nacionalizar ni KPIs; solo semáforo por fila).
- **I-047 | P1 | El form no deja fijar `supplier_id`** (la API lo acepta; debería ser select buscable contra proveedores).
- **I-048 | P2 | `purchase_order_number` texto libre, no select de OC real** (regla 5).
- **I-049 | P2 | `currency` TextInput libre** (debería ser Select `->native(false)` BOB/USD).
- **I-050 | P1 | Sin test de render del Resource** (riesgo de 500 en producción).
- **I-051 | P2 | Nacionalizar no muestra impacto de costo/tributos** (decisión a ciegas).
- **I-052 | P2 | Semáforo de deadline con `Carbon::now()` sin tz Bolivia** (UI pinta danger/warning un día corrido; ver I-018).
- **I-053 | P2 | `productLabel` consulta el catálogo por SKU sin memoizar** (N+1 en el infolist).
- **I-054 | P3 | El create no exige DUI/documento obligatorio** (se registra importación sin ningún documento).
- **I-055 | P2 | Faltan acciones "liquidar tributos"/"presentar DUI"/"asignar despachante"** (derivado de dominio).
- **I-056 | P2 | Sin filtros por vencimiento/proveedor/nodo/rango de deadline** (solo status).
- **I-057 | P3 | i18n inconsistente** ("en aduana" vs "depósito transitorio").

## B.5 API + OpenAPI
- **I-058 | P2 | Contrato identifica por UUID, no por reference** (sin endpoint por `BOND-###`).
- **I-059 | P2 | List sin parámetros de paginación en el spec** (y la paginación runtime es in-memory, I-030).
- **I-060 | P2 | Falta endpoint de tablero y de "por vencer".**
- **I-061 | P2 | Sin endpoint de liquidación de tributos/DUI/despachante** (refleja el dominio pobre).
- **I-062 | P3 | Respuestas 202 de nationalize/cancel sin schema detallado** (verificar envelope + RFC 7807).
- **I-063 | P3 | Incoterm sin enum en request ni spec** (inconsistente con las 5 opciones del admin).
- **I-064 | P2 | `BondedLine` del spec sin moneda/NANDINA/peso** (cambiarlo luego será breaking).

## B.6 Tests y cobertura
- **I-065 | P1 | El único feature de stack se salta sin pgsql** (command→handler→repo→outbox sin cubrir fuera de pgsql).
- **I-066 | P1 | Sin tests de controllers HTTP ni de validación** (rutas `/integrations/customs/*`, reglas de request).
- **I-067 | P1 | Sin test de nacionalización parcial/merma** (la función no existe, I-015).
- **I-068 | P2 | Sin test de "attach documento tras nacionalizar/cancelar".**
- **I-069 | P2 | Sin test de `nextReference` concurrente ni colisión UNIQUE** (I-036).
- **I-070 | P2 | Sin test de tz/off-by-one en deadline** (I-018).
- **I-071 | P2 | Sin test de coordinación doble-camino PO/customs** (I-040).
- **I-072 | P3 | Seeder/factory: verificar que no deje nodos bonded huérfanos.**

## B.7 Performance / seguridad / observabilidad
- **I-073 | P1 | Sin rol de analista comex** (`OfficeOnly`; cualquier oficina nacionaliza importaciones).
- **I-074 | P2 | Alerta de vencimiento solo por email, sin escalamiento ni estado** (si no hay `supervisorEmail`, solo log.warning).
- **I-075 | P2 | El email de alerta imprime el UUID del nodo, no su nombre** (contradice espíritu no-UUID).
- **I-076 | P2 | Digest de alerta sin dedupe por día** (más allá de eventId; doble correo diario).
- **I-077 | P2 | Sin métricas del pipeline de importación** (días en depósito, vencidas, valor retenido).
- **I-078 | P3 | Mail sincrónico en el relay** (respeta el principio 4, pero un SMTP lento bloquea el relay; anotar).
- **I-079 | P3 | `CustomsDeadlinesExpiryAlerted` usa id determinista v5-like, no v7** (correcto para idempotencia; documentar vs ADR 008).

## B.8 Integración end-to-end (eslabones NO conectados)
- **I-080 | P0 | `inbound` NO sirve a importaciones** (el ASN es de un seller/marketplace FBD, exige `sellerId`; no hay recepción de contenedor importado).
- **I-081 | P0 | procurement→customs desconectado** (`purchaseOrderNumber` string manual; ningún evento abre una entrada bonded al recibir una OC de importación).
- **I-082 | P0 | procurement recibe stock en paralelo a customs** (`PurchaseOrderReceived` emite PIN a inventory igual que la nacionalización → doble conteo o costeo divergente).
- **I-083 | P1 | customs→SAP inexistente** (el costeo de nacionalización no se refleja en el ERP).
- **I-084 | P1 | Sin tránsito/shipment entre OC y depósito** (naviera/contenedor/BL/ETA puerto).
- **I-085 | P1 | customs→inbound(put-away) desconectado** (la mercadería nacionalizada aparece como stock sin recepción física/ubicación/QC).
- **I-086 | P2 | `supplier_id` de customs no se valida contra `procurement.suppliers`.**
- **I-087 | P2 | La OC no propaga incoterm/moneda/costos a la entrada** (se re-capturan a mano).
- **I-088 | P2 | `BOND-` y `PO-` no se cruzan en inventory** (se pierde el hilo a procurement).

## B.9 Huecos vs un módulo comex maduro
- **I-089 | P1 | Landed cost** (núcleo; ver I-002).
- **I-090 | P1 | Prorrateo de flete/seguro/tributos por ítem** (ver I-001/I-012).
- **I-091 | P2 | Seguimiento de contenedores / BL / naviera.**
- **I-092 | P2 | Incoterms como dominio real** (quién paga/asume riesgo).
- **I-093 | P2 | Proveedores del exterior** (país, divisa, términos de pago, lead time).
- **I-094 | P2 | Calendario de arribos de naves / ETA a puerto.**
- **I-095 | P2 | Control de cuotas / licencias de importación / certificaciones** (SENASAG/IBMETRO).
- **I-096 | P3 | Gestión documental con archivos adjuntos reales** (hoy solo type+reference, sin el PDF).
- **I-097 | P3 | Factura comercial / packing list del proveedor.**
- **I-098 | P3 | Multimoneda con histórico de tipo de cambio.**
- **I-099 | P2 | Reportes/export comex** (liquidación, valor retenido, por vencer).
- **I-100 | P3 | Integración con la Aduana (SIDUNEA/ventanilla única)** (hoy todo captura manual).

---

# PARTE C — Plan de ejecución (por olas)

El orden es estricto: **P0 primero** (bugs y vacíos que invalidan la meta), luego cimientos P1, luego P2/P3.
Cada ola respeta las reglas del repo: migraciones aditivas e idempotentes, admin en inglés vía es.json, sin
UUID visible, selects `native(false)` con datos reales, productos nombre+SKU, actor desde el token, outbox
para todo I/O externo, sin romper el contrato OpenAPI (se actualiza en el mismo cambio).

## Ola 0 — P0 (estabilizar lo que hoy falla o engaña)
1. **W-001** locking en reserve/confirm/adjust (FOR UPDATE o lock optimista) + **W-060** test de concurrencia.
2. **W-054/W-055** API de campo: `/app/warehouse/{put-away,resolve-barcode,cycle-count,pick}` con idempotencia y actor del token + OpenAPI (**W-057**) + **W-058** scope por ciudad/nodo.
3. **I-040/I-082** definir el camino ÚNICO de creación de stock para importados (customs O procurement, no ambos) + idempotencia verificada + **I-071** test de coordinación.
4. **I-001/I-002/I-089/I-090** modelar tributos + landed cost (prorrateo CIF→costo nacionalizado) — **este es el corazón del módulo de importaciones**; sin esto el costeo es incorrecto.
5. **I-080/I-081** conectar procurement→customs (evento que abre la entrada bonded desde una OC de importación) y resolver la recepción de importados.

## Ola 1 — P1 cimientos WMS
6. **W-002/W-088** reservas identificables (tabla `PickReservation`) + **W-021** expiración + **W-019/W-020** pick con order_ref e idempotencia.
7. **W-003/W-087** lote/serie/vencimiento/FEFO en agregado y ledger.
8. **W-004/W-089** `TransferStock` inter-bin/inter-nodo atómico.
9. **W-005/W-078** aplicar capacidad del bin + alerta de sobrellenado.
10. **W-029/W-030/W-031/W-067** snapshots + índices para gemelo 3D y time-travel (escala).
11. **W-080** decisión e implementación warehouse→SAP (o ADR que documente el desacople).
12. **W-041** corregir grupo de navegación; **W-042/W-046** cockpit de almacén; **W-043/W-044** cycle count con select real + actor; **W-053/W-072** rol de almacén + scope por nodo.
13. **W-085** recepción (inbound) con ASN/OC; **W-061** tests e2e.

## Ola 2 — P1 cimientos Importaciones
14. **I-003/I-027** DUI como entidad de primera clase + comando de presentación; **I-004** régimen aduanero; **I-005** partida NANDINA; **I-006/I-026** despachante.
15. **I-008/I-009** máquina de estados realista + abandono por vencimiento.
16. **I-011/I-012** FOB/CIF/flete/seguro + tipo de cambio (base imponible, multimoneda real).
17. **I-015/I-067** nacionalización parcial/por lotes.
18. **I-023/I-036/I-037** idempotencia del registro + `nextReference` atómico/escalable; **I-030** List paginado en SQL; **I-038** índices DUI/proveedor.
19. **I-039/I-083** costeo nacionalizado (con tributos+flete) → SAP.
20. **I-046/I-050/I-047** cockpit de importaciones + test de render + capturar proveedor; **I-073** rol comex.
21. **I-084/I-085** tránsito (contenedor/BL/ETA) y customs→inbound(put-away/QC).

## Ola 3 — P2 (operación madura)
22. WMS: **W-010/W-096** conteo cíclico por ABC + aprobación de varianza; **W-023/W-090** olas de picking; **W-024/W-091** reabastecimiento; **W-025/W-092** cross-dock; **W-008/W-095** cuarentena; **W-082/W-086** LPN/pallets; **W-093** packing/staging; **W-097** costeo del on-hand; **W-073/W-074** reconciliación de barcodes + scope por nodo; **W-076/W-077** métricas y alertas.
23. Comex: **I-010** multas; **I-013/I-014** pesos/bultos y trazabilidad doc→SKU; **I-020** aduana/recinto; **I-022/I-086/I-093** proveedor del exterior; **I-029/I-060/I-077** tableros y métricas; **I-091/I-094** contenedores/arribos; **I-095** licencias/cuotas; **I-096/I-097** adjuntos reales y factura/packing; **I-099** reportes.

## Ola 4 — P3 (pulido y consistencia)
24. WMS: **W-014** pack_level; **W-016** sesgo de centavos; **W-017** kardex query; **W-038/W-039** multi-planta/columna muerta; **W-052** acentos i18n; **W-059** `with_stock`; **W-075** TOCTOU→RFC 7807; **W-084** escalas cm/m; **W-099/W-100/W-101** reslotting/reportes/multi-propietario.
25. Comex: **I-017** multi-DUI; **I-019/I-063** incoterm enum; **I-021** reversa de nacionalización; **I-033/I-058** consulta por reference; **I-034** formato DUI; **I-042** `$guarded`; **I-043/I-018/I-052/I-070** tz Bolivia en plazos; **I-057** terminología; **I-074/I-075/I-076** alerta con escalamiento/nombre/dedupe; **I-079** doc del id determinista; **I-098/I-100** histórico TC / integración SIDUNEA.

---

# PARTE D — Top 20 global (mayor impacto)
1. **W-001 (P0)** lost update sin locking → sobre-reserva/over-pick concurrente.
2. **I-040/I-082 (P0)** doble conteo de stock importado (procurement ‖ customs).
3. **W-054 (P0)** no hay API de campo WMS (put-away/pick/conteo).
4. **I-001/I-002 (P0)** tributos y landed cost ausentes → costeo de importación incorrecto.
5. **I-080/I-081 (P0)** procurement→customs→inbound desconectado.
6. **W-080 (P1)** movimientos del WMS no llegan a SAP.
7. **I-039/I-083 (P1)** costeo nacionalizado no llega a SAP.
8. **W-002/W-021 (P1)** reservas anónimas y sin expiración.
9. **W-003 (P1)** sin lote/serie/vencimiento/FEFO.
10. **W-029/W-030/W-031 (P1)** gemelo 3D/time-travel no escalan.
11. **I-036/I-037 (P1)** `nextReference` no atómico ni escalable → 500 bajo carrera.
12. **I-030 (P1)** List de importaciones pagina en memoria.
13. **W-005 (P1)** capacidad del bin nunca se aplica.
14. **I-003/I-008 (P1)** DUI no es entidad; máquina de estados plana.
15. **I-015 (P1)** nacionalización todo-o-nada.
16. **W-072/W-053 e I-073 (P1)** sin rol/scope de almacén ni de comex (cualquiera ajusta/nacionaliza).
17. **W-041/W-042 e I-046 (P1)** admin CRUD plano, no cockpit; grupo de nav divergente.
18. **W-043/W-044 (P1)** cycle count sin select real ni actor.
19. **I-011/I-012 (P1)** sin FOB/CIF/flete/seguro ni tipo de cambio.
20. **W-060/W-061 e I-065/I-066 (P1)** sin tests de concurrencia/e2e/HTTP.

---

_Fuente: auditoría estática 2026-12-10 (sin ejecutar docker/pest). Confirmar las severidades de concurrencia
(W-001, I-036) y SAP (W-080, I-039) con prueba de carga concurrente y revisión del registro de dispatchers en
`packages/logistics/outbox/config/logistics-outbox.php`._
