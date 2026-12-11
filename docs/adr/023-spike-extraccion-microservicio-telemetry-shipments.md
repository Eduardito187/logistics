# ADR 023 — Spike de extracción a microservicio: ¿qué tan extraíbles son telemetry y shipments hoy?

**Status:** Proposed
**Fecha:** 2026-12-10
**Autores:** Agente arquitecto (spike P1.2)
**Deciders:** Eduard Huallata

## Contexto

El ADR 001 y el ADR 008 prometen que cada bounded context es "extraíble a un servicio independiente
cuando el volumen lo pida", y que extraer = mover el package, no reescribirlo. Esa promesa **nunca se
ejercitó de verdad** más allá de `telemetry`, que ya tiene una unidad de despliegue parcial
(`telemetry-api` + worker detrás de nginx; ver `docs/perf/extraccion-telemetry.md`).

Este ADR es un **spike en papel, basado en el código real** (no un refactor). Mide:

1. `telemetry` como candidato principal (ya tiene unidad de servicio).
2. `shipments` como contraste (contexto central, núcleo del dominio).

El veredicto es deliberadamente **estricto y pesimista**: si hay acoplamientos ocultos, se nombran sin
suavizar. La pregunta no es "¿está bien diseñado?" (lo está, por capas), sino "¿se puede cortar la red
hoy sin reescribir?".

## Método (qué se revisó)

- `grep` de `use Logistics\<OtroContexto>\…` dentro de `packages/logistics/{telemetry,shipments}/src`,
  agrupado por capa (Domain / Application / Infrastructure / Presentation).
- `grep` de nombres de tabla crudos (`->table('…')`, `->join('…')`) para detectar lecturas SQL directas
  contra tablas que son propiedad de otro contexto (el acople que un `use` no revela).
- Lectura completa de los adaptadores cross-context de telemetry
  (`Infrastructure/CrossContext/*`) y del puente de ingesta (`Application/Ingest/ShipmentPositionBridge`).
- Lectura de los reactores de outbox (lado de escritura/eventos).
- Revisión de pureza del `Domain` (sin Laravel/Eloquent) en ambos contextos.
- Cotejo con `docs/perf/extraccion-telemetry.md` (análisis previo del dueño/sesiones anteriores), al que
  este ADR corrige en dos puntos de riesgo que ese doc presenta como virtud.

Nota de alcance: este spike NO corrió docker, pest ni phpstan; es análisis estático de código.

## Hallazgos por contexto

### Telemetry

**Lo que está bien desacoplado (de verdad):**

- `Domain` es PHP puro: no hay `Illuminate`/`Eloquent` salvo en docblocks
  (`telemetry/src/Domain/...`). Agregados, VOs, eventos y contratos de repositorio limpios.
- Las dependencias cross-context del **camino caliente** están detrás de **contratos de Application**
  (puertos): `Application/Contract/FleetDirectory.php`, `.../ActiveRouteReader.php`,
  `.../ShipmentCustodyReader.php`. El `Domain` y el `Application` no saben de dónde salen los datos.
- La comunicación de **escritura** ya es por **outbox/eventos**, no por llamada directa:
  - Reactor entrante: `Infrastructure/Outbox/BindTripToRouteOnRouteStarted.php:28` filtra el evento
    `execution.driver_route_started` y despacha un comando local. Suscripción asíncrona, idempotente.
  - `Infrastructure/Outbox/RefreshRerouteOnDeviation.php` y
    `.../BroadcastFleetRemovedOnVehicleRetired.php`: mismo patrón.
  - Salida: publica `telemetry.vehicle_position_reported` al outbox; tracking lo consume async.
- Identidad UUID v7 sin coordinación (ADR 008): los ids cruzan contextos sin un escritor central.
- Dependencia de `Logistics\Shared\*` y `Logistics\Outbox\*`: **aceptable**, es el núcleo que viaja como
  librería al extraer (el transporte del outbox pasaría a red).

**Lo que lo bloquea (acople real):** los adaptadores de los tres puertos leen **directamente por query
builder las tablas físicas de cinco contextos ajenos**, asumiendo base compartida:

- `Infrastructure/CrossContext/DbActiveRouteReader.php:40` lee `planning_plans` (planning);
  líneas `:77-79` hacen `JOIN` de `execution_driver_route_stops` + `execution_driver_routes` y
  `leftJoin` de `shipments`; `:123` lee `execution_driver_routes`.
- `Infrastructure/CrossContext/DbFleetDirectory.php:26,29` leen `fleet_vehicles` / `fleet_drivers`;
  `:104-107` hacen `JOIN fleet_vehicles ↔ network_nodes` (fleet + network); `:55` lee
  `execution_driver_routes`.
