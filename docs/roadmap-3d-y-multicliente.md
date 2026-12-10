# Roadmap — Expansión 3D inmersiva + escala multicliente simultáneo

> Objetivo del dueño: "mejorar mucho más y expandir el proyecto, alucinar más con el 3D, y escalar con
> múltiples clientes en simultáneo". Este roadmap NO repite lo ya cubierto en
> [`roadmap-alta-disponibilidad-escala.md`](roadmap-alta-disponibilidad-escala.md) (Octane, réplicas de
> lectura CQRS, Valkey Sentinel, PG standby) ni en
> [`roadmap-estructura-escalabilidad.md`](roadmap-estructura-escalabilidad.md). Se apoya en ellos y agrega
> dos frentes nuevos: **(A) 3D inmersivo** y **(B) multicliente real (multi-tenant + concurrencia a escala)**.

## 0. Decisión de arranque — qué significa "múltiples clientes en simultáneo"

Hay dos lecturas, y el roadmap cubre ambas porque se complementan:

- **Multi-tenant (SaaS):** varias empresas/operadores logísticos usando la MISMA plataforma, con datos
  aislados entre sí. Hoy el modelo ya tiene `sellers` (OWNED/FBD/DROPSHIP, ADR 017) y `carrier_id`/`city`
  como ejes de alcance, pero NO hay un `tenant_id` de primer nivel que aísle todo. Esto es producto nuevo.
- **Concurrencia a escala:** muchos usuarios/dispositivos pegándole a la vez (choferes, preparadores,
  tiendas, tracking público), millones de registros, procesos transaccionales en paralelo. Esto es la meta
  arquitectónica ya declarada (CQRS + outbox + UUIDv7) y se profundiza aquí.

> **DECISIÓN TOMADA (2026-12-10):** objetivo = **single-tenant Dismac, aguantar mucha más carga**. Por lo
> tanto la **Ola B1 (multi-tenancy) queda POSPUESTA** (se retoma solo si aparece demanda de vender como SaaS)
> y el frente B arranca por **B2 (concurrencia)**. Arranque de construcción: **A1+A2 (3D) ‖ B2 (concurrencia)
> en paralelo**, equipos/agentes en territorios disjuntos.

---

## FRENTE A — 3D inmersivo ("alucinar más")

Estado actual (memoria `warehouse-truck-3d-visualization`): gemelo 3D del almacén con cajas reales por bin,
camión 3D con empaque sugerido, editor por plantillas/chips, import Excel/CSV, cámara acotada, armarios.
Three.js self-host (CERO CDN), InstancedMesh, ciclo SPA. Base sólida — ahora se lleva a "wow".

### Ola A1 — Realismo y legibilidad (rápida, alto impacto visual)
- **Iluminación y materiales PBR:** luz ambiental + direccional con sombras suaves (shadow maps), materiales
  con `metalness`/`roughness` por tipo de elemento (rack metálico vs armario vs caja de cartón), y un piso
  con textura de concreto/grilla. Hoy los materiales son planos.
- **Etiquetas flotantes legibles (CSS2DRenderer):** código de bin, % de ocupación y nombre+SKU del contenido
  (regla `product-labeling-rules`: nunca "bulto"), en billboards que siempre miran a la cámara y se ocultan
  por distancia (LOD de texto) para no saturar.
- **Mini-mapa y brújula:** un overlay 2D del layout con la posición/ángulo de la cámara; clic en el minimapa
  teletransporta la vista. Resuelve el "me pierdo en el 3D".
- **Code review visual:** verificación REAL por smoke (abrir la página, capturar), no solo tests.

### Ola A2 — Interacción y heatmaps operativos (el 3D deja de ser una maqueta y pasa a ser un cockpit)
- **Click-to-inspect:** clic en un bin/caja abre un panel lateral (Livewire `$wire`) con su contenido real,
  última reposición, picks pendientes. Raycasting sobre los InstancedMesh.
