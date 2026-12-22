# Roadmap detallado y aterrizado — plataforma logística Dismac (dic 2026)

> **Qué es este documento.** El plan ejecutable, aterrizado en el **estado real** que reveló la auditoría al
> 100% de diciembre 2026 (escala, automatización, inteligencia, observabilidad, calidad, commerce). Es el
> **compañero de detalle** de `roadmap-maestro-2026.md`: el maestro es el mapa de alto nivel (tracks A–L por
> horizontes); este baja cada ítem a **estado verificado → entregable → dependencias → esfuerzo → riesgo →
> criterio de aceptación**, y corrige el estado del maestro donde la auditoría lo desmintió.
>
> Convención: documentación y comentarios en español; el admin se ve en español vía es.json. Todo self-host,
> sin servicios pagos (ADR 013). Ejecución por **olas de agentes** (skill `agent-backlog-waves`): el coordinador
> integra lo compartido (es.json, openapi, rutas, config) y corre gates acotados; **el dueño corre la suite
> completa** y despliega por entornos.

---

## 0. Estado real al 100% (lo que la auditoría encontró)

La plataforma está **mucho más madura** de lo que sugería el maestro: hay infraestructura real en código, no
solo documentos. Resumen por madurez:

### 🟢 Sólido y en producción
- **Arquitectura**: 32 bounded contexts logistics + 9 commerce, 4 capas estrictas, outbox transaccional
  idempotente (`SELECT … FOR UPDATE SKIP LOCKED` + lease), UUID v7, CQRS con bus de comandos/consultas.
- **Escala-datos**: particionado `RANGE` real en las 3 tablas calientes (`outbox_messages`,
  `execution_scan_events`, `telemetry_pings`) + `logistics:partitions:manage` mensual; read/write split con
  `sticky` (`config/database.php:150-202`); PgBouncer transaction-pooling; Valkey segmentado por DB lógica.
- **Observabilidad**: endpoint Prometheus propio (`app/Metrics/*`, `/api/metrics` fail-closed), middleware
  global de métricas, heartbeats de scheduler y workers, health-checks programados (`outbox:health`,
  `warehouse:health`, `queue:health`, `replication:lag`), runbooks SLO/HA, reglas Alertmanager + dashboard
  Grafana (stack opcional en `.docker/compose/docker-compose.observability.yml`).
- **Automatización**: outbox pump cada minuto, fanout de reactores, expiraciones/sweeps desatendidos;
  auto-plan (default on, auto-publish off), reconcile-drift detectivo.
- **Calidad/CI**: PHPStan nivel 8 **sin baseline**, Pint estricto, ~1249 archivos de test (~5000 tests), gate
  de cobertura `--min=75` real en CI (`.github/workflows/ci.yml:121`), contract tests con Spectator contra
  `openapi/v1.yaml`, drift de rutas, `composer audit` + `npm audit`, pipeline de 8 jobs con staging en OCI.
- **Optimización de rutas (C1)**: VRP propio decente (Clarke-Wright + 2-opt/Or-opt sobre matriz OSRM real con
  caché), VROOM opcional (opt-in, apagado).
- **Inteligencia nueva (esta sesión)**: **C2 pronóstico de demanda** y **C3 ETA con tráfico** construidos,
  in-house, apagados por flag (ver Track C).
- **Commerce fase 0**: MVP avanzado del write-side; camino crítico catálogo→carrito→orden→pago→factura→envío
  conectado punta a punta por eventos; puente orden-pagada→envío de calidad productiva (anti-corrupción,
  idempotente, multishipping).

### 🟡 Deuda concreta y acotada (no bloquea, importa a volumen)
1. **Retención NO programada** (`routes/console.php:134-139`): los `prune` existen pero están apagados a
   propósito (borran de verdad). A volumen real, outbox/scan_events/telemetry_pings crecen sin poda → las
   particiones DEFAULT e índices engordan hasta degradar inserts/relay. **Riesgo de escala más inmediato.**
2. **Paginación en memoria residual**: `ApiPagination::paginate()` (`app/Http/Support/ApiPagination.php:117-156`)
   materializa la colección completa y hace `array_slice`. ~10 endpoints siguen ese patrón (commerce
   catalog/pricing/promotions, `WarehouseLocationsController:55`, `fleet RespondsWithEnvelope:75`, staff
   messages, carriers/handoff). La mayoría ya usa `envelope()` SQL.
