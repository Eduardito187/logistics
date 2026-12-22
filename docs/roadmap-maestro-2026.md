# Roadmap maestro — plataforma logística Dismac (hacia la escala, la automatización y la inteligencia)

> Documento vivo. Es el **mapa que ata todos los roadmaps** (no los reemplaza): cuando un ítem ya tiene su
> roadmap de detalle, se enlaza. Pensado en grande a propósito; no todo entra en el próximo trimestre.
> Convención: documentación y comentarios en español; el admin se ve en español vía es.json.

## 0. Norte (por qué existe cada fase)

Meta del dueño (ver `CLAUDE.md` y `docs/vision.md`): **respuestas rápidas y procesamiento veloz sobre millones de
registros, con procesos transaccionales en simultáneo**, construido con **DDD + CQRS + Clean Architecture** y
**orientado a microservicios** (cada contexto extraíble). Tres palancas guían todo el documento:

1. **Escala** — que nada se caiga ni se ponga lento al multiplicar ×100 los datos y la concurrencia.
2. **Automatización** — que el sistema haga solo lo repetitivo (planificar, reponer, reconciliar, avisar, sanar).
3. **Inteligencia** — que además de ejecutar, **optimice y prediga** (rutas, demanda, slotting, ETA, anomalías).

**Cómo medimos el avance** (cada fase declara su métrica objetivo):
- Latencia p95 por endpoint de lectura y por pantalla del admin.
- Frescura del outbox (lag de despacho) y throughput de eventos/seg.
- Cobertura de tests y nivel estático (PHPStan 8 limpio, Pint limpio).
- % de decisiones operativas automatizadas vs manuales (planes, reposición, reconciliación).
- Costo por pedido entregado (km, combustible, tiempo) — baja con la optimización.

## 1. Cómo leer este roadmap

- **Horizontes**: **H1** (0–3 meses, lo que paga ya y desbloquea), **H2** (3–9, construir sobre H1), **H3**
  (9+, moonshots / cuando el volumen lo pida). Cada track lleva sus fases marcadas con el horizonte.
- **Estado** por ítem: `✅ hecho` · `🟡 parcial` · `🆕 nuevo`.
- **Ejecución**: por **olas de agentes en paralelo**, territorios disjuntos por package, el coordinador integra
  lo compartido (es.json, openapi, rutas, config) y corre gates acotados; el dueño corre la suite completa. Ver
  skill `agent-backlog-waves` y memoria `parallel-agents-coordination`.
- **Detalle aterrizado (estado real dic 2026)**: `roadmap-detallado-2026.md` baja cada track a estado
  verificado → entregable → dependencias → esfuerzo → riesgo → aceptación, y agrega el **Track M (commerce
  fase 0→1)**. Empezar por ahí para elegir y ejecutar la próxima ola.
- **Relación con roadmaps existentes** (se mantienen como el detalle de su track):
  `roadmap-alta-disponibilidad-escala`, `roadmap-estructura-escalabilidad`, `roadmap-almacenes-importaciones`,
  `roadmap-3d-maps-graphics`, `roadmap-ecommerce-b2b-b2c-c2c`, `roadmap-modelo-operativo-fulfillment`,
  `roadmap-calificacion-cupones-automatizacion-etiquetas`, `marketplace-dropship-roadmap`,
  `roadmap-admin-redesign-fase2-dic16`, `roadmap-admin-facil-mobile-dic15`.

---

## TRACK A — Rendimiento y escala (millones de registros)

**Por qué**: es el norte #1. Hoy hay bases sólidas (CQRS, read models, índices, caché Valkey, split lectura/escritura,
HA ola 4, Octane en roadmap). Falta llevarlo a "nunca se degrada a volumen".

