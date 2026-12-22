<?php

declare(strict_types=1);

use App\Observability\Heartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations\ReleaseExpiredPickReservations;

/**
 * Zona horaria operativa del negocio para las tareas programadas (fecha operativa en America/La_Paz).
 * Se define con guarda porque en la suite de tests el archivo de rutas de consola se incluye más de una
 * vez (un `const` a nivel de archivo lanzaría "already defined"); `define()` guardado es idempotente.
 */
if (!defined('SCHEDULE_TIMEZONE')) {
    define('SCHEDULE_TIMEZONE', 'America/La_Paz');
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tareas programadas de la plataforma logística
|--------------------------------------------------------------------------
|
| El servicio `scheduler` (ver docker-compose) corre `schedule:work` siempre
| encendido, así que estas definiciones son la fuente de verdad del cron de la
| plataforma. Todo I/O externo (SAP, FCM, email, SMS, transportistas) sale por
| el outbox; estas tareas son los workers que lo drenan y los barridos de
| estado. Se corren en background y sin solaparse para que una corrida lenta no
| pise a la siguiente.
|
*/

// Relay del outbox: despacha a sus destinos externos el lote de mensajes
// pendientes. Es el latido del sistema asíncrono; por eso corre cada minuto.
// Pump del outbox: toma el lote pendiente (FOR UPDATE SKIP LOCKED + lease) y encola un job por mensaje
// a las colas always-on (outbox/notifications), que despachan el I/O externo EN PARALELO. Reemplaza al
// despacho inline/secuencial (que capaba a ~100 msg/min y sufría head-of-line blocking). El comando
// sincrónico `logistics:outbox:relay` queda disponible como herramienta manual/fallback.
// El pump del outbox NO usa withoutOverlapping A PROPÓSITO: tiene su PROPIO control de concurrencia en la base
// —el pull del store es FOR UPDATE SKIP LOCKED + lease (ver EnqueueOutboxBatch / EloquentOutboxStore)— diseñado
// para que VARIOS pumps corran a la vez sin pisarse ni duplicar. El mutex del scheduler era redundante y el
// ÚNICO punto de falla: si un pump se mataba a mitad (deploy, OOM, suspensión), el lock quedaba colgado en
// Valkey (TTL por defecto 24 h) y el scheduler SALTABA el pump cada minuto → el outbox se congelaba por horas
// (eventos Pendientes, 0 intentos). Sin ese mutex, el pump corre CADA minuto sin excepción y NO se puede
// congelar: es el latido crítico y debe ser imparable. (Los demás latidos de abajo SÍ usan withoutOverlapping
// con expiración corta porque no tienen lease propio; además el entrypoint limpia mutex colgados en cada boot.)
Schedule::command('logistics:outbox:pump')
    ->everyMinute()
    ->runInBackground();

// Reconciliación hacia SAP: reintenta SOLO los traspasos Failed cuyo backoff venció
// (lotes chicos, idempotente por event_id). Nunca toma los Pending: los traspasos
// nuevos los empuja únicamente el reactor del outbox (sin doble envío).
Schedule::command('logistics:sap:dispatch-transfers')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Avisos fire-and-forget a SAP: re-encola en la cola `sap` los avisos Pending/Failed
// con intentos < máximo y backoff vencido (lote chico, fuera de transacción). No
// habla con SAP: el envío lo hace el job; agotados los intentos se dejan Failed.
Schedule::command('logistics:sap:retry-notifications')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Ingesta de pedidos desde Magento: trae los pedidos pendientes y los recibe en
// la plataforma. Sin credenciales el lector stub no trae nada, así que es seguro
// dejarlo programado en todos los entornos.
Schedule::command('logistics:shipments:pull-magento')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Alertas de documentos de flota próximos a vencer / vencidos (P1-FLT-04): barre la
// flota una vez al día y, si hay documentos dentro de la ventana de alerta (umbral
// configurable en settings), emite el resumen por el outbox para que notificaciones
// avise al supervisor. A las 07:00, antes del arranque operativo del día.
Schedule::command('logistics:fleet:document-alerts')
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->runInBackground();

// OLA III (customs, F2): barre a diario las entradas en depósito transitorio y, si algún plazo del régimen
// cae dentro de la ventana (default 15 días) o ya venció, emite el resumen al outbox para avisar al supervisor.
Schedule::command('logistics:customs:deadline-alerts')
    ->dailyAt('07:05')
    ->withoutOverlapping()
    ->runInBackground();

// Expiración de órdenes comerciales impagas (ADR 020): cancela las órdenes Pending cuya ventana por
// método de pago venció (qr_bcb 6h / card 12h / bank_transfer y cash 24h / default; configurable por
// env en config/commerce.php), liberando así el cupo reservado. source='cron', reason='unpaid_timeout'.
Schedule::command('commerce:orders:expire-unpaid')
    ->everyFifteenMinutes()
    ->withoutOverlapping(14)
    ->runInBackground();

// Expiración de reservas de promesa vencidas: expira las promesas cuya ventana de reserva caducó y
// libera el cupo que habían tomado en capacity. Corre cada minuto —como el relay del outbox— para que
// ningún cupo quede retenido por una reserva abandonada por el canal.
Schedule::command('logistics:promise:expire-reservations')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Foto histórica diaria de los KPIs de la Torre de Control (para la variación ▲/▼ de los mosaicos). A
// las 23:55 (hora de plataforma), con los conteos del día ya consolidados. Idempotente por métrica+fecha.
Schedule::command('cockpit:metrics:snapshot')
    ->dailyAt('23:55')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Auto-planificador NOCTURNO (Ola 0): planifica el día siguiente (America/La_Paz) a la hora configurada
// (PLANNING_AUTO_PLAN_AT, 21:00 por defecto). Solo encola la corrida; el cálculo pesado lo hace el worker.
// Idempotente por día+modo y nunca pisa planes publicados. Se apaga con PLANNING_AUTO_PLAN_ENABLED=false.
Schedule::command('logistics:planning:auto-plan')
    ->dailyAt((string) config('logistics-planning.auto_planner.nightly.at', '21:00'))
    ->timezone(SCHEDULE_TIMEZONE)
    ->when(static fn (): bool => (bool) config('logistics-planning.auto_planner.nightly.enabled', true))
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Mantenimiento físico de base de datos (no destructivo)
|--------------------------------------------------------------------------
|
| VACUUM/ANALYZE de las tablas más transaccionales para mantener frescas las
| estadísticas del planner y recuperar espacio muerto a escala. No borra datos.
|
| RETENCIÓN/purga de tablas calientes (A3): programada abajo pero GATEADA por
| config('retention.enabled') (RETENTION_ENABLED, APAGADA por defecto). Son borrados
| reales (--force); naciendo apagada el sistema se comporta igual que hoy. El dueño la
| enciende tras revisar las ventanas (ver .env.example) y confirmar que el backup diario
| verificado corre. Para auditar qué borrarían sin borrar nada: correrlos sin --force.
|
*/

// Salud física: VACUUM (ANALYZE) de las tablas más transaccionales de madrugada, fuera de hora pico.
Schedule::command('logistics:db:maintain')
    ->dailyAt('03:30')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Refresco liviano de estadísticas (solo ANALYZE) cada hora, para tablas que ingieren sin parar.
Schedule::command('logistics:db:maintain --analyze-only')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping(55)
    ->runInBackground();

// Retención programada de tablas calientes (A3). GATEADA por config('retention.enabled') (APAGADA por
// defecto): naciendo apagada, estas podas NO corren y el sistema se comporta igual que hoy. Encendida,
// borran (--force) las filas más viejas que la ventana de cada contexto (de su propia config/env), en
// horario valle (tras el backup de las 03:00 y el VACUUM de las 03:30), escalonadas y en un solo nodo.
$retentionEnabled = static fn (): bool => (bool) config('retention.enabled', false);

Schedule::command('logistics:outbox:prune --force')
    ->dailyAt('04:40')
    ->when($retentionEnabled)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('logistics:telemetry:prune-pings --force')
    ->dailyAt('04:45')
    ->when($retentionEnabled)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('logistics:execution:prune-scan-events --force')
    ->dailyAt('04:50')
    ->when($retentionEnabled)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('logistics:access:prune-audit-log --force')
    ->dailyAt('04:55')
    ->when($retentionEnabled)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Digest diario de operaciones (Fase 5 — reportes): compone el resumen del día (entregas, efectividad,
// excepciones) y lo envía por correo a administradores y supervisores. A las 07:30, tras las alertas.
Schedule::command('ops:digest')
    ->dailyAt('07:30')
    ->withoutOverlapping()
    ->runInBackground();

// Foto histórica diaria de los KPIs del catálogo (OLA V / F9): una fila por KPI y día en
// `cockpit_metric_snapshots` (claves `kpi.<code>`), para la serie histórica y el delta meta↔ayer del
// tablero. A las 23:58, tras consolidar los conteos del día. Idempotente por KPI+fecha; degrada si falta la tabla.
Schedule::command('kpi:snapshot')
    ->dailyAt('23:58')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Envío PROGRAMABLE de reportes por correo (OLA V / F9): compone los reportes configurados en `settings`
// (clave `reports.schedule`) con sus filtros y los manda por correo. A las 07:40, tras el digest de las 07:30.
// Apagado salvo que la config traiga `enabled: true`; tolerante si no hay config.
Schedule::command('reports:send-scheduled')
    ->dailyAt('07:40')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Invitaciones a calificar la entrega: cada hora, sin solaparse, en un solo nodo. Lee los envíos entregados
// que esperan calificación y les manda el enlace público; marca a los invitados para no reenviar (idempotente).
Schedule::command('logistics:tracking:send-survey-invitations')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping(55)
    ->runInBackground();

// Auto-slot (promise, Módulo 1): red de seguridad por si un reactor del outbox no asignó la ventana a un
// envío que entró con fecha y sin franja. Cada 10 minutos, idempotente.
Schedule::command('logistics:promise:autoslot-sweep')
    ->everyTenMinutes()
    ->onOneServer()
    ->withoutOverlapping(10)
    ->runInBackground();

// Etiquetas (regularizador): red de seguridad por si el reactor EmitLabelsOnRouteStopAttached no emitió las
// etiquetas de un pedido ya autorizado (en ruta / con entrega en curso). Cada hora emite las que falten
// —idempotente/parcial, no duplica bultos— para que NINGÚN pedido llegue a la entrega sin etiqueta (el chofer
// no imprime). El reactor cubre el tiempo real; esto recupera lo que se escape.
Schedule::command('logistics:labels:emit-sweep --force')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping(55)
    ->runInBackground();

// Auto-PUBLICACIÓN diaria de planes (Fase 3.2): publica los planes PROPOSED que pasan la PublishGate, tras
// el auto-plan de las 21:00. APAGADA por defecto (PLANNING_AUTO_PUBLISH_ENABLED=false); idempotente.
Schedule::command('logistics:planning:auto-publish')
    ->dailyAt((string) config('logistics-planning.auto_publish.at', '21:45'))
    ->timezone(SCHEDULE_TIMEZONE)
    ->when(static fn (): bool => (bool) config('logistics-planning.auto_publish.enabled', false))
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Vencimiento de vales de compensación: marca VENCIDOS los vales emitidos cuyo plazo pasó. Diario 00:15,
// idempotente.
Schedule::command('logistics:compensation:expire-vouchers')
    ->dailyAt('00:15')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Ola 3: crear particiones mensuales futuras para las tablas calientes. El 1° de cada mes crea los próximos
// 3 meses. Idempotente: si ya existen, se omite. Así nunca se insertan filas en la partición DEFAULT por
// falta de una partición futura.
Schedule::command('logistics:partitions:manage create --months=3')
    ->monthlyOn(1, '02:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Ola 4 — Alta disponibilidad: workers resilientes y backups probados
|--------------------------------------------------------------------------
*/

// Profundidad de colas cada 5 minutos: registra la salud en el log para detectar acumulación. No escala
// automáticamente (eso lo hace el orquestador); solo señaliza si alguna cola excede el umbral.
Schedule::command('logistics:queue:health --threshold=500')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Lag de replicación cada 5 minutos: registra en el log cuánto atraso tiene el standby respecto al
// primario. Si hay lag significativo, emite un warning que las alertas pueden capturar.
Schedule::command('logistics:replication:lag --warn-bytes=33554432')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Ola 5 — Observabilidad: latido del scheduler
|--------------------------------------------------------------------------
*/

// Latido del scheduler: cada minuto deja un timestamp en Valkey y /api/metrics expone su edad como
// `logistics_scheduler_last_tick_age_seconds` (sano: < 120 s). Es un closure liviano que corre dentro del
// propio proceso del scheduler (una escritura a Valkey, tolerante a fallos). SIN withoutOverlapping a
// propósito: un mutex colgado lo silenciaría y daría una falsa alarma de "scheduler caído".
Schedule::call(static function (): void {
    Heartbeat::scheduler();
})->everyMinute()->name('observability:scheduler-heartbeat');

// Simulacro semanal de restauración: verifica que el último dump es válido y restaurable (no destructivo).
// Corre los domingos a las 04:00. Si falla, el log de error dispara la alerta.
Schedule::command('logistics:restore-drill')
    ->weeklyOn(0, '04:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Backup diario automático: crea el bundle, lo VERIFICA (restore en base scratch) y poda por retención
// (14 días). Si create o verify fallan, el comando sale !=0 y NO poda, así nunca se descarta el último
// bundle bueno. Un solo nodo para no duplicar dumps.
Schedule::command('backup:run --keep-days=14')
    ->dailyAt('03:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Latido de salud del outbox: alarma (exit !=0 → log de error) si crece el dead-letter, se atasca el
// backlog despachable o sube el lag del evento más viejo. El outbox es el corazón transaccional.
Schedule::command('outbox:health')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// Watchdog de self-healing del outbox (B5): detecta mensajes ATASCADOS (despachables, sin despachar, con el
// lease vencido hace rato: un worker los leaseó y murió, o el backlog dejó de avanzar) y, si
// OUTBOX_WATCHDOG_AUTO_REDRIVE está encendido, los re-disponibiliza para que el pump los vuelva a drenar
// (preservando status/attempts, nunca reinicia el backoff). Con el flag apagado (default) SOLO detecta y
// alarma (exit != 0), como un health check. Toma candidatos con FOR UPDATE SKIP LOCKED: seguro junto al pump.
Schedule::command('logistics:outbox:watchdog')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| WMS (almacenes) — snapshots, salud y barrido de reservas (Olas 0-1)
|--------------------------------------------------------------------------
*/

// Snapshot diario del saldo del WMS (W-030): de madrugada cierra el día anterior para reconstruir
// ocupación/antigüedad con snapshot + delta (escaneo acotado a ~1 día en vez del ledger completo).
Schedule::command('warehouse:snapshots:build')
    ->dailyAt('02:30')
    ->onOneServer()
    ->withoutOverlapping();

// Latido de salud del almacén (W-076/W-079): alarma (exit !=0) si sube la ocupación, hay bins sobre
// capacidad, reservas colgadas o discrepancias de conteo por encima del umbral.
Schedule::command('warehouse:health --json')
    ->everyThirtyMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// D2 — Presupuesto de error de SLO: alarma (exit !=0) si la quema acumulada supera el umbral o si el p95
// de alguna clase excede su objetivo. Fail-open sin datos. Complementa (no reemplaza) al alerting por
// ventana de Prometheus (rules.yml).
Schedule::command('logistics:slo:budget')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// J1 — Barrido periódico de PII del contrato público (red de seguridad además del gate de CI).
Schedule::command('logistics:security:pii-scan')
    ->dailyAt('06:30')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Barrido de reservas de pick vencidas (W-021): libera el disponible de las reservas cuyo TTL caducó.
// Usa FOR UPDATE SKIP LOCKED, así que es seguro correrlo cada minuto y en paralelo.
Artisan::command('logistics:warehouse:release-expired-picks {--limit=200}', function (CommandBus $bus): void {
    $bus->dispatch(new ReleaseExpiredPickReservations((int) $this->option('limit')));
    $this->info('Reservas de pick vencidas liberadas.');
})->purpose('Libera las reservas de pick vencidas (TTL) y repone el disponible');

Schedule::command('logistics:warehouse:release-expired-picks')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Reconciliación físico↔lógico de stock (B4): barrido DETECTIVE (no ajusta stock). Si encuentra drift,
// emite al outbox para avisar al supervisor; exit !=0 ante drift. Diario 06:50, antes de las alertas.
Schedule::command('logistics:inventory:reconcile-stock-drift')
    ->dailyAt('06:50')
    ->timezone(SCHEDULE_TIMEZONE)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Auto-reposición por umbral (B3): la corrida real crea órdenes de suministro en BORRADOR para los SKU
// bajo su punto de reorden (un humano las aprueba). APAGADA por defecto (REPLENISHMENT_AUTO_REORDER=false);
// idempotente por SKU→destino y día, y sin CD de origen no crea nada.
Schedule::command('logistics:replenishment:auto-reorder --force')
    ->dailyAt((string) config('replenishment.auto_reorder.at', '06:00'))
    ->timezone(SCHEDULE_TIMEZONE)
    ->when(static fn (): bool => (bool) config('replenishment.auto_reorder.enabled', false))
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Recálculo y persistencia del read model de pronóstico de demanda (C2-evo): recalcula por SKU×nodo desde
// las reglas de reorden activas y upserta la proyección para que el admin la consulte sin recomputar. GATEADO
// por el flag forecast (APAGADO por defecto); idempotente (upsert por SKU×nodo); 05:30 (antes del auto-reorder).
Schedule::command('logistics:replenishment:recompute-forecasts --force')
    ->dailyAt((string) config('replenishment.forecast.recompute_at', '05:30'))
    ->timezone(SCHEDULE_TIMEZONE)
    ->when(static fn (): bool => (bool) config('replenishment.forecast.enabled', false))
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// Auto-apply del auto-slotting bajo umbral de confianza (B2): OPT-IN. Con WAREHOUSE_AUTO_SLOTTING_AUTOAPPLY
// =false (default) el comando no mueve nada (devuelve 'disabled'); el gate aquí evita incluso invocarlo.
// Mueve stock real → humano en el lazo por defecto. Madrugada, un solo nodo, sin solapamiento.
Schedule::command('warehouse:slotting:auto-apply')
    ->dailyAt('03:30')
    ->timezone(SCHEDULE_TIMEZONE)
    ->when(static fn (): bool => (bool) config('logistics-warehouse.auto_slotting.autoapply.enabled', false))
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();
