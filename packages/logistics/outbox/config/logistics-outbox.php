<?php

declare(strict_types=1);
use Commerce\Cart\Infrastructure\Dispatch\OrderPlacedCartConverter;
use Commerce\Invoicing\Infrastructure\Dispatch\OrderPaidInvoiceDispatcher;
use Commerce\Orders\Infrastructure\Dispatch\OrderPaidShipmentDispatcher;
use Commerce\Orders\Infrastructure\Dispatch\PaymentCapturedOrderDispatcher;
use Commerce\Payments\Infrastructure\Dispatch\OrderCancelledRefundDispatcher;
use Commerce\Search\Infrastructure\Dispatch\CatalogProductIndexerDispatcher;
use Logistics\Carriers\Infrastructure\Dispatch\CarrierCodSettlementDispatcher;
use Logistics\Compensation\Infrastructure\Outbox\DamageEvidenceCompensationReactor;
use Logistics\Compensation\Infrastructure\Outbox\DeliveryFailedCompensationReactor;
use Logistics\Compensation\Infrastructure\Outbox\LowRatingCompensationReactor;
use Logistics\Customs\Infrastructure\Outbox\OpenBondedEntryOnImportReceived;
use Logistics\Customs\Infrastructure\Outbox\PostImportCostingToSapDispatcher;
use Logistics\Execution\Infrastructure\Outbox\AssembleRouteOnPlanPublished;
use Logistics\Execution\Infrastructure\Outbox\BuildCollectionRouteOnCollectionDispatched;
use Logistics\Execution\Infrastructure\Outbox\StoreDropOnReceptionReconciled;
use Logistics\Fleet\Infrastructure\Outbox\EnsureCrewOnPlanPublished;
use Logistics\Fleet\Infrastructure\Outbox\VehicleIncidentFleetDispatcher;
use Logistics\FleetOps\Infrastructure\Outbox\CloseDepartureOnRouteClosed;
use Logistics\FleetOps\Infrastructure\Outbox\OpenDepartureOnRouteStarted;
use Logistics\Inventory\Infrastructure\Dispatch\GoodsNationalizedStockDispatcher;
use Logistics\Inventory\Infrastructure\Dispatch\GoodsReceivedStockDispatcher;
use Logistics\Inventory\Infrastructure\Dispatch\PurchaseOrderReceivedStockDispatcher;
use Logistics\Inventory\Infrastructure\Dispatch\ReturnRestockDispatcher;
use Logistics\Labels\Infrastructure\Outbox\EmitLabelsOnRouteStopAttached;
use Logistics\Notifications\Infrastructure\Dispatch\ActionableDriftAlertDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\AlertSupervisorOnDispatchWithoutLabels;
use Logistics\Notifications\Infrastructure\Dispatch\CommerceEventNotificationDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\CustomsDeadlineExpiryNotificationDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\DomainEventNotificationDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\FleetDocumentExpiryNotificationDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\FuelAnomaliesAlertDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\OpsHealthAlertDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\ReadyForPickupNotificationDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\ReorderRunCompletedAlertDispatcher;
use Logistics\Notifications\Infrastructure\Dispatch\VehicleIncidentNotificationDispatcher;
use Logistics\Outbox\Infrastructure\Dispatch\FanOutMessageDispatcher;
use Logistics\Outbox\Infrastructure\Dispatch\NullMessageDispatcher;
use Logistics\Planning\Infrastructure\Outbox\VehicleIncidentReplanningDispatcher;
use Logistics\Promise\Infrastructure\Dispatch\AutoSlotOnOrderPaid;
use Logistics\Promise\Infrastructure\Dispatch\AutoSlotOnShipmentReceived;
use Logistics\Promise\Infrastructure\Dispatch\OrderCancelledCupoReleaseDispatcher;
use Logistics\Promise\Infrastructure\Dispatch\OrderPaidCupoConfirmDispatcher;
use Logistics\Shipments\Infrastructure\Dispatch\OrderCancelledFulfillmentDispatcher;
use Logistics\Shipments\Infrastructure\Dispatch\ShipmentStatusProgressionDispatcher;
use Logistics\Shipments\Infrastructure\Outbox\BuildItineraryOnShipmentReceived;
use Logistics\Shipments\Infrastructure\Outbox\BuildTransferShipmentOnSupplyApproved;
use Logistics\Shipments\Infrastructure\Outbox\CloseFinalLegOnCarrierDelivery;
use Logistics\Shipments\Infrastructure\Outbox\CloseFinalLegOnShipmentDelivered;
use Logistics\Shipments\Infrastructure\Outbox\CloseLegOnShipmentLegClosed;
use Logistics\Telemetry\Infrastructure\Outbox\BindTripToRouteOnRouteStarted;
use Logistics\Telemetry\Infrastructure\Outbox\BroadcastFleetRemovedOnVehicleRetired;
use Logistics\Telemetry\Infrastructure\Outbox\RefreshRerouteOnDeviation;
use Logistics\Tracking\Infrastructure\Outbox\AtStoreOnStoreDrop;
use Logistics\Tracking\Infrastructure\Outbox\BindShipmentOnReceived;
use Logistics\Tracking\Infrastructure\Outbox\CancelOnOrderCancelled;
use Logistics\Tracking\Infrastructure\Outbox\CoordinateArrivalOnCarrierTripArrived;
use Logistics\Tracking\Infrastructure\Outbox\DeliverShipmentOnCarrierDelivery;
use Logistics\Tracking\Infrastructure\Outbox\DeliverShipmentOnCustomerPickup;
use Logistics\Tracking\Infrastructure\Outbox\HandToCarrierOnCarrierTripStarted;
use Logistics\Tracking\Infrastructure\Outbox\HandToCarrierOnShipmentHandoff;
use Logistics\Tracking\Infrastructure\Outbox\InProgressOnLabelsEmitted;
use Logistics\Tracking\Infrastructure\Outbox\OpenTrackingOnOrderPlaced;
use Logistics\Tracking\Infrastructure\Outbox\ProcessingOnOrderPaid;
use Logistics\Tracking\Infrastructure\Outbox\ProjectExecutionTracking;
use Logistics\Tracking\Infrastructure\Outbox\RescheduledOnReschedule;
use Logistics\Tracking\Infrastructure\Outbox\ReturnedOnReturnInitiated;
use Logistics\Tracking\Infrastructure\Outbox\SyncRouteStopsOnRouteChange;
use Logistics\Tracking\Infrastructure\Outbox\TruckPositionOnVehicleReport;
use Logistics\Treasury\Infrastructure\Dispatch\CashCollectionDispatcher;
use Logistics\Warehouse\Infrastructure\Dispatch\SyncCatalogBarcodesDispatcher;
use Logistics\Warehouse\Infrastructure\Outbox\RecordValuedReentryOnServiceResolved;