- **A1 🟡 H1 — Read-models y SQL de lectura a prueba de volumen.** Auditar cada `->records()`/ReadStore que
  pagine en memoria y pasarlo a SQL con `LIMIT/OFFSET` + `COUNT` (ya se hizo en varios; barrer el resto). Resolver
  nombres (producto/nodo/seller) **solo de la página**, nunca full-scan cacheado (deuda detectada en
  `InventoryProductNames`). Métrica: p95 < 150 ms con 10M filas sembradas.
- **A2 🟡 H1 — Octane (Swoole/FrankenPHP) en producción.** Está en `roadmap-alta-disponibilidad-escala`. Cerrar
  las fugas de estáticas memoizadoras (memoria `octane-safety-static-memoization`) y pasar el admin + API a Octane
  con warmup. Métrica: ×3–5 req/seg por worker.
- **A3 🟡 H2 — Particionado y retención.** Particionar por rango de fecha las tablas calientes (shipments,
  deliveries, inventory_movements, outbox, telemetry positions) + política de archivado/retención. Índices
  parciales (ya hay uno en outbox). Métrica: vacuum/consulta estable al crecer.
- **A4 🟡 H2 — CQRS con réplicas de lectura dedicadas.** Split ya existe (read/write + sticky). Escalar a réplicas
  por carga de lectura y rutear ReadModels pesados ahí. Caché de 2 niveles (Valkey + proceso) para los mapas
  de nombres.
- **A5 🆕 H2 — Motor de búsqueda dedicado.** Hoy `GlobalSearch` hace `ilike` por tabla (sirve, no escala a
  catálogo masivo ni full-text). Introducir **Meilisearch/Typesense self-host** (CERO CDN, cumple ADR 013) para
  SKU, pedidos, clientes, ubicaciones, con indexación por outbox. Desbloquea ⌘K instantáneo a cualquier volumen.
- **A6 🆕 H3 — Benchmark continuo + presupuesto de performance en CI.** Suite de carga (k6/Gatling self-host)
  que falla el PR si un endpoint clave supera su p95. Datos sintéticos a 10M+ por contexto.

## TRACK B — Automatización de operaciones (que el sistema trabaje solo)

**Por qué**: palanca #2, y lo que el dueño pidió explícito ("automatizar todo"). Mucho ya existe como comando o
reactor; falta cerrarlo en lazos autónomos con guardas.

- **B1 ✅/🟡 H1 — Auto-planificación de rutas.** Ya hay dos modos async (ADR 012) + auto-crew al publicar. Cerrar:
  **auto-planner programado** (cron que arma el plan del día por ciudad/nodo y lo deja en borrador para aprobar),
  con VRP/OSRM. Ver `routing-geo-rule`.
- **B2 🟡 H1 — Auto-slotting de almacén en vivo.** `GetAutoSlottingPlan` existe (sugiere movimientos). Falta el
  **lazo**: proponer, aprobar en lote, ejecutar como tareas de put-away, medir ganancia (metros/pick ahorrados).
- **B3 🆕 H1 — Auto-reposición (replenishment) por umbral/forecast.** El contexto `replenishment` existe. Cerrar
  reglas: punto de reorden por SKU/nodo, generación automática de órdenes de compra/colección, con aprobación.
  Enlaza con Track C (forecast).
- **B4 🟡 H1 — Reconciliación y backfills autónomos.** Hay comandos idempotentes (memoria
  `reconcile-backfill-commands`) y reconciliación físico↔lógico. Programarlos + alertar solo cuando hay drift que
  requiere humano (no ruido).
- **B5 🟡 H2 — Self-healing del outbox y los schedulers.** Ya hubo bugs de lock de scheduler y outbox congelado
  (memorias `outbox-scheduler-overlap-lock`). Watchdog que detecta lag/stuck, reintenta, y escala a dead-letter
  con aviso. `outbox:health` + auto-remediación.
- **B6 🟡 H1 — Etiquetas y avisos automáticos.** Auto-emisión por reactor + cron sweep ya existe
  (`labels-auto-emit-and-dispatch-guard`); extender el patrón "evento→acción→aviso" a más frentes
  (ver `roadmap-calificacion-cupones-automatizacion-etiquetas`).