- **Capas de calor (data-driven):** colorear bins por ocupación, por rotación (A/B/C del picking), por
  antigüedad de stock, por temperatura de demanda. Toggle de capas. Esto convierte el gemelo en herramienta
  de decisión de slotting, no solo visual.
- **Ruta de picking animada:** dibujar el recorrido óptimo del preparador dentro del almacén (reusar la
  lógica de orden por cercanía de `routing-geo-rule`) como una línea que se recorre paso a paso.
- **Timeline / "time-travel":** un slider que reproduce el estado del almacén a lo largo del día (entradas,
  picks, reposiciones) leyendo del event store / outbox. Muy demostrable.

### Ola A3 — Camión 3D como herramienta de carga real
- **Secuencia de carga animada:** el `TruckLoadPlanner` ya emite posiciones x,y,z + overflow; animar la
  secuencia de carga (qué entra primero, LIFO por orden de entrega) y resaltar lo que no entra con el motivo.
- **Validación de estiba:** reglas de apilado (peso arriba de frágil, eje de carga, centro de gravedad) con
  avisos visuales. Alto valor para flota propia (memoria `fleetops-context`).
- **Multi-parada:** colorear cajas por parada de la ruta del día para que el chofer vea el orden de descarga.

### Ola A4 — Accesibilidad del 3D (mobile + web + inmersivo)
- **WebXR opcional:** modo "walk-through" del almacén en VR/AR para capacitación y para recorrer un CD nuevo
  antes de construirlo. Three.js ya soporta WebXR; es aditivo.
- **Rendimiento a escala de CD grande:** frustum culling + LOD de geometría (cajas lejanas como cubos
  simples), instancing por tipo, y presupuesto de draw calls medido. Un CD de 25×40 con miles de bins debe
  mantener 60fps.
- **Export/compartir:** snapshot PNG y un modo embebible (como el iframe de tracking,
  `public-tracking-embed-iframe`) para pantallas de control.

> **Riesgo transversal del 3D:** la regla CERO CDN (memoria `distrack-rebrand-no-cdn`) obliga a self-hostear
> texturas, fuentes de etiquetas y cualquier asset nuevo. Presupuestar el peso del bundle.

---

## FRENTE B — Multicliente simultáneo (multi-tenant + concurrencia)

### Ola B1 — Multi-tenancy de primer nivel (SOLO si la decisión 0 es SaaS)
- **Eje `tenant_id` (UUIDv7) en todo:** columna en las tablas raíz de cada bounded context, resuelto desde
  el token (no del cliente), con un `EnsureTenantScope` middleware espejo de `EnsureCarrierScope`/`order.scope`.
  Aislamiento por fila (row-level) primero; particionado/by-schema solo si el volumen lo pide.
- **Aislamiento verificado:** test de que ningún query cruza tenants (como `TestDatabaseIsolationTest` vigila
  la DB de dev). Esto es P0 de seguridad: una fuga entre tenants es catastrófica.
- **Branding por tenant:** el rebrand ya es configurable (DisTrack, paleta); extenderlo a logo/colores/dominio
  por tenant (config estilo Magento, memoria `magento-style-configuration`).
- **Planes y límites por tenant:** cuotas (envíos/mes, usuarios, almacenes), feature flags por tenant en
  `AppConfig`. Base para cobrar.
- **Onboarding self-service:** alta de tenant idempotente (seeders de datos base, roles, nodos iniciales).

### Ola B2 — Concurrencia y rendimiento a escala (aplica siempre)
- **Octane + réplicas de lectura:** cerrar lo que ya arrancó `roadmap-alta-disponibilidad-escala.md` (olas
  runtime). CQRS ya separa lectura/escritura (`read-write-splitting-laravel`); enrutar el QueryBus a réplicas
  y el CommandBus al primario. Octane-safety: cuidado con estáticas memoizadoras (memoria
  `octane-safety-static-memoization`) — fuga entre requests.