3. **Commerce — 2 huecos para checkout real E2E**: (a) pagos (solo QR BCB incipiente + stub, sin pasarela de
   tarjetas productiva); (b) facturación (`StubTaxDocumentGateway`, falta integración fiscal SIN/SFE Bolivia).
   Secundarios: `promotions` no enganchado al carrito; `search` es read-model Postgres (no motor dedicado);
   commerce queda **fuera de la medición de cobertura** (`phpunit.xml:17-22`) y poco testeado (~2-3/pkg).

### 🔴 Greenfield (casi todo Track C/F + flags + tracing)
- Octane **no adoptado** (decisión consciente documentada, FPM afinado y código ya Octane-safe) — no es deuda,
  es un defer fundado.
- Sin **tracing distribuido** (solo correlación por `request_id` en logs; punto de extensión OTel sin implementar).
- Sin **feature flags runtime** (solo toggles por env).
- Sin **mutation testing** (Infection no existe).
- **C6/C7 (copiloto LLM / búsqueda NL)**: cero cliente LLM en el repo; choca con ADR 013 (pago/privacidad) →
  requiere decisión de arquitectura antes de plantearlo.
- Sin **plataforma de datos/BI** (Track F) ni pronóstico más allá de C2.

---

## Cómo leer cada ítem

`ESTADO` (✅ hecho · 🟡 parcial · 🆕 nuevo · ⛔ bloqueado/decisión) · **Entregable** concreto · **Dep.**
dependencias · **Esfuerzo** (en olas de agentes / coordinador) · **Riesgo** · **Aceptación** (métrica o prueba
que lo da por cerrado).

---

## TRACK A — Rendimiento y escala

### A1 · Read-models y paginación a prueba de volumen — 🟡 (mayoría hecha)
- **Entregable**: migrar los ~10 endpoints que aún usan `ApiPagination::paginate()` (materializa todo) a
  `envelope()` SQL (`LIMIT/OFFSET` + `COUNT`). Empezar por el trait `fleet/RespondsWithEnvelope:75` (arrastra a
  varios), `WarehouseLocationsController:55`, y los 4 de commerce (products/priceLists/prices/promotions).
  Resolver nombres (producto/nodo/seller) **solo de la página**, nunca full-scan cacheado.
- **Dep.**: ninguna. **Esfuerzo**: 1 ola (1 agente, territorio `app/Http` + commerce controllers + fleet trait).
- **Riesgo**: bajo (patrón ya probado en `envelope()`); vigilar que los tests de contrato no cambien shapes.
- **Aceptación**: cero llamadas a `paginate()` que materialicen colección; p95 < 150 ms en esos endpoints con
  10M filas sembradas.

### A2 · Octane — 🟡 (defer fundado, NO pendiente urgente)
- **Estado real**: no adoptado a propósito (`docs/perf/octane-frankenphp-evaluacion.md:3`), FPM afinado, código
  ya Octane-safe (sin fugas `static`, memoizaciones movidas a Valkey+TTL).
- **Entregable**: spike de carga condicionado — solo si un load-test muestra techo de FPM. Warmup + prueba de
  fugas de estado por request.
- **Dep.**: A6 (bench) para decidir con datos. **Esfuerzo**: 1 spike (no ola). **Riesgo**: medio (estado
  compartido entre requests). **Aceptación**: decisión go/no-go con número de req/seg por worker ×3–5 o se
  mantiene FPM con justificación.

### A3 · Retención automatizada de tablas calientes — 🟡 → **PRIORIDAD H1**
- **Entregable**: programar los `prune` existentes (outbox, scan-events, telemetry-pings, audit-log) con sus
  ventanas por env (`OUTBOX_PRUNE_*`, `TELEMETRY_PINGS_RETENTION_DAYS`=60), gateados por un flag maestro
  `RETENTION_ENABLED` (default off hasta que el dueño confirme — **borran de verdad**), `onOneServer` +
  `withoutOverlapping`, en horario valle. Backup verificado antes del primer corte.
- **Dep.**: D3 (backup verificado) recomendado antes de activar. **Esfuerzo**: coordinador (es solo
  `routes/console.php` + flag en config). **Riesgo**: **alto si se activa sin cuidado** (borrado real) → nace
  apagado, dry-run/`--force`, y el dueño elige la fecha del primer corte. **Aceptación**: tamaño de particiones
  DEFAULT y de índices estable semana a semana; lag de relay sin degradar.

