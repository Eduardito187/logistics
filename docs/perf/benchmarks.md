# Benchmarks de carga (P1.1)

El objetivo declarado de la plataforma es dar **respuestas rápidas sobre millones de registros con
procesos transaccionales en simultáneo** (ver `CLAUDE.md` → "Arquitectura objetivo" y
`docs/adr/008-ddd-cqrs-uuidv7-outbox.md`). Este harness existe para **medir** esa afirmación de forma
reproducible, en vez de darla por supuesta.

Son comandos Artisan `perf:bench-*` de laboratorio: siembran datos marcados, cronometran los caminos
calientes reales y los reportan con percentiles. **No son lógica de negocio** y **no corren solos** (no
están en el scheduler): los lanza una persona a mano.

> Los resultados de este documento los completa quien corre los benchmarks: el harness no trae números
> horneados.

## Reglas de seguridad (leer antes de correr)

- **Opt-in y dry-run por defecto.** Sembrar y limpiar **no escriben nada** sin `--force`. Sin `--force`
  solo se imprime el plan (cuántas filas se insertarían / borrarían).
- **Vetado en producción.** Cualquier `perf:bench-*` se niega a correr si `APP_ENV=production`.
- **Aditivo e idempotente.** La siembra es "hasta N": cuenta lo ya sembrado y solo inserta lo que falta
  para llegar a `--rows`. Correrla dos veces no duplica nada.
- **Marcado y limpiable.** Toda fila sembrada queda identificada por una marca `perf-bench` (ver la
  tabla de abajo). `--cleanup --force` borra **solo** esas filas; nunca toca datos reales.
- **Riesgo de volumen.** `--rows=1000000` en la base de **desarrollo** deja ~1M de filas por escenario.
  No es destructivo, pero ocupa espacio y memoria. Dejá siempre el dataset limpio al terminar
  (`--cleanup --force`). Hacé un backup antes si la base de dev tiene algo que te importe
  (`php artisan backup:create`).

Todo corre **dentro del contenedor** (nunca el PHP del host):

```bash
docker compose exec -T app php artisan perf:bench-shipments ...
```

## Escenarios

| # | Comando | Mide | Query/camino real (archivo:línea) | Marca de limpieza |
|---|---------|------|-----------------------------------|-------------------|
| a | `perf:bench-shipments` | Latencia del listado de envíos paginado por keyset (read-side CQRS) | `DbShipmentListReader::listKeyset()` — `packages/logistics/shipments/src/Infrastructure/ReadModel/DbShipmentListReader.php:52` | `shipments.source = 'perf-bench'` (+ sus `shipment_lines`) |
| b | `perf:bench-outbox` | Throughput del drenaje del outbox (SKIP LOCKED + lease) | `EloquentOutboxStore::pullBatch()` — `packages/logistics/outbox/src/Infrastructure/Persistence/Eloquent/EloquentOutboxStore.php:46` (lo invoca `EnqueueOutboxBatch`, que es el `logistics:outbox:pump`) | `outbox_messages.aggregate_type = 'perf-bench'` |
| c | `perf:bench-telemetry` | Latencia de la traza de un vehículo sobre `telemetry_pings` (read model de alto volumen) + throughput de ingesta | `EloquentPingRepository::track()` — `packages/logistics/telemetry/src/Infrastructure/Persistence/Eloquent/Repository/EloquentPingRepository.php:88` | `telemetry_pings.vehicle_id LIKE 'PERF-VEH-%'` |

Notas de fidelidad:

- **(a)** y **(c)** resuelven del contenedor **el mismo contrato que usa la aplicación**
  (`ShipmentListReader` → `DbShipmentListReader`, `PingRepository` → `EloquentPingRepository`), así que
  miden exactamente la query de producción. El listado se acota al dataset `perf-bench` con el filtro
  **real** `source`, de modo que nunca lee filas de producción.
- **(b)** reproduce la consulta de `pullBatch` **acotada a los mensajes `perf-bench`** (por
  `aggregate_type`), con el mismo `SELECT ... FOR UPDATE SKIP LOCKED` + UPDATE de lease dentro de una
  transacción. Se hace así a propósito para que el benchmark **no tome ni "arriende" eventos reales** del
  outbox. No ejecuta el I/O externo del despacho (eso es trabajo de los workers y de destinos externos,
  fuera del alcance de la afirmación de throughput del pull).