- **B7 🆕 H2 — Motor de reglas de negocio configurable.** Que el admin defina reglas "cuando X entonces Y"
  (umbral, ventana, prioridad) sin deploy — sobre el bus de eventos. Estilo `magento-style-configuration`.

## TRACK C — Inteligencia y optimización (predecir + optimizar)

**Por qué**: palanca #3; el salto de "ejecutar" a "optimizar". Todo self-host/open-source (ADR 013).

- **C1 🆕 H2 — Optimización de rutas de verdad (VRP avanzado).** Hoy OSRM + VRP propio/VROOM opcional. Subir a
  **VROOM/OR-Tools** con ventanas de tiempo, capacidad, habilidades, múltiples depósitos; comparar plan óptimo vs
  manual y mostrar ahorro. Métrica: −X% km y −Y% tiempo por ruta.
- **C2 🆕 H2 — Pronóstico de demanda.** Serie temporal por SKU/nodo/canal (Prophet/statsmodels en un worker
  Python aparte, o SQL + holt-winters) que alimenta B3 (reposición) y la planificación de capacidad.
- **C3 🆕 H2 — ETA predictivo.** Modelo que estima hora de entrega por tráfico histórico + GPS en vivo (telemetry),
  mejor que el ETA geométrico de OSRM. Alimenta el tracking público y los avisos al cliente.
- **C4 🆕 H2 — Detección de anomalías.** Sobre telemetry (off-route ya existe punto-a-punto), fraude de evidencia
  (ADR 021), consumos de combustible atípicos (fleetops), discrepancias de conteo. Alertas priorizadas, no ruido.
- **C5 🆕 H2 — Optimización de slotting por ABC + afinidad.** Más allá de B2: ubicar por rotación (ABC ya existe)
  y co-ocurrencia de picking para minimizar recorrido. Simular antes de aplicar.
- **C6 🆕 H3 — Copiloto de operaciones (LLM).** Asistente en el admin que responde en lenguaje natural sobre el
  estado ("¿qué rutas están atrasadas en Santa Cruz?"), propone acciones y redacta avisos. Sobre los ReadModels
  existentes; el LLM NO decide, propone (humano aprueba). Respetar privacidad (datos del cliente no salen).
- **C7 🆕 H3 — Búsqueda y navegación por lenguaje natural** en ⌘K ("pedidos de hoy sin chofer") → consulta
  estructurada sobre los read models.

## TRACK D — Observabilidad, confiabilidad y operación

**Por qué**: no se puede optimizar lo que no se mide, ni escalar lo que no se ve. Hay base (`observability.md`,
`slo.md`, `ha-runbook.md`, Prometheus/Grafana en runbook).

- **D1 🟡 H1 — Métricas + trazas de la cadena asíncrona.** Completar instrumentación: traza de un pedido de punta a
  punta (request→outbox→worker→SAP/FCM). OpenTelemetry self-host (Tempo/Jaeger). Dashboards por contexto.
- **D2 🟡 H1 — SLOs vivos + alerting accionable.** Los SLIs están definidos; conectarlos a Alertmanager con
  presupuesto de error y rutas de escalamiento. Alertar por síntoma (lag, p95, error rate), no por causa.
- **D3 🟡 H2 — Backups verificados + DR drill.** Backup manual completo existe (`db-backup-restore`). Programar
  verificación periódica (restore de prueba en entorno aislado) y un runbook de disaster recovery medido (RTO/RPO).
- **D4 🆕 H2 — Auditoría y trazabilidad de negocio.** Timeline inmutable por entidad (pedido, envío, vehículo) ya
  parcial; unificar en un "event log" consultable para soporte y compliance.
- **D5 🆕 H2 — Feature flags + rollouts graduales.** Desplegar por % y apagar sin deploy. Habilita experimentos
  (A/B de UX, de algoritmos de ruta).