### A4 · Réplicas de lectura dedicadas + caché 2 niveles — 🟡
- **Entregable**: rutear ReadModels pesados a réplica (el split ya existe); caché de 2 niveles (Valkey + proceso)
  para los mapas de nombres memoizados. **Dep.**: infra de réplica (HA ola 4 ya tiene standby PG).
- **Esfuerzo**: 1 ola. **Riesgo**: medio (replicación lag → datos stale; ya hay `replication:lag` health).
  **Aceptación**: lecturas pesadas no tocan el primario; p95 de lectura estable bajo carga de escritura.

### A5 · Motor de búsqueda dedicado — 🆕 H2
- **Estado real**: `GlobalSearch` hace `ilike` por tabla (~9 fuentes), mitigado con `pg_trgm` GIN
  (`2026_11_06_000400_add_trigram_search_indexes.php`). Sin ranking full-text ni typo-tolerance.
- **Entregable**: **Meilisearch/Typesense self-host** (CERO CDN, ADR 013), indexado por outbox para
  SKU/pedidos/clientes/ubicaciones; el read-side de `commerce/search` ya es el molde. **Dep.**: ninguna dura.
- **Esfuerzo**: 2 olas (infra + indexadores por contexto). **Riesgo**: medio (nueva pieza de infra).
  **Aceptación**: ⌘K < 50 ms a 1M+ SKU con typo-tolerance; indexación por evento sin lag perceptible.

### A6 · Benchmark continuo + presupuesto de performance en CI — 🆕 H3
- **Entregable**: suite k6 self-host (ya hay `loadtest/`) que falla el PR si un endpoint clave supera su p95;
  datos sintéticos a 10M+/contexto. **Dep.**: D1/D2 (señal). **Esfuerzo**: 1 ola. **Riesgo**: bajo.
  **Aceptación**: PR rojo automático ante regresión de p95.

---

## TRACK B — Automatización de operaciones

**Estado global (auditado)**: reactiva-autónoma en tiempo real; conservadora en decisiones de negocio.

### B1 · Auto-planificación — ✅/🟡
- **Hecho**: dos modos async (ADR 012), auto-crew al publicar, auto-plan default on (`PLANNING_AUTO_PLAN_ENABLED`),
  auto-publish off con `PublishGate`. **Pendiente**: subir confianza del auto-publish (umbral) y medir plan
  auto vs manual. **Esfuerzo**: 1 ola. **Aceptación**: % de planes publicados sin intervención con calidad ≥ manual.

### B2 · Auto-slotting en vivo — 🟡
- **Hecho**: `GetAutoSlottingPlan` + página `AutoSlottingPlanner`. **Pendiente**: cerrar el lazo —
  proponer→aprobar en lote→ejecutar como put-away→medir metros/pick ahorrados; **auto-apply bajo umbral de
  confianza** (opt-in). **Esfuerzo**: 1 ola. **Riesgo**: medio (mueve stock real → aprobación humana por
  defecto). **Aceptación**: movimientos aplicados con ganancia medida > 0.

### B3 · Auto-reposición por forecast — ✅ (umbral) + 🆕 (forecast, esta sesión)
- **Hecho**: `AutoReorderCommand` por umbral (draft, aprobación humana). **Nuevo**: punto de reorden derivado
  del forecast C2 con fallback al umbral (flag `REPLENISHMENT_FORECAST`, off). **Pendiente**: activar en piloto
  por un nodo, medir quiebres evitados. **Aceptación**: menos quiebres de stock sin subir sobre-stock.

### B4 · Reconciliación y backfills autónomos — 🟡
- **Hecho**: comandos idempotentes + reconcile-drift programado (detectivo, nunca ajusta). **Pendiente**: alertar
  solo ante drift que requiere humano (no ruido); panel de drift. **Aceptación**: alertas accionables, falsos
  positivos < umbral.

### B5 · Self-healing de outbox/schedulers — 🟡 → **gap real (hoy solo alerta)**
- **Estado real**: es **alert-only**; el reintento/descarte de dead-letter es manual (botones admin);
  `logistics:outbox:prune` ni siquiera está programado.
- **Entregable**: watchdog que detecta lag/stuck, **redrive automático** con backoff, escalado a dead-letter con
  aviso, y auto-remediación de locks de scheduler (ya hubo bugs: `outbox-scheduler-overlap-lock`). **Dep.**: D1/D2.