- `Infrastructure/CrossContext/DbShipmentCustodyReader.php:42,80` leen `execution_deliveries`;
  `:93,101` leen `execution_scan_events`. Este reader corre **dentro del camino de ingesta de GPS**
  (vía `Application/Ingest/ShipmentPositionBridge.php:54`), o sea en el camino de escritura caliente.

En resumen, telemetry depende en lectura de las tablas de **planning, execution, shipments, fleet y
network**. Está bien encapsulado (un adaptador por puerto, cambiable sin tocar Domain/Application), pero
el dato vive en la base del monolito: cortar la red hoy deja esos cinco JOINs sin respuesta.

**Acople de admin (menos grave, pero presente):** la capa Presentation sí importa Eloquent ajeno:
`Presentation/Filament/Resources/GeofenceResource.php`, `.../Support/NodeNames.php` y
`.../Support/VehiclePlates.php` usan `Logistics\Network\...\NodeRecord` y
`Logistics\Fleet\...\VehicleModel`. Viola la regla "nadie importa Infrastructure de otro contexto"
(ADR 001 / CLAUDE.md), pero es solo el admin, que se quedaría en el monolito.

**Acople entrante (otros leen tablas de telemetry):** `shipments` lee `telemetry_alerts`
(`shipments/src/Infrastructure/ReadModel/DbShipmentSummaryReader.php`); fleetops lee `telemetry_trips`;
el cockpit lee `telemetry_alerts/trips/pings`. Es decir, extraer telemetry **también rompe a esos
consumidores**, no solo a telemetry.

### Shipments (contraste)

**Lo que está bien:** `Domain` puro (solo docblocks mencionan Eloquent); agregados y repositorios como
contratos; emite eventos al outbox; usa `Logistics\Shared` y `Logistics\Outbox`.

**Lo que lo bloquea — peor que telemetry:**

- **Lee tablas de ~7 contextos ajenos** por query builder, sin puertos dedicados en la mayoría de los
  casos (readers directos en `Infrastructure/ReadModel/*`): `execution_deliveries`,
  `execution_delivery_evidence`, `execution_driver_route_stops`, `planning_plans`, `fleet_vehicles`,
  `fleetops_departures`, `labels_emitted`, `label_events`, `network_nodes`, `telemetry_alerts`.
  Archivos: `DbShipmentSummaryReader.php`, `DbShipmentProgressReader.php`,
  `DbShipmentRoutingFactsReader.php`, `DbDailyKpisReader.php`, `DbOrderLookupReader.php`, entre otros de
  `shipments/src/Infrastructure/ReadModel/`.
- **Escritura síncrona cross-context (en proceso, por el bus):** despacha comandos de otros contextos
  dentro de sus propios casos de uso / controllers:
  `Logistics\Returns\...\InitiateReturn`, `Logistics\Notifications\...\QueueNotification`,
  `Logistics\Access\...\RecordAuditEntry` (ver imports en `Presentation/Http/Controller/
  RescheduleShipmentsController.php` y `Presentation/Filament/Resources/ShipmentResource/Pages/
  ViewShipment.php`). Hoy es in-process por `CommandBus`; al extraer, cada uno es una llamada de red
  síncrona o debería reconvertirse a evento. Acopla la disponibilidad de shipments a la de Returns,
  Notifications y Access.
- **Acople Presentation→Presentation:** `ViewShipment.php` importa Filament Resources de Execution,
  Planning y Labels (`DeliveryResource`, `NodeReceptionResource`, `ScanEventResource`,
  `PlannedStopResource`, `EmittedLabelResource`). Enlaces de admin entre contextos.
- **Ciclo de datos shipments ↔ telemetry:** telemetry lee `shipments`, y shipments lee
  `telemetry_alerts`. Dependencia bidireccional a nivel de base: **ninguno de los dos se extrae limpio
  sin que el otro mantenga una proyección**.

Shipments es un **hub de lectura del dominio entero**; su acople es estructural, no accidental.

## Bloqueadores concretos, ordenados por gravedad

1. **(Crítico) Base de datos compartida = el acople que ningún `use` muestra.** Ambos contextos leen
   tablas físicas de otros por query builder. Telemetry: 5 contextos. Shipments: ~7. Extraer = la base
   deja de ser compartida, y todos esos JOINs quedan sin respuesta. Es el bloqueador real y el más caro.
2. **(Crítico) Riesgo de producción — fallo silencioso de `SafeRead`.**
   `Infrastructure/CrossContext/SafeRead.php:39` captura **todo** `Throwable` y devuelve el fallback
   (lista vacía / null) **sin loggear nada** (0 referencias a `Log::` en el archivo). Esto significa que
   si execution/planning/fleet renombran una columna o tabla que telemetry lee (p. ej.
   `execution_driver_route_stops.customer_name` o `.status`), telemetry deja de ver paradas/custodia y
   **apaga en silencio** el cálculo de ETA, la detección de off-route y el reruteo — sin error, sin log,
   sin alerta. El doc `extraccion-telemetry.md` vende esto como "degrada con gracia"; desde correctitud
   es **degradación invisible ante drift de esquema ajeno**, que es exactamente el tipo de acople que la
   separación de servicios debería hacer explícito y ruidoso, no mudo. Recomendación mínima inmediata:
   loggear (warning con nombre de tabla) cuando `SafeRead` traga una excepción, para que el drift sea
   visible aun en el monolito.