## TRACK E — Hacia microservicios (cuando el volumen lo pida)

**Por qué**: la arquitectura ya está lista para extraer (ADR 001/008/023; telemetry ya tiene servicio aparte).
No se parte antes de tiempo; se prepara el camino.

- **E1 ✅/🟡 H1 — Telemetry como servicio.** Ya hay `telemetry-api` + worker + nginx de respaldo. Cerrar métricas
  y contrato de red. Molde para los demás.
- **E2 🆕 H2 — Gateway + contrato de eventos sobre red.** Formalizar el bus de eventos (outbox) como transporte
  entre servicios (NATS/Kafka self-host) manteniendo idempotencia por `event_id`. API gateway para las puertas.
- **E3 🆕 H2 — Extraer el 2º contexto candidato** (shipments o execution, según el spike ADR 023). Mover package +
  poner outbox/CQRS sobre red; no reescribir. Medir que no se degrade.
- **E4 🆕 H3 — Esquema por servicio / base por contexto** cuando un contexto justifique su propia base. CDC para
  las vistas que cruzan contextos.

## TRACK F — Plataforma de datos y analítica

**Por qué**: hoy los datos viven para operar; falta explotarlos para decidir (BI, reporting, ML).

- **F1 🆕 H2 — CDC → data warehouse self-host.** Replicar cambios (Debezium/logical replication) a un almacén
  analítico (DuckDB/ClickHouse/Postgres OLAP) separado del transaccional. Base de C2/C3 (ML) y de F2.
- **F2 🆕 H2 — BI y reporting operativo.** Dashboards de negocio (Metabase self-host) sobre el warehouse: costo por
  entrega, cumplimiento de promesa, productividad por nodo/chofer. Export programado.
- **F3 🆕 H3 — Event sourcing selectivo** para los agregados donde el historial ES el valor (tracking, inventario),
  habilitando "time-travel" (ya existe en el gemelo 3D) de forma general.

## TRACK G — Admin: fluidez, productividad y accesibilidad

**Por qué**: el admin es la herramienta diaria del negocio. Ya hubo rediseño por fases (CRUD→CRM, hubs, mobile,
⌘K, scanners scan-first). Seguir puliendo la "sensación de app web".

- **G1 ✅/🟡 H1 — SPA sin recargas, de verdad.** `->spa()` activo; se arregló el ⌘K que recargaba. Barrer el resto
  de `<a href>`/`window.location` sin `wire:navigate` en vistas a mano. Memoria `stock-warehouse-redesign-dic17`.
- **G2 🟡 H1 — Cockpits con señal viva + drilldown en todos los frentes.** Patrón ya aplicado (warehouse,
  dispatch, numbers). Extender: badges vivos (`PendingWorkCounts`), "needs attention" clickeable, `wire:poll`.
- **G3 🆕 H2 — PWA del admin + offline-light.** Instalable, caché de assets, cola optimista para acciones de campo
  (scanners) cuando cae la red.
- **G4 🆕 H2 — Accesibilidad AA.** Barrido de labels/teclado/contraste (Sonar ya marca algunos); objetivo WCAG AA.
- **G5 🆕 H2 — Command palette total.** ⌘K sobre búsqueda dedicada (A5) + acciones (no solo navegar): "crear
  conteo", "reprogramar pedido" desde el teclado.

## TRACK H — App móvil (Flutter) y trabajo de campo

**Por qué**: chofer/ayudante/preparador/tienda operan desde el teléfono. Backend muy avanzado (scan-first por
HTTP, actor desde token, tiempo real Soketi).

- **H1 🟡 H1 — Paridad scan-first app↔admin.** La app ya consume resolve→put-away/count/pick; cerrar picking y
  cycle-count en la app con el mismo UX fluido del admin.