- **Esfuerzo**: 1–2 olas. **Riesgo**: medio (redrive mal hecho duplica efectos → idempotencia por `event_id` ya
  protege). **Aceptación**: outbox se recupera solo de un stuck sin intervención; MTTR < X min.

### B6 · Etiquetas y avisos automáticos — ✅/🟡
- **Hecho**: auto-emisión por reactor + cron sweep; 3 reactores de alerta ruteados. **Pendiente**: extender
  evento→acción→aviso a más frentes (ver `roadmap-calificacion-cupones-automatizacion-etiquetas`).

### B7 · Motor de reglas de negocio configurable — 🆕 H2 → **no existe**
- **Estado real**: la reactividad está hardcodeada en `config/logistics-outbox.php` (routes/fanout).
- **Entregable**: que el admin defina "cuando X entonces Y" (umbral, ventana, prioridad) sin deploy, sobre el bus
  de eventos (estilo `magento-style-configuration`). **Dep.**: B5 (base de reactores robusta). **Esfuerzo**: 2–3
  olas. **Riesgo**: alto (poder al admin de disparar acciones → sandbox + simulación + auditoría). **Aceptación**:
  una regla nueva entra en vivo sin deploy y queda trazada.

---

## TRACK C — Inteligencia y optimización

### C1 · VRP avanzado — ✅ base / 🟡 avanzado
- **Hecho**: builtin (Clarke-Wright + 2-opt/Or-opt sobre OSRM), osrm_trip, VROOM opt-in. **Pendiente**: ventanas
  de tiempo, capacidad, habilidades, múltiples depósitos (VROOM configurado + comparador de ahorro ya existe
  `CompareRoutingBackends`). **Esfuerzo**: 1 ola. **Aceptación**: −X% km / −Y% tiempo vs plan manual, medido.

### C2 · Pronóstico de demanda — ✅ construido (esta sesión), apagado por flag
- **Hecho**: `dailyOutflow()` sobre `inventory_movements` → `DemandForecaster` (suavizado exponencial, fallback
  a media simple) → `ForecastSkuDemand` → punto de reorden dinámico en B3; flags `REPLENISHMENT_FORECAST*` (off).
- **Pendiente (evolución)**: estacionalidad (Holt-Winters por semana), por canal, y persistir forecast como
  read model para el admin. **Dep.**: F1 (warehouse de datos) para modelos más ricos. **Aceptación**: MAPE del
  forecast < umbral en SKUs de alta rotación; piloto en un nodo.

### C3 · ETA con tráfico — ✅ construido (esta sesión), apagado por flag
- **Hecho**: `speed_by_hour` en `telemetry_street_stats` + `TrafficAwareRoadDurationEstimator` (OSRM
  `annotations=nodes,duration` → factor histórico por hora, clampeado, fail-open); flag
  `TELEMETRY_ETA_TRAFFIC_AWARE` (off); backfill `telemetry:streets:rebuild-hourly`.
- **Pendiente (evolución)**: dimensión **día-de-semana** (diferida a propósito), y hora progresiva por tramo (no
  solo hora de salida). Alimentar el tracking público (L1) y avisos (I4). **Aceptación**: error de ETA (MAE) menor
  que el ETA geométrico OSRM, medido contra entregas reales.

### C4 · Detección de anomalías — ✅ por reglas
- **Hecho**: off-route en telemetry (`OffRouteEvaluator`, histéresis), `WarehouseAnomalyScanner` (z-score,
  sobre-capacidad, stock envejecido, conteo inconsistente), MisuseAnalyzer. **Pendiente**: fraude de evidencia
  (ADR 021), consumos de combustible atípicos (fleetops), priorización unificada de alertas. **Esfuerzo**: 1 ola.
  **Aceptación**: alertas priorizadas sin ruido; precisión/recall medidos en casos conocidos.

### C5 · Slotting por ABC + afinidad — 🆕 H2
- **Entregable**: ubicar por rotación (ABC ya existe) + co-ocurrencia de picking para minimizar recorrido;
  simular antes de aplicar. **Dep.**: B2 (lazo de slotting), F1 (datos de picking). **Aceptación**: recorrido de
  picking simulado −X% antes de aplicar.