3. **(Alto) Escritura síncrona cross-context en shipments.** `InitiateReturn`, `QueueNotification`,
   `RecordAuditEntry` despachados en proceso. Al extraer son llamadas de red síncronas dentro del request,
   justo lo que ADR 002/008 prohíben para I/O externo. Deberían ser eventos de outbox.
4. **(Alto) Ciclo de datos shipments ↔ telemetry.** Acople bidireccional a nivel de tablas; obliga a
   proyecciones en ambos lados antes de extraer cualquiera de los dos.
5. **(Medio) Autenticación contra tablas del monolito.** Las puertas usan Sanctum (`auth:sanctum` +
   `device`) y `service.auth`, que validan contra las tablas de usuarios/tokens/dispositivos de la base
   compartida. Un servicio extraído necesita introspección de token, JWT firmado o un gateway que inyecte
   identidad. Aplica a ambos.
6. **(Medio) Transporte del outbox en proceso.** El relay despacha por `eventName` en memoria. Extraer
   exige un transporte de red (stream Valkey, cola o HTTP firmado) con el mismo contrato idempotente por
   `event_id`. El contrato ya existe; falta el transporte. Aplica a ambos.
7. **(Bajo) Admin Filament acoplado a Eloquent ajeno y SQL directo.** Telemetry (`GeofenceResource`,
   `NodeNames`, `VehiclePlates`, `LiveFleetMap`) y shipments (`ViewShipment`). Mitigable dejando el admin
   en el monolito consumiendo la API del servicio extraído.
8. **(Bajo) Clases de la app anfitriona (`App\*`) dentro de los packages.** Telemetry usa
   `App\Models\User`, `App\Http\Support\ApiPagination`, `App\Support\ServiceRole`, etc. (ver
   `extraccion-telemetry.md` §5.1). Hay que mover el mínimo a `shared` o duplicarlo.

## Veredicto

**Telemetry: extraíble como unidad de despliegue, NO como servicio autónomo. Esfuerzo: alto (semanas).**
La promesa "mover el package, no reescribir" se cumple para el **código** (Domain/Application limpios,
puertos, eventos, UUID v7) y ya hay unidad `telemetry-api` corriendo. Pero la **autonomía de datos no
existe**: depende en lectura de 5 contextos y es leído por otros 3. Hoy telemetry escala en cómputo
(ingesta buffered, FPM propio) compartiendo base — que es un objetivo legítimo y ya logrado —, pero
"microservicio" de verdad (base propia, red en vez de JOIN) requiere construir ~3 proyecciones locales
salientes + cortar ~3 lecturas entrantes + auth sin base + outbox sobre red. Semanas, no días, y con
migración de datos.

**Shipments: NO extraíble hoy sin reescritura sustancial. Esfuerzo: muy alto.** Es un hub de lectura y
escritura cross-context (~7 contextos en lectura, 3 en escritura síncrona, ciclo con telemetry). No está
mal construido por capas, pero su rol en el dominio lo hace el peor candidato a extraer. Extraerlo
contradice ADR 001 ("no antes de que el volumen lo pida"): no hay señal de volumen que lo justifique.

La promesa del ADR 008 se sostiene **parcialmente**: la disciplina de capas/puertos/eventos hizo que el
código sea movible y que los puntos de corte estén **localizados y nombrables** (no dispersos), que es
precisamente el valor. Lo que NO se materializó es la autonomía de datos; "extraíble" hoy significa
"movible con trabajo acotado de datos y transporte", no "desacoplable apretando un botón".

## Checklist de extracción (telemetry, paso a paso)

Cada paso es desplegable por separado; el orden minimiza el riesgo. (Alinea y precisa
`docs/perf/extraccion-telemetry.md` §6.)

1. **[Hecho]** Unidad `telemetry-api` + worker + ingesta buffered detrás de nginx con respaldo al
   monolito. Escala cómputo sin tocar datos.