- **H2 🆕 H2 — Offline-first real** para zonas sin señal (cola de escaneos, sincronización idempotente por
  `Idempotency-Key`, ya hay dedupe HTTP).
- **H3 🆕 H3 — Smartwatch + widgets** (roadmap ya factible por fases, trabajo cliente; backend sin trabajo Fase 1).
  Memoria `smartwatch-widgets-roadmap`.

## TRACK I — Integraciones y ecosistema

- **I1 🟡 H1 — SAP más profundo pero desacoplado.** Todo por outbox/connector (ADR 002/022). Ampliar el catálogo
  de eventos salientes y la conciliación de respuestas, fire-and-forget. Trazar cada intento (D1).
- **I2 🟡 H2 — Transportistas y canales.** Carriers/hubs existen (carrier_id/name hoy null en algunos); cerrar
  integración de estados y tarifas. Canales por `X-Customer-Id` ya definidos (memoria `channels-gate-per-channel`).
- **I3 🟡 H2 — Marketplace / dropship / C2C.** Fase 0+1 hechas (sellers OWNED/FBD/DROPSHIP, ADR 017). Seguir el
  `marketplace-dropship-roadmap` y el `roadmap-ecommerce-b2b-b2c-c2c`.
- **I4 🆕 H2 — Notificaciones omnicanal con plantillas.** FCM/Telegram/email/SMS ya existen (ADR 006/010/014/015);
  motor de plantillas + preferencias por cliente + ETA predictivo (C3) en el aviso.

## TRACK J — Seguridad, privacidad y cumplimiento

- **J1 🟡 H1 — PII y alcance por rol/ciudad/cliente endurecidos.** Ya hay `order.scope`, city-scope, 2FA/OTP,
  evidencia ligada al cliente (ADR 021). Barrido periódico de fugas de PII (nunca a servicios externos sin OK).
- **J2 🟡 H2 — Gestión de secretos + rotación.** Fuera de `.env` plano; vault self-host. `works-on-fresh-docker`
  sigue valiendo (defaults funcionales sin depender del `.env` local).
- **J3 🆕 H2 — Pentest + hardening continuo.** `/security-review` en el pipeline, dependencias auditadas
  (`composer audit`/`npm audit` ya en CI), headers/CSP (ya cerrados en el admin).
- **J4 🆕 H3 — Cumplimiento y retención de datos** (políticas de borrado, derecho al olvido para C2C).

## TRACK K — Calidad y experiencia de desarrollo (DX)

- **K1 🟡 H1 — Cobertura hacia 95%** sobre el residual genuino (medir con pcov primero; el grep sobreestima el 0%).
  Memoria `coverage-push-olas3-4-dic16`.
- **K2 🆕 H2 — Mutation testing (Infection)** en los contextos núcleo: que los tests no solo cubran, sino que
  maten mutantes. Contract tests de la API (Spectator ya valida el spec).
- **K3 🟡 H1 — CI más rápido y verde en una pasada.** Playbook de gates (`ci-quality-gates-playbook`), memoria 4G,
  serial (sin `--parallel`, las BD paralelas no tienen PostGIS). Cachear capas y dividir por tramos.
- **K4 🆕 H2 — Entornos de preview por rama** (staging ya existe en OCI). Un entorno efímero por PR para revisar
  UX antes de mergear.
- **K5 🆕 H2 — Generadores y plantillas.** La skill `bounded-context` ya guía; sumar generadores (artisan) para
  un contexto/CRUD/ReadModel nuevo con tests y openapi de arranque.

## TRACK L — Cliente final y autoservicio

- **L1 🟡 H1 — Tracking público embebible** ya existe (`/track/embed/{ref}` sin PII, ADR iframe). Enriquecer con
  ETA predictivo (C3) y estados legibles.
- **L2 🆕 H2 — Portal de autoservicio** (reprogramar, elegir ventana, calificar — calificación ya en roadmap de
  automatización). Reduce llamadas a soporte.