### C6 · Copiloto de operaciones (LLM) — ⛔ **decisión de arquitectura pendiente**
- **Estado real**: cero cliente LLM; ADR 013 prohíbe servicios pagos y la privacidad impide mandar datos de
  cliente afuera. **Opciones**: (a) LLM auto-hospedado (infra GPU, costo), (b) LLM pago con anonimización estricta
  (requiere cambiar/ampliar ADR 013), (c) no hacerlo. **Entregable previo**: un **ADR nuevo** que decida la vía.
  **Hasta ese ADR, NO se construye.** Si se aprueba: asistente sobre ReadModels, el LLM **propone, no decide**.

### C7 · Búsqueda/navegación por lenguaje natural — 🆕 H3
- **Dep.**: A5 (motor de búsqueda) + decisión de C6. **Entregable**: ⌘K entiende "pedidos de hoy sin chofer" →
  consulta estructurada sobre read models. Puede hacerse **sin LLM** con gramática acotada (menor alcance) o con
  LLM (atado a C6).

---

## TRACK D — Observabilidad y confiabilidad

### D1 · Métricas + trazas de la cadena asíncrona — 🟡
- **Estado real**: métricas Prometheus propias OK; **sin tracing distribuido** (solo `request_id` en logs; punto
  de extensión OTel en `app/Observability/Span.php` sin implementar).
- **Entregable**: OpenTelemetry self-host (Tempo/Jaeger), trazar un pedido request→outbox→worker→SAP/FCM con
  spans encadenados; dashboards por contexto. **Esfuerzo**: 2 olas. **Riesgo**: medio (overhead de instrumentación).
  **Aceptación**: traza E2E de un pedido visible; p99 de la cadena async diagnosticable sin leer logs a mano.

### D2 · SLOs vivos + alerting accionable — 🟡
- **Hecho**: SLIs definidos, reglas Alertmanager, health commands. **Pendiente**: presupuesto de error + rutas de
  escalamiento; alertar por síntoma, no por causa. **Aceptación**: una violación de SLO dispara alerta accionable
  con runbook enlazado.

### D3 · Backups verificados + DR drill — 🟡 → **prerrequisito de A3**
- **Hecho**: backup manual completo (`backup:create/verify/restore`). **Pendiente**: verificación periódica
  (restore de prueba en entorno aislado) + runbook DR medido (RTO/RPO). **Esfuerzo**: coordinador + 1 ola.
  **Aceptación**: restore de prueba exitoso programado; RTO/RPO medidos y documentados.

### D4 · Event log de negocio consultable — 🆕 H2
- **Entregable**: timeline inmutable unificado por entidad (pedido/envío/vehículo) para soporte y compliance.
  **Dep.**: outbox (fuente). **Aceptación**: soporte reconstruye la historia de una entidad sin SQL.

### D5 · Feature flags + rollouts graduales — 🆕 → **no existe**
- **Estado real**: solo toggles por env (`when()` en scheduler) + capability-gating del cliente Flutter.
- **Entregable**: **Laravel Pennant** (self-host, sin servicio externo) para flags runtime por usuario/rol/%.
  Habilita prender C2/C3/retención por porcentaje y A/B de algoritmos. **Esfuerzo**: 1 ola. **Riesgo**: bajo.
  **Aceptación**: una feature se prende al 10% de un rol sin deploy.

---

## TRACK E — Hacia microservicios (cuando el volumen lo pida)

### E1 · Telemetry como servicio — ✅/🟡
- **Hecho**: `telemetry-api` + worker + nginx de respaldo, ingesta buffered (429/Retry-After). **Pendiente**:
  cerrar métricas y contrato de red; es el molde para los demás.

### E2 · Bus de eventos sobre red — 🆕 H2 (**prerrequisito de E3/E4**)
- **Entregable**: formalizar el outbox como transporte entre servicios (NATS/Kafka self-host) manteniendo
  idempotencia por `event_id`; API gateway para las puertas. **Esfuerzo**: 2–3 olas. **Riesgo**: alto.
  **Aceptación**: un evento cruza dos servicios por red sin pérdida ni duplicado.

### E3 · Extraer el 2º contexto — 🆕 H2
- **Dep.**: E2 + spike ADR 023 (candidato shipments o execution). **Aceptación**: contexto extraído sin
  reescritura, sin degradar p95.

### E4 · Base por contexto / CDC — 🆕 H3
- **Dep.**: E2/E3 + F1 (CDC). **Aceptación**: un contexto con su propia base y vistas cruzadas por CDC.