## Cómo correr cada escenario

El patrón es el mismo en los tres: `--seed --force` para sembrar (y medir), sin flags para medir sobre
lo ya sembrado, `--cleanup --force` para borrar.

### (a) Listado de envíos

```bash
# Sembrar 1M envíos (con su línea de producto) y medir 200 páginas de 50:
docker compose exec -T app php artisan perf:bench-shipments --rows=1000000 --seed --force

# Medir de nuevo sobre lo ya sembrado (ajustando el tamaño/cantidad de páginas):
docker compose exec -T app php artisan perf:bench-shipments --pages=500 --page-size=50

# Limpiar:
docker compose exec -T app php artisan perf:bench-shipments --cleanup --force
```

### (b) Pump del outbox

```bash
# Sembrar 1M mensajes pendientes y medir el drenaje en lotes (default = config pump.batch):
docker compose exec -T app php artisan perf:bench-outbox --rows=1000000 --seed --force

# Medir con un tamaño de lote distinto (repetible: reinicia el lease de las filas perf-bench):
docker compose exec -T app php artisan perf:bench-outbox --batch=2000

# Limpiar:
docker compose exec -T app php artisan perf:bench-outbox --cleanup --force
```

### (c) Telemetría (traza + ingesta)

```bash
# Sembrar 1M pings en 50 vehículos sobre 24h y medir 200 trazas:
docker compose exec -T app php artisan perf:bench-telemetry --rows=1000000 --vehicles=50 --hours=24 --seed --force

# Medir de nuevo:
docker compose exec -T app php artisan perf:bench-telemetry --samples=500 --hours=24

# Limpiar:
docker compose exec -T app php artisan perf:bench-telemetry --cleanup --force
```

Parámetros comunes: `--rows` (tamaño objetivo del dataset, default 100000), `--force` (escribir de
verdad), `--seed` (sembrar antes de medir), `--cleanup` (borrar y salir).

## Objetivos iniciales (propuesta)

Estos son **objetivos de arranque** para interpretar los resultados, no SLAs contractuales. Ajustar tras
la primera corrida con datos reales de la máquina.

| Escenario | Métrica | Objetivo inicial p95 | Objetivo inicial p99 |
|-----------|---------|----------------------|----------------------|
| (a) Listado de envíos (página de 50, keyset) | Latencia de página | < 50 ms | < 120 ms |
| (b) Pump del outbox (lote de 1000) | Latencia por lote | < 150 ms | < 400 ms |
| (b) Pump del outbox | Throughput de drenaje | ≥ 10.000 msg/s | — |
| (c) Traza de vehículo (ventana 24h, ~N/vehículos pings) | Latencia de `track()` | < 60 ms | < 150 ms |
| (c) Ingesta de pings | Throughput de INSERT | ≥ 20.000 filas/s | — |

Racional: la paginación keyset y la traza por índice compuesto deben ser **sublineales** respecto del
volumen (se apoyan en índices B-tree / partition pruning), así que su p95 no debería degradarse al pasar
de 100k a 1M filas. El pump se mide como throughput porque su razón de ser es drenar en paralelo sin
head-of-line blocking.

## Registro de resultados

Completar una fila por corrida (indicar entorno/hardware). La siembra reporta además el throughput de
inserción (filas/s) de cada escenario.

### (a) Listado de envíos — `listKeyset()`

| Fecha | Entorno (CPU/RAM/PG) | Filas | Página | p50 | p95 | p99 | Notas |
|-------|----------------------|-------|--------|-----|-----|-----|-------|
|       |                      |       |        |     |     |     |       |

### (b) Pump del outbox — `pullBatch()`

| Fecha | Entorno | Filas | Lote | p50/lote | p95/lote | p99/lote | Throughput (msg/s) | Notas |
|-------|---------|-------|------|----------|----------|----------|--------------------|-------|
|       |         |       |      |          |          |          |                    |       |

### (c) Telemetría — `track()` + ingesta

| Fecha | Entorno | Filas | Vehículos | Ventana | p50 track | p95 track | p99 track | Ingesta (filas/s) | Notas |
|-------|---------|-------|-----------|---------|-----------|-----------|-----------|-------------------|-------|
|       |         |       |           |         |           |           |           |                   |       |