- **Caché de lecturas por tenant/ciudad:** Valkey con claves namespaced por tenant; invalidación por evento
  del outbox (ya hay patrón, `perf-scale-and-mail`). Nunca cachear objetos de dominio, solo su forma
  primitiva (regla dura `project-rules`).
- **Outbox a escala horizontal:** el pump ya usa `FOR UPDATE SKIP LOCKED` + lease idempotente por `event_id`;
  dimensionar workers por partición, métricas de lag, y dead-letter visible en admin. Vigilar el mutex del
  scheduler (`outbox-scheduler-overlap-lock`).
- **Particionado de tablas calientes:** `shipments`, `tracking_records`, `execution_deliveries` por rango de
  fecha (y por tenant si B1). Índices parciales ya probados (outbox). Postgres declarative partitioning.
- **Sockets a escala:** Soketi por dimensión de canal (memoria `realtime-sockets-architecture`); medir
  conexiones concurrentes, evaluar cluster de Soketi o migrar a un bus dedicado si pasa de ~10k conexiones.
- **Idempotencia y concurrencia optimista:** `Idempotency-Key` ya está; agregar versión optimista a agregados
  con alta contención (ej. cupos de despacho, `dispatch-calendar-municipality`) para evitar sobreventa bajo
  carga (hoy hay chequeo en aplicación sin índice único en algunos lugares — ver `carrier-scope-and-trips`).

### Ola B3 — Observabilidad y operación a escala
- **Tracing distribuido:** OpenTelemetry por request y por mensaje de outbox (correlación `event_id`), para
  ver el camino comando→evento→reactor→SAP. Hoy el debugging cross-context es a ciegas.
- **Métricas de negocio en vivo:** la Torre de Control (`cockpit-control-tower`) alimentada por read models
  materializados que se refrescan por evento, no por polling. SLA por tenant/ciudad.
- **Carga y caos:** suite de load testing (k6) por endpoint caliente y un game-day de fallo de réplica/worker.
  Medir p99 bajo N tenants concurrentes. Es la única forma de validar "millones de registros" de verdad.
- **Backfills seguros:** todo reconciliador idempotente con dry-run (`reconcile-backfill-commands`); a escala,
  por chunks y por tenant.

### Ola B4 — Extracción a microservicios (cuando el volumen lo justifique, ADR 001/008)
- No partir antes de tiempo. Candidatos naturales por carga: **telemetry** (ya tiene servicio aparte,
  `telemetry-service-unit`), **tracking público**, **notifications**. Extraer = mover el package + poner el
  outbox/CQRS sobre transporte de red, no reescribir.
- Contratos ya versionados en `openapi/v1.yaml`; agregar contratos de eventos versionados (schema registry)
  para el bus entre servicios.

---

## Secuencia recomendada (y por qué)

1. **A1 + A2** primero: impacto visible inmediato, bajo riesgo, no toca dominio. Vende la plataforma.
2. **B2** en paralelo (equipo distinto): concurrencia es la base para cualquier cliente serio; cierra lo que
   ya empezó el roadmap de HA.
3. **Decisión 0** → si SaaS, **B1** (tenancy) antes de sumar clientes reales; es P0 de seguridad.
4. **A3 + B3** después: profundidad operativa y observabilidad.
5. **A4 + B4** cuando el volumen y la demanda de clientes lo pidan.

## Reglas que no se negocian en todas las olas
- Terminado = tests verdes + PHPStan 8 + Pint + verificación real contra containers (regla `project-rules`).
- Sin docker salvo pedido; migraciones aditivas e idempotentes; sin UUID en admin; CERO CDN; productos
  nombre+SKU; alcance desde el token; comentarios en español, admin en inglés vía `es.json`.
- Construcción por olas de agentes en territorios disjuntos (skill `agent-backlog-waves`), dueño único de
  `openapi/v1.yaml` y `es.json`, el dueño corre la suite completa.