---

## TRACK F — Plataforma de datos y analítica (greenfield)

### F1 · CDC → data warehouse self-host — 🆕 H2 (**habilita C2/C3 ricos y F2**)
- **Entregable**: replicar cambios (logical replication/Debezium) a un almacén analítico
  (DuckDB/ClickHouse/Postgres OLAP) separado del transaccional. **Esfuerzo**: 2 olas. **Riesgo**: medio.
  **Aceptación**: el OLAP refleja el OLTP con lag acotado; consultas analíticas no tocan el primario.

### F2 · BI y reporting operativo — 🆕 H2
- **Entregable**: Metabase self-host sobre el warehouse: costo por entrega, cumplimiento de promesa,
  productividad por nodo/chofer; export programado. **Dep.**: F1. **Aceptación**: tablero de negocio vivo.

### F3 · Event sourcing selectivo — 🆕 H3
- **Entregable**: para agregados donde el historial ES el valor (tracking, inventario), "time-travel" general.
  **Dep.**: F1. **Riesgo**: alto (cambio de modelo).

---

## TRACK G — Admin: fluidez y productividad

### G1 · SPA sin recargas — ✅/🟡
- **Hecho**: `->spa()`, fix del ⌘K que recargaba. **Pendiente**: barrer `<a href>`/`window.location` sin
  `wire:navigate` en vistas a mano. **Esfuerzo**: 1 ola. **Aceptación**: cero recargas duras navegando el admin.

### G2 · Cockpits con señal viva + drilldown — 🟡
- **Hecho**: patrón en warehouse/dispatch/numbers, `PendingWorkCounts`. **Pendiente**: extender badges vivos y
  "needs attention" clickeable a todos los frentes. **Aceptación**: cada cockpit tiene señal viva y drilldown.

### G3 · PWA + offline-light — 🆕 H2
- **Entregable**: admin instalable, caché de assets, cola optimista para scanners cuando cae la red. **Dep.**:
  H2 (patrón offline). **Aceptación**: una acción de scanner sobrevive un corte de red.

### G4 · Accesibilidad AA — 🆕 H2
- **Entregable**: barrido labels/teclado/contraste (Sonar ya marca algunos: S6853/S1082). **Aceptación**: WCAG AA
  en las pantallas núcleo.

### G5 · Command palette total — 🆕 H2
- **Entregable**: ⌘K sobre A5 + **acciones** (crear conteo, reprogramar pedido) desde teclado. **Dep.**: A5.

---

## TRACK H — App móvil (Flutter) y trabajo de campo

### H1 · Paridad scan-first app↔admin — 🟡
- **Hecho**: resolve→put-away/count/pick por HTTP, actor desde token, tiempo real Soketi. **Pendiente**: cerrar
  picking y cycle-count en la app con el UX fluido del admin. **Esfuerzo**: trabajo app + endpoints puntuales.
  **Aceptación**: picking/cycle-count completos desde la app.

### H2 · Offline-first real — 🆕 H2
- **Entregable**: cola de escaneos + sync idempotente por `Idempotency-Key` (ya hay dedupe HTTP). **Aceptación**:
  operar sin señal y reconciliar sin duplicar.

### H3 · Smartwatch + widgets — 🆕 H3
- Factible por fases, trabajo cliente (`smartwatch-widgets-roadmap`); backend sin trabajo en Fase 1.

---

## TRACK I — Integraciones y ecosistema

### I1 · SAP más profundo pero desacoplado — 🟡
- Todo por outbox/connector (ADR 002/022). Ampliar catálogo de eventos salientes + conciliación de respuestas,
  fire-and-forget; trazar cada intento (D1). **Aceptación**: cada intento SAP trazado y conciliado.

### I2 · Transportistas y canales — 🟡
- Carriers/hubs existen (carrier_id/name a veces null); cerrar estados y tarifas. Canales por `X-Customer-Id`
  ya definidos. **Aceptación**: estado de carrier end-to-end.

### I3 · Marketplace / dropship / C2C — 🟡
- Fase 0+1 hechas (sellers OWNED/FBD/DROPSHIP, ADR 017). Seguir `marketplace-dropship-roadmap` y
  `roadmap-ecommerce-b2b-b2c-c2c`.

