# logistics/warehouse — WMS propio (maestro de ubicaciones)

Bounded context del **WMS propio de Dismac** (OLA 3.1, decisión D4: reemplaza a Lisa/SAP, no se integra).
Es el **maestro de ubicaciones** de almacén y el **inventario por ubicación**: la fundación de 3.2 (picking)
y 3.3 (código de barras).

## Responsabilidad

- **Ubicaciones** (`WarehouseLocation`): cada nodo (CD/tienda de `network`) tiene ubicaciones físicas con
  `zona/pasillo/estante/bin` y un `code` legible **único por nodo**. Estado activo/inactivo.
- **Inventario por ubicación** (`LocationStock`): cantidad por `(ubicación, SKU)`. Un producto se *ubica*
  (asigna a una ubicación) y luego su cantidad se *ajusta* con asientos aditivos en un ledger mínimo.
- **Reserva/pick (3.2)**: `LocationStock` lleva además `reserved` (cantidad comprometida por picks en
  curso); `disponible = cantidad - reserved`. `ReservePick` compromete sin sacar del estante, `ConfirmPick`
  confirma (baja reserva y cantidad, asienta movimiento negativo motivo `pick` en el ledger) y
  `ReleasePickReservation` libera un pick cancelado. `GetPickPlanForSku` da las ubicaciones a recoger
  ordenadas por disponible.
- **Código de barras de producto (3.3)**: `ProductBarcode` mapea un código escaneado (GTIN/EAN o el SKU
  impreso, único por código) a un SKU. `RegisterProductBarcode` registra/actualiza; `ResolveBarcode`
  resuelve `barcode → ?sku` para que picking/recepción validen por el código del producto, no solo por la
  etiqueta de bulto.
- **Lectura** para 3.2: "¿de qué ubicación recoger este SKU?" (`GetLocationsForSku` / `GetPickPlanForSku`),
  "¿qué hay en esta ubicación?" (`GetLocationInventory`), "¿qué ubicaciones tiene este nodo?"
  (`ListLocationsByNode`), "¿a qué SKU resuelve este código?" (`ResolveBarcode`).

## NO es responsabilidad

- El stock con titularidad (propio/consignación) y ATP vive en `inventory`; `warehouse` es dónde está
  físicamente la mercadería dentro de un nodo, no de quién es.
- La orquestación del picking worklist (qué pedido, qué ola, qué secuencia) es de `execution`; este
  contexto expone el inventario reservable por ubicación y el plan de recojo por SKU, no el worklist.
- La ubicación por recepción (`execution_node_reception_unit_locations`) es un estante *ad hoc* por
  recepción; este contexto es el maestro estable que la reemplaza.

## Arquitectura

DDD + CQRS + Clean Architecture (ver `CLAUDE.md` y `.claude/skills/bounded-context/SKILL.md`). `Domain` es
PHP puro; `Presentation` habla solo con los buses CQRS; todo hecho de dominio sale por el outbox
(`warehouse.location_created`, `warehouse.product_located`, `warehouse.location_inventory_adjusted`, …).
IDs UUID v7. Extraíble a microservicio sin reescribir.

## Estado

OLA 3.1 completa: maestro de ubicaciones, inventario por ubicación, ledger de movimientos, CQRS, Filament
Resource (grupo Network), seeder de demo idempotente.

OLA 3.2/3.3 (lado warehouse): reserva/confirmación de pick por ubicación (`ReservePick`/`ConfirmPick`/
`ReleasePickReservation` + `GetPickPlanForSku`) y mapeo código de barras → SKU (`RegisterProductBarcode` +
`ResolveBarcode`, Filament Resource de barcodes). La orquestación del worklist la consume `execution`.