2. **[Mínimo ya]** Hacer ruidoso `SafeRead`: loggear warning con nombre de tabla al tragar excepción.
   Sin esto, cualquier drift de esquema ajeno degrada telemetry en silencio (bloqueador #2).
3. **Cortar lecturas SALIENTES**: reemplazar `DbActiveRouteReader`, `DbFleetDirectory` y
   `DbShipmentCustodyReader` por proyecciones locales (`telemetry_planned_routes`,
   `telemetry_fleet_directory`, `telemetry_onboard_shipments`) alimentadas por eventos de planning,
   fleet, network y execution. Los contratos de Application no cambian — solo el binding del adaptador.
4. **Cortar lecturas ENTRANTES** a `telemetry_*` (fleetops, shipments, cockpit): telemetry publica km por
   `TripCompleted` y alertas por evento; cada consumidor mantiene su proyección o consulta la API. Esto
   rompe además el ciclo con shipments (bloqueador #4).
5. **Auth sin base compartida**: introspección de token con caché / JWT firmado / gateway.
6. **Outbox sobre red**: transporte (stream Valkey / cola / HTTP firmado) idempotente por `event_id`,
   con reintentos y dead-letter, para `telemetry.vehicle_position_reported` (sale) y
   `execution.driver_route_started` (entra).
7. **Base propia**: mover `telemetry_*` a su instancia (o time-series para `telemetry_pings`); migrar
   particionado, poda y backup, que ya viven en el package.
8. **Admin**: dejar Filament de telemetry en el monolito sobre la API, o panel propio; sacar Eloquent
   ajeno y el SQL directo de `LiveFleetMap`.
9. **Repo propio + limpiar `App\*`**: mover `packages/logistics/telemetry` + `routes/api/telemetry.php`
   + su parte de `openapi/v1.yaml`, con `shared` y `outbox` como dependencias Composer.
10. **Buffer/colas propias**: Valkey dedicado para el buffer de ingesta y la cola `telemetry`.

## Recomendación

**Ajustar fronteras AHORA (barato), extraer DESPUÉS (cuando el volumen lo pida — ADR 001).**

Acciones de bajo costo y alto valor para hacer ya, que endurecen la frontera sin partir nada:

1. **Hacer ruidoso `SafeRead`** (paso 2). Es un cambio de una línea de riesgo real de producción; no
   esperar a la extracción.
2. **Convertir las escrituras síncronas cross-context de shipments** (`InitiateReturn`,
   `QueueNotification`, `RecordAuditEntry`) a eventos de outbox donde el flujo lo permita. Reduce acople
   de disponibilidad y alinea con ADR 002/008.
3. **Prohibir en CI el import de `Infrastructure`/`Presentation` ajeno** (un test de arquitectura tipo
   Pest/deptrac). Hoy telemetry y shipments ya violan esto en Filament; sin un guard automatizado, la
   erosión continúa y cada violación nueva encarece la extracción futura.
4. **Documentar los puntos de corte como contratos** (los 3 puertos de telemetry ya lo son; dar a las
   lecturas cross-context de shipments el mismo trato de puerto + adaptador, no readers sueltos).

NO extraer telemetry a servicio autónomo todavía: la carga (ADR 001: ~100 camiones, ~3 req/s GPS) no lo
pide, y el costo (proyecciones + auth + outbox-red + migración de datos) es de semanas. La unidad
`telemetry-api` ya da el beneficio de aislar la ingesta sin pagar ese costo. NO extraer shipments en
absoluto hasta que su rol de hub se descomponga.

## Consecuencias

### Positivas
- Queda por escrito, con evidencia `archivo:línea`, qué tan real es la promesa "extraíble": cierta para
  el código, pendiente para los datos.
- Se identifica un riesgo de producción concreto (fallo silencioso de `SafeRead`) con fix barato.

### Negativas / trade-offs aceptados
- El spike no corrió gates (es análisis en papel, por diseño del encargo). Las afirmaciones son por
  lectura estática; la verificación de que las proyecciones sustituyen bien a los JOINs queda para el
  trabajo de extracción real.

### Neutras
- Este ADR corrige el encuadre de `docs/perf/extraccion-telemetry.md`: donde ese doc dice "degrada con
  gracia", este ADR lo clasifica como riesgo de observabilidad hasta que `SafeRead` loggee.

## Referencias

- ADR 001 — Monolito modular en Laravel 13.
- ADR 008 — DDD + CQRS + UUID v7 + outbox.
- ADR 002 — Fuera del dominio SAP (I/O externo por outbox).
- `docs/perf/extraccion-telemetry.md` — unidad `telemetry-api` y mapa de acoples (análisis previo).
- `docs/architecture.md` — principios y bounded contexts.
- Código citado: `packages/logistics/telemetry/src/Infrastructure/CrossContext/*`,
  `.../Application/Ingest/ShipmentPositionBridge.php`, `.../Infrastructure/Outbox/*`;
  `packages/logistics/shipments/src/Infrastructure/ReadModel/*`,
  `.../Presentation/Http/Controller/RescheduleShipmentsController.php`,
  `.../Presentation/Filament/Resources/ShipmentResource/Pages/ViewShipment.php`.