### I4 · Notificaciones omnicanal con plantillas — 🆕 H2
- FCM/Telegram/email/SMS existen; motor de plantillas + preferencias por cliente + ETA predictivo (C3) en el
  aviso. **Dep.**: C3. **Aceptación**: aviso con ETA real, plantilla por canal, respetando preferencias.

---

## TRACK J — Seguridad, privacidad y cumplimiento

- **J1 🟡 H1** · PII y alcance endurecidos (ya hay `order.scope`, city-scope, 2FA/OTP, ADR 021). Barrido
  periódico de fugas de PII. **Aceptación**: scanner de PII en CI sin hallazgos nuevos.
- **J2 🟡 H2** · Secretos + rotación: vault self-host, fuera de `.env` plano (manteniendo `works-on-fresh-docker`).
- **J3 🆕 H2** · Pentest + hardening continuo: `/security-review` en el pipeline; headers/CSP ya cerrados.
- **J4 🆕 H3** · Cumplimiento y retención (borrado, derecho al olvido para C2C).

---

## TRACK K — Calidad y DX

- **K1 🟡 H1** · Cobertura hacia 95% sobre el residual genuino (pcov primero; el grep sobreestima el 0%). **Ojo**:
  `packages/commerce` está **fuera** de `phpunit.xml` → primero **incluir commerce en la medición** y subir sus
  tests (hoy ~2-3/pkg). **Aceptación**: cobertura real reportada incluyendo commerce; núcleo ≥ 85%.
- **K2 🆕 H2** · **Mutation testing (Infection)** en contextos núcleo (hoy NO existe) — el 75% de líneas no
  garantiza calidad de aserciones, y hay muchos `CoverageXxxTest` escritos para el número. Contract tests
  (Spectator) ya existen. **Aceptación**: MSI (mutation score) ≥ umbral en inventory/shipments/execution.
- **K3 🟡 H1** · CI verde en una pasada (`ci-quality-gates-playbook`, memoria 4G, serial sin `--parallel`).
- **K4 🆕 H2** · Entornos de preview por rama (staging ya en OCI).
- **K5 🆕 H2** · Generadores/plantillas (skill `bounded-context` + artisan make para contexto/CRUD/ReadModel).

---

## TRACK L — Cliente final y autoservicio

- **L1 🟡 H1** · Tracking público embebible (`/track/embed/{ref}` sin PII) → enriquecer con ETA C3 y estados
  legibles. **Dep.**: C3.
- **L2 🆕 H2** · Portal de autoservicio (reprogramar, elegir ventana, calificar). **Aceptación**: baja de
  llamadas a soporte medible.
- **L3 🆕 H3** · C2C / envíos entre personas (`roadmap-ecommerce-b2b-b2c-c2c`).

---

## TRACK M — Commerce fase 0 → 1 (checkout real end-to-end)

**Por qué es su propio track**: la auditoría mostró que fase 0 es un MVP avanzado conectado punta a punta por
eventos; lo único que separa de un canal vendible son 2 integraciones externas concretas.

- **M1 🔴 H1 — Pasarela de pago productiva.** Hoy solo QR BCB incipiente (`QrBcbPaymentGateway`) + `StubPaymentGateway`.
  **Entregable**: gateway productivo (tarjetas + QR real) implementando el puerto de `payments`; webhooks de
  captura/fallo/reembolso por outbox. **Riesgo**: alto (dinero, idempotencia, conciliación). **Aceptación**: un
  pago real captura → `payments.captured` → orden pagada → envío creado, idempotente.
- **M2 🔴 H1 — Emisor fiscal real (SIN/SFE Bolivia).** Hoy `StubTaxDocumentGateway`. **Entregable**: integración
  de facturación electrónica boliviana implementando el puerto de `invoicing`; fire-and-forget por outbox con
  reintentos. **Riesgo**: alto (normativo). **Aceptación**: factura válida emitida al pagarse la orden.
- **M3 🟡 H1 — Promotions enganchado al carrito/checkout.** `EvaluatePromotions` existe pero no se ve cableado al
  carrito. **Entregable**: aplicar promociones en `cart`/`orders`. **Aceptación**: una promoción activa modifica
  el total del carrito.
- **M4 🟡 H2 — Endurecer tests de payments/orders/invoicing** e **incluir commerce en cobertura** (ver K1).
- **M5 🟡 H2 — Search de commerce a motor dedicado** (converge con A5).

---

## Secuencia ejecutable — próximas olas (orden recomendado)