- **L3 🆕 H3 — C2C / envíos entre personas** (parte del `roadmap-ecommerce-b2b-b2c-c2c`).

---

## 2. Secuencia sugerida (qué primero y por qué)

El orden maximiza desbloqueo y minimiza riesgo:

1. **H1 "cimientos que pagan ya"** (en paralelo, olas): A1 (read-models a escala), A2 (Octane), D1+D2
   (ver para poder optimizar), K1+K3 (calidad/CI), G1+G2 (fluidez admin), B1–B4+B6 (cerrar los lazos de
   automatización que ya tienen piezas), H1 (paridad app).
2. **H2 "construir inteligencia y datos"**: A3–A5 (particionado, réplicas, búsqueda), F1+F2 (datos/BI, que
   habilitan ML), C1–C5 (optimización/predicción), B5+B7 (self-healing + reglas), E1–E3 (microservicios),
   D3–D5, G3–G5, H2, I1–I4, J1–J3, K2+K4+K5, L1+L2.
3. **H3 "moonshots"**: C6+C7 (copiloto LLM + NL search), A6 (bench continuo), E4 (base por servicio), F3
   (event sourcing), H3 (smartwatch), J4, L3.

**Dependencias clave**: C (ML) necesita F1 (datos) y D1 (señal); E2 (bus de red) es prerrequisito de E3/E4;
A5 (búsqueda) potencia G5/C7; B3 (reposición) consume C2 (forecast).

## 3. Automatización transversal (el pedido explícito: "automatizar todo")

Más allá del Track B, aplicar el patrón **evento → decisión → acción → aviso → medición** a cada frente, con
**humano en el lazo solo cuando hay riesgo** (aprobar un plan, un ajuste de stock, una compra). Candidatos
inmediatos: plan del día, reposición, slotting, reconciliación, emisión de etiquetas, avisos de ETA, cierre de
rutas a medianoche (ya resuelto el caso borde), barridos de reservas vencidas, verificación de backups,
remediación de outbox. Cada automatización nace **idempotente, con dry-run y `--force`**, y deja traza.

## 4. Gobernanza de ejecución

- Cada track se baja a **olas de agentes** (skill `agent-backlog-waves`): mapear con `Explore` primero, fijar
  contratos cross-package en el brief, territorios disjuntos, el coordinador integra lo compartido.
- **Terminado = tests verdes + PHPStan 8 + Pint + verificación real contra los containers** (regla dura de
  `CLAUDE.md`). El dueño corre la suite completa; el coordinador, gates acotados.
- Nada destructivo en DB (aditivo e idempotente); backup antes de lo riesgoso.
- Cada fase cerrada actualiza su roadmap de detalle y deja memoria del "porqué".

## 5. Moonshots (el cielo es el límite)

- **Torre de control predictiva**: el sistema anticipa el atraso antes de que pase y re-rutea solo (C1+C3+C4+D1).
- **Almacén que se auto-ordena**: slotting continuo por demanda (B2+C5), gemelo 3D como vista viva (ya existe).
- **Red logística auto-escalable**: contextos como servicios que escalan por carga (E), bus de eventos de red,
  bases por servicio — "millones de registros" como caso normal, no como pico.
- **Copiloto operativo**: preguntar al sistema y que proponga el plan óptimo del día, con su justificación (C6).
- **Costo por entrega decreciente**: cada optimización (ruta, slotting, reposición, flota) se mide en Bs
  ahorrados y se muestra al negocio (F2).

---

### Apéndice — relación con roadmaps y ADRs existentes

Este maestro **no duplica**: cada track apunta al roadmap de detalle de su tema (sección 1) y respeta los ADRs
vigentes (001 monolito modular, 002/022 SAP desacoplado, 008 DDD/CQRS/outbox, 009/013 OSM self-host sin pago,
017 marketplace, 023 spike de extracción). Cualquier fase que cambie una decisión de arquitectura nace con su
propio ADR.