// Configuración del Transactional Outbox (ADR 002). Valores afinables por entorno vía .env.
return [
    // Parámetros del relay (worker que despacha los mensajes).
    'relay' => [
        // Máximo de mensajes que un lote toma por corrida.
        'limit' => (int) env('OUTBOX_RELAY_LIMIT', 100),

        // Segundos que un mensaje tomado queda "en vuelo" (lease) antes de volver a ser elegible:
        // protege de reintentos solapados si el worker muere a mitad del despacho. Con el dispatcher
        // (pump) el mensaje viaja por la cola antes de despacharse, así que el lease debe cubrir la
        // latencia de cola + el despacho; 120s da margen sin arriesgar duplicados (el despacho es
        // idempotente de todos modos).
        'lease_seconds' => (int) env('OUTBOX_LEASE_SECONDS', 120),

        // Intentos totales antes de descartar el mensaje a dead-letter.
        'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 6),

        // Backoff exponencial: minutos de espera antes del próximo intento, por intento ya realizado.
        // 1→1min, 2→5min, 3→30min, 4→2h, 5→6h; el 6º fallo descarta.
        'backoff_minutes' => [1 => 1, 2 => 5, 3 => 30, 4 => 120, 5 => 360],
    ],

    // Dispatcher (pump): el comando `logistics:outbox:pump` toma un lote y encola UN job por mensaje a las
    // colas always-on para que los workers despachen en paralelo (C-2 de la auditoría de throughput). Como
    // el pump no hace I/O externo (solo toma y encola), el lote por corrida es grande: el techo ya no es
    // el del despacho secuencial inline.
    'pump' => [
        // Máximo de mensajes que el pump toma y encola por corrida.
        'batch' => (int) env('OUTBOX_PUMP_BATCH', 1000),

        // Ruteo por cola según el prefijo del event_name (match por prefijo más largo). Aísla el
        // head-of-line blocking: los avisos al cliente van a la cola `notifications` y el resto a `outbox`,
        // cada una con sus propios workers. Un destino lento en una cola no frena a la otra.
        'queue_routes' => [
            'shipments.' => 'notifications',
            'execution.' => 'notifications',
            'tracking.' => 'notifications',
            'notifications.' => 'notifications',
            'fleet.documents_expiry_alerted' => 'notifications',
            'customs.deadlines_expiry_alerted' => 'notifications',
            // Conector SAP (ADR 002): los mensajes con destino SAP van a su PROPIA cola `sap`, con workers
            // dedicados. Así un SAP lento o caído nunca frena a los demás reactores de la cola `outbox`.
            'sap_connector.' => 'sap',
        ],

        // Cola para los eventos sin prefijo que matchee (inbound, returns, fanout, ...).
        'default_queue' => (string) env('OUTBOX_PUMP_DEFAULT_QUEUE', 'outbox'),
    ],

    // Circuit breaker por destino externo (A-5 de la auditoría). Estado compartido en Valkey (cache):
    // si un destino (SAP/FCM/Telegram/email/SMS) acumula N fallos seguidos dentro de la ventana, el
    // circuito se ABRE y los intentos cortan rápido (fast-fail) durante el enfriamiento, para no gastar
    // el timeout completo ni frenar a los destinos sanos. Pasado el enfriamiento entra en half-open.
    'breaker' => [
        // Fallos seguidos que abren el circuito de un destino.
        'failure_threshold' => (int) env('OUTBOX_BREAKER_FAILURES', 5),

        // Segundos que el circuito permanece abierto (fast-fail) antes de reintentar (half-open).
        'cooldown_seconds' => (int) env('OUTBOX_BREAKER_COOLDOWN', 30),

        // Ventana (segundos) en la que se cuentan los fallos seguidos.
        'window_seconds' => (int) env('OUTBOX_BREAKER_WINDOW', 60),
    ],

    // Ruteo por nombre de evento hacia el adapter que lo despacha. Clave = prefijo del event_name
    // (match por prefijo más largo); valor = class-string de un MessageDispatcher ligado en el
    // contenedor (lo aporta cada contexto/conector: SAP, FCM, email, SMS, webhooks). Mientras un
    // canal no tenga adapter real, su prefijo se omite y cae al dispatcher por defecto (ver abajo).
    //
    // Ejemplo (cuando el conector SAP exponga su adapter):
    //   'sap.' => \Logistics\SapConnector\Infrastructure\Outbox\SapMessageDispatcher::class,
    'routes' => [
        // Notificaciones al cliente (P1-NOT): los hechos de Envíos, Ejecución y Tracking se enrutan al
        // DomainEventNotificationDispatcher, que traduce cada evento a su tipo de mensaje y encola
        // QueueNotification de forma idempotente (ver README del package notifications). El resto de
        // prefijos (p. ej. 'sap.') sigue cayendo al dispatcher por defecto hasta tener su adapter.
        'shipments.' => DomainEventNotificationDispatcher::class,
        'execution.' => DomainEventNotificationDispatcher::class,
        'tracking.' => DomainEventNotificationDispatcher::class,

        // Incidente de camión: un mismo hecho dispara reacciones en VARIOS contextos (flota,
        // planificación y notificaciones), así que su nombre EXACTO se rutea al abanico (gana por ser el
        // prefijo más largo frente a 'execution.'). Ver 'fanout' más abajo.
        'execution.vehicle_incident_reported' => FanOutMessageDispatcher::class,

        // Alerta de documentos de flota por vencer / vencidos (P1-FLT-04): el barrido programado emite
        // este resumen y notificaciones avisa al supervisor con un correo consolidado.
        'fleet.documents_expiry_alerted' => FleetDocumentExpiryNotificationDispatcher::class,
        // OLA III (customs, F2): plazos del depósito transitorio por vencer/vencidos → aviso al supervisor.
        'customs.deadlines_expiry_alerted' => CustomsDeadlineExpiryNotificationDispatcher::class,
        // Baja de un vehículo en flota: telemetría limpia su estado caliente y difunde `fleet.removed`.
        'fleet.vehicle_status_changed' => BroadcastFleetRemovedOnVehicleRetired::class,

        // Marketplace (ADR 017): la recepción de proveedores se vuelve stock con dueño. El evento
        // `inbound.goods_received` crea un lote de inventario por cada línea aceptada (propio o consignación).
        'inbound.goods_received' => GoodsReceivedStockDispatcher::class,

        // OLA II (procurement, F1): la recepción de una orden de compra se vuelve stock PROPIO. Crea un lote
        // por cada línea aceptada, con el número de PO (`goods_receipt_ref`) como trazabilidad al proveedor.
        // Un único reactor → ruta directa (el prefijo `procurement.` no tenía ruta; este nombre exacto la define).
        'procurement.purchase_order_received' => PurchaseOrderReceivedStockDispatcher::class,

        // OLA III (customs, F2) + Ola 0 importaciones: al NACIONALIZAR una importación, su stock PROPIO entra
        // a inventory Y el costeo nacionalizado (landed cost + tributos) se envía a SAP. Dos reactores →
        // abanico (ver 'fanout'). El nombre exacto gana al prefijo 'customs.'.
        'customs.goods_nationalized' => FanOutMessageDispatcher::class,
        // Ola 0 importaciones (I-081): al recibir una OC de IMPORTACIÓN, procurement NO crea stock; este
        // reactor abre/asocia la entrada en depósito transitorio (RegisterBondedEntry), idempotente por PO.
        'procurement.import_goods_received' => OpenBondedEntryOnImportReceived::class,

        // OLA IV (replenishment, F7): la aprobación de una orden de reposición crea su envío de traspaso
        // (origen→destino) reusando el itinerario; el despacho de una orden de recojo arma la ruta de
        // recojo multi-origen. Un reactor por evento → ruta directa (el prefijo 'replenishment.' no tenía ruta).
        'replenishment.supply_order_approved' => BuildTransferShipmentOnSupplyApproved::class,
        'replenishment.collection_order_dispatched' => BuildCollectionRouteOnCollectionDispatched::class,

        // OLA IV (COD, F5): un cobro contra entrega tiene DOS reactores (caja/tesorería + liquidación del
        // transportista), así que su nombre exacto va por abanico y gana al prefijo 'execution.'. Ver 'fanout'.
        'execution.payment_collected' => FanOutMessageDispatcher::class,

        // Logística inversa (Fase 4): una devolución dispuesta como "restock" reingresa su producto al
        // lote del dueño correcto. El dispatcher ignora disposiciones return_to_seller/scrap.
        'returns.return_dispositioned' => ReturnRestockDispatcher::class,

        // Búsqueda (ADR 018, Fase 0): indexado incremental del catálogo en la proyección FTS. El prefijo
        // 'catalog.product_' cubre drafted/published/archived (gana por longest-prefix; no la categoría).
        'catalog.product_' => CatalogProductIndexerDispatcher::class,
        // OLA I (F4 — datos maestros): el cambio de códigos de barras del catálogo tiene DOS reactores (re-
        // indexar FTS + sincronizar el mapeo código→SKU del WMS), así que su nombre EXACTO va por abanico y
        // gana al prefijo 'catalog.product_'. Ver 'fanout' más abajo.
        'catalog.product_barcodes_changed' => FanOutMessageDispatcher::class,

        // Comercio (ADR 018/019, Fase 0): pagos → órdenes → fulfillment + avisos al cliente. Varios
        // eventos tienen MÁS de un reactor, así que van por abanico (ver 'fanout'):
        //   payments.captured  → marca la orden pagada (MarkOrderPaid) + avisa "pago confirmado".
        //   orders.order_paid  → crea el envío (ReceiveShipment) + emite la factura.
        //   orders.order_placed→ marca el carrito convertido + avisa "pedido recibido".
        'payments.captured' => FanOutMessageDispatcher::class,
        'payments.failed' => CommerceEventNotificationDispatcher::class,
        'orders.order_paid' => FanOutMessageDispatcher::class,
        'orders.order_placed' => FanOutMessageDispatcher::class,
        // Cancelación de orden (ADR 020): varios reactores (fulfillment + reembolso) → abanico.
        'orders.order_cancelled' => FanOutMessageDispatcher::class,

        // SEGUIMIENTO (ciclo de vida del pedido de cara al cliente): los hechos por envío avanzan el estado
        // visible. Van por ABANICO junto al aviso al cliente (el nombre exacto gana a 'execution.'/'shipments.'
        // por longest-prefix; la notificación se preserva incluyéndola en el fanout).
        'execution.shipment_loaded' => FanOutMessageDispatcher::class,
        'execution.shipment_departed' => FanOutMessageDispatcher::class,
        'execution.shipment_delivered' => FanOutMessageDispatcher::class,
        'execution.shipment_partially_delivered' => FanOutMessageDispatcher::class,
        'execution.delivery_failed' => FanOutMessageDispatcher::class,
        'execution.delivery_failure_resolved' => FanOutMessageDispatcher::class,
        'shipments.shipment_received' => FanOutMessageDispatcher::class,
        'shipments.shipment_rescheduled' => FanOutMessageDispatcher::class,
        // Cliente retira con su propio vehículo (OLA 4.2): aviso al cliente + el seguimiento cierra el
        // envío como entregado con la evidencia del cliente. Nombre exacto gana al prefijo 'shipments.'.
        'shipments.shipment_picked_up_by_customer' => FanOutMessageDispatcher::class,

        // AVANCE DEL ESTADO DEL ENVÍO (shipments.status): los hechos de planificación/ejecución mueven el
        // envío RECEIVED → PLANNED → IN_EXECUTION → DELIVERED (ShipmentStatusProgressionDispatcher, monótono
        // e idempotente). Los de ejecución que antes caían por prefijo a 'execution.' (solo notificación)
        // pasan a abanico preservando la notificación PRIMERO; el plan publicado no tenía ruta (caía al
        // dispatcher por defecto), así que va directo al reactor.
        'execution.shipment_prepared' => FanOutMessageDispatcher::class,
        'execution.route_stop_attached' => FanOutMessageDispatcher::class,
        // Parada quitada de la ruta: aviso (preserva el ruteo por prefijo) + realinea el seguimiento.
        'execution.route_stop_detached' => FanOutMessageDispatcher::class,
        // Recepción conciliada en un nodo: aviso (preserva el ruteo por prefijo) + «listo para retirar» al
        // cliente cuando es SU tienda de retiro.
        'execution.node_reception_reconciled' => FanOutMessageDispatcher::class,
        // Entrega en tienda del chofer: ABANICO — aviso al cliente de que su pedido llegó + el seguimiento
        // refleja la llegada a la tienda (nombre exacto gana al prefijo 'execution.').
        'execution.shipment_dropped_at_store' => FanOutMessageDispatcher::class,
        'execution.driver_route_assembled' => FanOutMessageDispatcher::class,
        // Saltos y reorden de paradas en la ruta del chofer: ABANICO — notificación al cliente + seguimiento.
        'execution.route_stop_skipped' => FanOutMessageDispatcher::class,
        'execution.route_stop_unskipped' => FanOutMessageDispatcher::class,
        'execution.route_stops_reordered' => FanOutMessageDispatcher::class,
        // Asignar vehículo abre la entrega = preparar: solo avanza el estado del envío a IN_EXECUTION (un
        // reactor; no necesita abanico ni notificación). El nombre exacto gana al prefijo 'execution.'.
        'execution.delivery_opened' => ShipmentStatusProgressionDispatcher::class,
        // Plan publicado: ABANICO — arma la ruta de ejecución (encadenamiento Fase 3.3) Y avanza el estado
        // del envío a PLANNED (SSPD, SIEMPRE último en su fanout).
        'planning.plan_published' => FanOutMessageDispatcher::class,
        // Inicio de la ruta del chofer: ABANICO — abre la salida de flota + liga el trip de telemetría.
        'execution.driver_route_started' => FanOutMessageDispatcher::class,
        // Cierre de la ruta del chofer: cierra la salida de flota (un solo reactor; nombre exacto gana al
        // prefijo 'execution.', que caería en notificación no-op).
        'execution.driver_route_closed' => CloseDepartureOnRouteClosed::class,
        // Ventana de entrega asignada (promise, Módulo 1): aviso al cliente de su franja (hoy no-op hasta que
        // notifications mapee el evento; inofensivo).
        'promise.delivery_window_assigned' => DomainEventNotificationDispatcher::class,
        // Encuesta de satisfacción registrada: ABANICO — aviso (prefijo previo) + compensación por puntaje bajo.
        'tracking.satisfaction_survey_recorded' => FanOutMessageDispatcher::class,
        // Evidencia de entrega validada: reactor de compensación por daño (nombre exacto gana al prefijo
        // 'execution.', que caía en notificación no-op para este evento interno).
        'execution.delivery_evidence_validated' => DamageEvidenceCompensationReactor::class,
        // Un solo reactor cada uno (no necesitan abanico): etiqueta generada → «en curso»; devolución → «devuelta».
        'labels.labels_emitted' => InProgressOnLabelsEmitted::class,
        // Lote de telemetría → posición del camión en el seguimiento de cada envío a bordo.
        'telemetry.vehicle_position_reported' => TruckPositionOnVehicleReport::class,
        // Inicio de desvío: recalcula YA (async) la geometría del reruteo por calles, sin esperar el minuto
        // del scheduler, para que el mapa pase de la recta al trazo por calles apenas el camión se desvía.
        'telemetry.vehicle_deviation_started' => RefreshRerouteOnDeviation::class,
        'returns.return_initiated' => ReturnedOnReturnInitiated::class,
        // Viaje de transportadora iniciado (flujo tercerizado): el seguimiento de cada envío a bordo pasa a
        // «entregado a la transportadora» (HANDED_TO_CARRIER), tolerante. El aviso al cliente, si corresponde,
        // sale del propio cambio de estado visible (prefijo 'tracking.'). SAP se entera por su observador aparte.
        'carriers.carrier_trip_started' => HandToCarrierOnCarrierTripStarted::class,
        // Handoff PROPIO a la transportadora (nuestro escaneo al dejar la carga en su almacén): disparador
        // PRIMARIO de «entregado a la transportadora» (el nombre exacto gana al prefijo 'execution.').
        'execution.shipment_handed_to_carrier' => HandToCarrierOnShipmentHandoff::class,
        // Tramo cerrado (hub intermedio o handoff): shipments pasa ese tramo a `closed` y arranca el siguiente.
        'execution.shipment_leg_closed' => CloseLegOnShipmentLegClosed::class,
        // Servicio técnico resuelto (OLA 5.2): si fue una reparación con activo a reingresar, warehouse lo
        // reingresa VALORIZADO (valor × factor del catálogo) para la liquidación de bodega. Un solo reactor.
        'service.service_order_resolved' => RecordValuedReentryOnServiceResolved::class,
        // Flujo TERCERIZADO (OLA 2): el transportista entregó un envío (POD con foto+hora) y el viaje llegó a la
        // ciudad destino. Cada hecho dispara varios contextos (seguimiento + aviso al cliente + cierre de tramo)
        // → abanico (ver 'fanout'). El prefijo 'carriers.' no tenía ruta: estos nombres exactos la definen.
        'carriers.carrier_shipment_delivered' => FanOutMessageDispatcher::class,
        'carriers.carrier_trip_arrived' => FanOutMessageDispatcher::class,
        // AUTOMATIZACIÓN (B4/B6): cada evento tiene HOY un solo reactor → ruta directa. Si otro contexto
        // agrega un segundo reactor a cualquiera, mover esa línea a 'fanout' con FanOutMessageDispatcher.
        // B4: el barrido de reconciliación detectó drift físico↔lógico → aviso interno al supervisor.
        'inventory.stock_drift_detected' => ActionableDriftAlertDispatcher::class,
        // B6: cerró una corrida de auto-reposición (B3) con sugerencias → aviso a compras/supervisor.
        'replenishment.reorder_run_completed' => ReorderRunCompletedAlertDispatcher::class,
        // B6: latido de salud no-sano (outbox/almacén) → aviso al supervisor.
        'ops.health_alert' => OpsHealthAlertDispatcher::class,
        // C4: el barrido de fleetops detectó anomalías de combustible (rendimiento/capacidad/odómetro) → aviso al supervisor.
        'fleetops.fuel_anomalies_detected' => FuelAnomaliesAlertDispatcher::class,
    ],

    // Abanico por evento: eventos que disparan reacciones en varios contextos a la vez. El
    // FanOutMessageDispatcher entrega el mensaje, en orden, a cada adapter configurado acá. Cada adapter
    // es idempotente (el outbox reentrega at-least-once).
    'fanout' => [
        // OLA I (F4 — datos maestros): al cambiar los códigos de barras de fábrica de un producto, DOS
        // reactores idempotentes. El catálogo es la fuente de verdad del escaneo.
        'catalog.product_barcodes_changed' => [
            // Búsqueda: mantiene fresco el índice FTS del catálogo (los códigos quedan buscables en el admin).
            CatalogProductIndexerDispatcher::class,
            // WMS (warehouse): sincroniza el mapeo código de barras → SKU usado por el escaneo (picking/
            // recepción), despachando RegisterProductBarcode por cada código (upsert idempotente por barcode).
            SyncCatalogBarcodesDispatcher::class,
        ],

        // Ola 0 importaciones (I-039/I-083): al nacionalizar, inventory crea el stock propio (sin cambios) y
        // customs envía el costeo nacionalizado (costo + flete + tributos) a SAP por el puerto ErP.
        'customs.goods_nationalized' => [
            GoodsNationalizedStockDispatcher::class,
            PostImportCostingToSapDispatcher::class,
        ],

        'execution.vehicle_incident_reported' => [
            // Flota: si es MAYOR, el vehículo pasa a fuera de servicio (mantenimiento).
            VehicleIncidentFleetDispatcher::class,
            // Planificación: si es MAYOR, los envíos pendientes se encolan para replanificar el día siguiente.
            VehicleIncidentReplanningDispatcher::class,
            // Notificaciones: avisa a los clientes afectados (reprogramado / retraso) y al supervisor.
            VehicleIncidentNotificationDispatcher::class,
        ],

        // Comercio (ADR 018, Fase 0): una orden pagada dispara DOS reactores aguas abajo, cada uno
        // idempotente (el outbox reentrega at-least-once):
        'orders.order_paid' => [
            // Fulfillment: crea el envío en logística (ReceiveShipment, idempotente por ('commerce', orderId))
            // y pasa la orden a "fulfilling". Es el puente comercio → última milla.
            OrderPaidShipmentDispatcher::class,
            // Auto-slot (promise, Módulo 1): si el envío quedó con fecha y sin ventana, le asigna la franja.
            // DESPUÉS del fulfillment para que el envío ya exista al leer su fecha.
            AutoSlotOnOrderPaid::class,
            // Cupo (promise): confirma el cupo que la orden había reservado antes de pagar, para que el
            // barrido de vencimiento no lo libere ahora que la orden está pagada (ADR 020). Va después
            // del fulfillment para que el envío ya exista al conciliar la franja.
            OrderPaidCupoConfirmDispatcher::class,
            // Facturación: emite el documento fiscal de la orden (IssueInvoiceForOrder).
            OrderPaidInvoiceDispatcher::class,
            // Seguimiento: el pedido pasa a «procesando» (pago confirmado).
            ProcessingOnOrderPaid::class,
        ],

        // Checkout: al crear la orden desde un carrito, reactores idempotentes:
        'orders.order_placed' => [
            // Carrito: lo marca como convertido (MarkCartConverted) por el cart_id del evento.
            OrderPlacedCartConverter::class,
            // Notificaciones: avisa al cliente "pedido recibido, esperando el pago".
            CommerceEventNotificationDispatcher::class,
            // Seguimiento: abre el timeline del pedido en «pendiente».
            OpenTrackingOnOrderPlaced::class,
        ],

        // Pago capturado: puente a la orden + aviso al cliente, ambos idempotentes:
        'payments.captured' => [
            // Marca la orden como pagada (emite orders.order_paid, que a su vez abre su propio abanico).
            PaymentCapturedOrderDispatcher::class,
            // Notificaciones: aviso "pago confirmado".
            CommerceEventNotificationDispatcher::class,
        ],

        // Cancelación de orden (ADR 020): reacciona según la etapa del envío y reembolsa si estaba pagada.
        'orders.order_cancelled' => [
            // Fulfillment (shipments): cancela el envío o dispara la devolución según su estado.
            OrderCancelledFulfillmentDispatcher::class,
            // Pagos: reembolsa si la orden estaba pagada (idempotente; no-op si no estaba capturada).
            OrderCancelledRefundDispatcher::class,
            // Cupo (promise): libera el cupo reservado/confirmado y lo devuelve a capacity, en cualquier
            // etapa (pre o post pago) y venga de POS / manual / cron de expiración (ADR 020).
            OrderCancelledCupoReleaseDispatcher::class,
            // Seguimiento: el pedido pasa a «cancelada» (tolerante: no aplica si ya estaba entregado).
            CancelOnOrderCancelled::class,
        ],

        // Envío creado: aviso al cliente + liga el envío al seguimiento de su pedido (reconcilia multishipping).
        'shipments.shipment_received' => [
            DomainEventNotificationDispatcher::class,
            BindShipmentOnReceived::class,
            // Auto-slot (promise, Módulo 1): pedidos que entran con fecha y sin ventana (Magento/POS).
            AutoSlotOnShipmentReceived::class,
            // Itinerario (shipments): decide propia/tercerizado por departamento destino y arma los tramos.
            BuildItineraryOnShipmentReceived::class,
        ],

        // Reprogramación de entrega: aviso al cliente + seguimiento → «reprogramada» (por envío).
        'shipments.shipment_rescheduled' => [
            DomainEventNotificationDispatcher::class,
            RescheduledOnReschedule::class,
        ],
        // Retiro por el cliente con su propio vehículo (OLA 4.2): aviso «entregado» + el seguimiento pasa a
        // DELIVERED con el picked_up_at del hecho (el envío ya quedó DELIVERED en shipments, autoritativo).
        'shipments.shipment_picked_up_by_customer' => [
            DomainEventNotificationDispatcher::class,
            DeliverShipmentOnCustomerPickup::class,
        ],

        // Hechos de ejecución por envío: aviso al cliente + avance del seguimiento (cargada/en camino/
        // entregado/fallida). ProjectExecutionTracking mapea el tipo a estado visible y aplica tolerante.
        'execution.shipment_loaded' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
            // Estado del envío (shipments.status): SIEMPRE último y nunca lanza (no corta a los demás).
            ShipmentStatusProgressionDispatcher::class,
        ],
        'execution.shipment_departed' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
            // Red de seguridad: si el envío sale sin etiqueta emitida, avisa al supervisor (no bloquea).
            AlertSupervisorOnDispatchWithoutLabels::class,
            // Estado del envío (shipments.status): SIEMPRE último y nunca lanza (no corta a los demás).
            ShipmentStatusProgressionDispatcher::class,
        ],
        // OLA IV (COD, F5): el cobro en destino alimenta la caja del actor (tesorería) y, si es tercerizado,
        // la liquidación del transportista. Cada reactor idempotente por delivery_id (el outbox reentrega).
        'execution.payment_collected' => [
            CarrierCodSettlementDispatcher::class,
            CashCollectionDispatcher::class,
        ],

        'execution.shipment_delivered' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
            // OLA VII: cierra el tramo final de flota propia (el que llega al cliente). Idempotente; no reemite.
            CloseFinalLegOnShipmentDelivered::class,
            // Estado del envío (shipments.status): SIEMPRE último y nunca lanza (no corta a los demás).
            ShipmentStatusProgressionDispatcher::class,
        ],
        // Entrega parcial: mismos reactores que la entrega total (notificación, tracking, estado del envío).
        'execution.shipment_partially_delivered' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
            ShipmentStatusProgressionDispatcher::class,
        ],
        'execution.delivery_failed' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
            // Compensación: una entrega fallida puede proponer/auto-emitir un vale (config-gated).
            DeliveryFailedCompensationReactor::class,
            // Estado del envío (shipments.status): SIEMPRE último y nunca lanza (no corta a los demás).
            ShipmentStatusProgressionDispatcher::class,
        ],
        'execution.delivery_failure_resolved' => [
            DomainEventNotificationDispatcher::class,
            ProjectExecutionTracking::class,
        ],

        // Preparación / asignación a camión / ruta armada: aviso (si aplica) + avance del estado del envío.
        // La notificación va primero (preserva el ruteo previo por prefijo 'execution.'); el reactor de
        // envíos, último.
        'execution.shipment_prepared' => [
            DomainEventNotificationDispatcher::class,
            ShipmentStatusProgressionDispatcher::class,
        ],
        'execution.route_stop_attached' => [
            DomainEventNotificationDispatcher::class,
            // Seguimiento: ubica cada envío en la ruta real y cuenta sus paradas pendientes por delante.
            SyncRouteStopsOnRouteChange::class,
            // Etiquetas: al entrar a una ruta el pedido queda autorizado → se emiten sus etiquetas solo
            // (idempotente/parcial). Cierra el hueco de llegar a la entrega sin etiqueta (chofer sin impresora).
            EmitLabelsOnRouteStopAttached::class,
            ShipmentStatusProgressionDispatcher::class,
        ],
        'execution.route_stop_detached' => [
            DomainEventNotificationDispatcher::class,
            SyncRouteStopsOnRouteChange::class,
        ],
        // La tienda concilió la recepción: si el pedido es de un cliente que retira ahí, se le avisa que ya
        // puede pasar a recogerlo (un aviso por pedido).
        'execution.node_reception_reconciled' => [
            DomainEventNotificationDispatcher::class,
            // Si el chofer no registró su entrega en tienda, la registra el sistema: de ese único hecho
            // (`execution.shipment_dropped_at_store`) salen el «listo para retirar» y el aviso al cliente.
            StoreDropOnReceptionReconciled::class,
        ],
        // El chofer dejó el pedido en la tienda: aviso «listo para recojo» PRIMERO; después el seguimiento
        // marca la llegada (at_store_at). Ambos idempotentes: si el seguimiento falla al guardar, el reintento no repite el aviso.
        'execution.shipment_dropped_at_store' => [
            ReadyForPickupNotificationDispatcher::class,
            AtStoreOnStoreDrop::class,
        ],
        'execution.driver_route_assembled' => [
            DomainEventNotificationDispatcher::class,
            SyncRouteStopsOnRouteChange::class,
            ShipmentStatusProgressionDispatcher::class,
        ],
        // Salto de parada (el chofer salta una parada): aviso al cliente de demora.
        'execution.route_stop_skipped' => [
            DomainEventNotificationDispatcher::class,
        ],
        // Retomar parada saltada: aviso al cliente de que el chofer va en camino.
        'execution.route_stop_unskipped' => [
            DomainEventNotificationDispatcher::class,
        ],
        // Reorden de paradas: solo notificación interna (el cliente no ve el orden exacto).
        'execution.route_stops_reordered' => [
            DomainEventNotificationDispatcher::class,
        ],

        // Plan publicado (encadenamiento automático Fase 3.3): flota ARRASTRA la tripulación del día (chofer
        // del camión) para que la ruta quede visible, execution ARMA la ruta del chofer, y luego el estado
        // del envío avanza a PLANNED. ShipmentStatusProgressionDispatcher SIEMPRE último.
        'planning.plan_published' => [
            EnsureCrewOnPlanPublished::class,
            AssembleRouteOnPlanPublished::class,
            ShipmentStatusProgressionDispatcher::class,
        ],
        // Inicio de la ruta del chofer: fleetops ABRE la salida (Departure → Out) y telemetry liga el trip a
        // la ruta. Ambos idempotentes; no avanzan el estado del envío.
        'execution.driver_route_started' => [
            OpenDepartureOnRouteStarted::class,
            BindTripToRouteOnRouteStarted::class,
        ],
        // Encuesta de satisfacción: aviso al cliente PRIMERO (preserva el ruteo previo por prefijo
        // 'tracking.') + compensación por puntaje bajo (propone un vale si el rating ≤ umbral, config-gated).
        'tracking.satisfaction_survey_recorded' => [
            DomainEventNotificationDispatcher::class,
            LowRatingCompensationReactor::class,
        ],

        // POD por envío del tercerizado (OLA 2.1): aviso al cliente de ENTREGADO con la evidencia del tercero
        // (DomainEventNotificationDispatcher mapea carrier_shipment_delivered → Delivered), el seguimiento cierra
        // el envío con la hora elegida, y shipments cierra el tramo final third_party. Cada reactor es idempotente.
        'carriers.carrier_shipment_delivered' => [
            DomainEventNotificationDispatcher::class,
            DeliverShipmentOnCarrierDelivery::class,
            CloseFinalLegOnCarrierDelivery::class,
        ],
        // Llegada a la ciudad destino del viaje tercerizado (OLA 2.2): aviso de coordinación al cliente con el
        // contacto del proveedor + el seguimiento pasa a «en destino, en coordinación» por cada envío del viaje.
        'carriers.carrier_trip_arrived' => [
            DomainEventNotificationDispatcher::class,
            CoordinateArrivalOnCarrierTripArrived::class,
        ],
    ],

    // Observadores del procesamiento (punto de extensión genérico, ver OutboxObserver). Lista de
    // class-string ligados en el contenedor que ProcessOutboxMessage invoca DESPUÉS de persistir el
    // desenlace de CADA mensaje procesado, aislados en try/catch: un observador nunca cambia el despacho,
    // los reintentos ni el dead-letter. A diferencia de un reactor del abanico, no corta a nadie si falla.
    //
    // Cada contexto puede sumarse desde su propio provider (como las rutas). Hoy:
    //   - Conector SAP: SapNotificationRecorder registra el aviso a SAP de los eventos de despacho
    //     configurados y lo envía async por la cola `sap` (fire-and-forget; lo agrega su provider).
    'observers' => [],

    // Dispatcher por defecto cuando ningún prefijo de 'routes' matchea: hoy NullMessageDispatcher
    // (solo log), reemplazable por un canal catch-all.
    'default_dispatcher' => NullMessageDispatcher::class,

    // Watchdog de self-healing (B5, comando logistics:outbox:watchdog). Detecta mensajes ATASCADOS
    // (despachables, sin despachar, con el lease vencido hace rato: un worker los leaseó y murió, o el
    // backlog dejó de avanzar) y, si auto_redrive está encendido, los re-disponibiliza para el pump.
    // CONSERVADOR por defecto: con auto_redrive en false SOLO detecta y alarma (exit != 0), como health;
    // la remediación automática se habilita explícitamente por entorno. El watchdog nunca borra, nunca
    // toca estados terminales y respeta attempts/backoff.
    'watchdog' => [
        // Habilita la remediación automática (redrive). Default FALSE: solo detecta y alarma.
        'auto_redrive' => (bool) env('OUTBOX_WATCHDOG_AUTO_REDRIVE', false),

        // Segundos que un mensaje despachable puede quedar con su availableAt vencido antes de contar
        // como atascado. Margen GENEROSO sobre el lease (120s): un mensaje realmente en vuelo tiene su
        // availableAt en el futuro, así que nunca se re-disponibiliza por error. Default 15 min.
        'stuck_after_seconds' => (int) env('OUTBOX_WATCHDOG_STUCK_SECONDS', 900),
    ],

    // Poda de retención del outbox (comando logistics:outbox:prune). SOLO estados terminales:
    // dispatched (ventana corta: ya cumplieron su función) y dead_lettered (ventana larga: diagnóstico).
    // NUNCA toca pending/failed.
    'prune' => [
        // Días de retención de mensajes DESPACHADOS (se miden desde dispatched_at).
        'dispatched_days' => (int) env('OUTBOX_PRUNE_DISPATCHED_DAYS', 14),

        // Días de retención de mensajes en DEAD-LETTER (se miden desde created_at). Más largo para
        // poder diagnosticar fallos de entrega antes de descartarlos.
        'dead_lettered_days' => (int) env('OUTBOX_PRUNE_DEAD_LETTERED_DAYS', 90),

        // Filas por lote de borrado (acota el bloqueo).
        'chunk' => (int) env('DB_PRUNE_CHUNK', 5000),

        // Pausa entre lotes en milisegundos (alivia la carga del motor en producción).
        'pause_ms' => (int) env('DB_PRUNE_PAUSE_MS', 100),
    ],
];