El orden maximiza valor y minimiza riesgo. Cada ola = agentes en paralelo por package disjunto + integración del
coordinador + gates acotados; el dueño corre la suite y despliega.

### Ola 1 — "cimientos que pagan ya" (H1, bajo riesgo)
1. **A3 retención** (coordinador: `routes/console.php` + flag; nace apagada) **tras D3** (verificar backup).
2. **A1 paginación residual** → SQL (1 agente).
3. **D5 feature flags (Pennant)** (1 agente) — habilita prender C2/C3/retención por porcentaje con seguridad.
4. **Activar C2/C3 en piloto** detrás de flags (medición, sin construir nada nuevo).
- **Criterio de cierre**: retención corriendo sin crecer tablas; cero `paginate()` materializador; flags vivos;
  C2/C3 medidos en un nodo/ciudad piloto.

### Ola 2 — "ver y sanar" (H1→H2)
5. **D1 tracing distribuido** (OTel self-host) + **D2 alerting accionable**.
6. **B5 self-healing de outbox** (redrive automático) — apóyate en D1.
7. **K1+K2** incluir commerce en cobertura + Infection en el núcleo.
- **Criterio**: traza E2E de un pedido; outbox se recupera solo; MSI ≥ umbral en 3 contextos núcleo.

### Ola 3 — "checkout vendible" (H1, alto valor de negocio)
8. **M1 pasarela de pago** + **M2 emisor fiscal** (olas separadas, alto cuidado) + **M3 promotions→carrito**.
- **Criterio**: pago real → factura → envío, end-to-end, idempotente, con tests.

### Ola 4+ — "inteligencia y datos" (H2)
9. **F1 CDC→warehouse** + **F2 BI** → habilita **C2 estacional / C3 día-semana / C5 slotting**.
10. **A5 búsqueda dedicada** → **G5/C7**. **C1 VRP avanzado**. **B7 motor de reglas**.

### Horizonte lejano (H3)
11. **E2 bus de red → E3/E4** (microservicios cuando el volumen lo pida). **C6 copiloto LLM** (solo tras ADR).
    **A6 bench en CI**. **F3 event sourcing**.

**Dependencias duras**: A3 ← D3 · C2/C3 ricos ← F1 · B5/D2 ← D1 · E3/E4 ← E2 · A5 → G5/C7 · I4/L1 ← C3 ·
C6 ← ADR nuevo.

---

## Gobernanza (cómo se ejecuta cada ola)

- **Mapear con `Explore` primero**, fijar contratos cross-package en el brief, territorios disjuntos; el
  coordinador integra lo compartido (es.json, openapi, rutas, config). Skill `agent-backlog-waves`.
- **Terminado = tests verdes + PHPStan 8 + Pint + verificación real contra containers** (regla dura `CLAUDE.md`).
  El dueño corre la suite completa; el coordinador, gates acotados (`owner-runs-full-suite`).
- **Nada destructivo en DB**: aditivo e idempotente; backup antes de lo riesgoso; retención/poda nacen apagadas
  con dry-run + `--force` y el dueño elige la fecha del primer corte.
- Cada automatización nace **idempotente, con dry-run, flag y traza**; humano en el lazo solo ante riesgo.
- Cada fase cerrada actualiza su roadmap de detalle y deja memoria del "porqué".

---

### Apéndice — relación con los roadmaps y ADRs existentes

Este documento aterriza `roadmap-maestro-2026.md` con el estado real de dic 2026. Los roadmaps de detalle por
tema se mantienen (`roadmap-alta-disponibilidad-escala`, `roadmap-estructura-escalabilidad`,
`roadmap-almacenes-importaciones`, `roadmap-3d-maps-graphics`, `roadmap-ecommerce-b2b-b2c-c2c`,
`roadmap-modelo-operativo-fulfillment`, `roadmap-calificacion-cupones-automatizacion-etiquetas`,
`marketplace-dropship-roadmap`, `roadmap-admin-redesign-fase2-dic16`, `roadmap-admin-facil-mobile-dic15`) y
respeta los ADRs vigentes (001 monolito modular, 002/022 SAP desacoplado, 008 DDD/CQRS/outbox, 009/013 OSM
self-host sin pago, 017 marketplace, 021 evidencia, 023 spike de extracción). Toda fase que cambie una decisión
de arquitectura —señaladamente **C6 (copiloto LLM)**— nace con su propio ADR.
