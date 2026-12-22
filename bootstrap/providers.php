<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\SlowQueryLoggingServiceProvider;
use Commerce\Accounts\Infrastructure\Providers\AccountsServiceProvider;
use Commerce\Cart\Infrastructure\Providers\CartServiceProvider;
use Commerce\Catalog\Infrastructure\Providers\CatalogServiceProvider;
use Commerce\Invoicing\Infrastructure\Providers\InvoicingServiceProvider;
use Commerce\Orders\Infrastructure\Providers\OrdersServiceProvider;
use Commerce\Payments\Infrastructure\Providers\PaymentsServiceProvider;
use Commerce\Pricing\Infrastructure\Providers\PricingServiceProvider;
use Commerce\Promotions\Infrastructure\Providers\PromotionsServiceProvider;
use Commerce\Search\Infrastructure\Providers\SearchServiceProvider;
use Logistics\Access\Infrastructure\Providers\AccessServiceProvider;
use Logistics\Capacity\Infrastructure\Providers\CapacityServiceProvider;
use Logistics\Carriers\Infrastructure\Providers\CarriersServiceProvider;
use Logistics\Compensation\Infrastructure\Providers\CompensationServiceProvider;
use Logistics\Coverage\Infrastructure\Providers\CoverageServiceProvider;
use Logistics\Customs\Infrastructure\Providers\CustomsServiceProvider;
use Logistics\Execution\Infrastructure\Providers\ExecutionServiceProvider;
use Logistics\Fleet\Infrastructure\Providers\FleetServiceProvider;
use Logistics\FleetOps\Infrastructure\Providers\FleetOpsServiceProvider;
use Logistics\Inbound\Infrastructure\Providers\InboundServiceProvider;
use Logistics\Inventory\Infrastructure\Providers\InventoryServiceProvider;
use Logistics\Labels\Infrastructure\Providers\LabelsServiceProvider;
use Logistics\Network\Infrastructure\Providers\NetworkServiceProvider;
use Logistics\Notifications\Infrastructure\Providers\NotificationsServiceProvider;
use Logistics\Outbox\Infrastructure\Providers\OutboxServiceProvider;
use Logistics\Planning\Infrastructure\Providers\PlanningServiceProvider;
use Logistics\Procurement\Infrastructure\Providers\ProcurementServiceProvider;
use Logistics\Promise\Infrastructure\Providers\PromiseServiceProvider;
use Logistics\Replenishment\Infrastructure\Providers\ReplenishmentServiceProvider;
use Logistics\Returns\Infrastructure\Providers\ReturnsServiceProvider;
use Logistics\Rules\Infrastructure\Providers\RulesServiceProvider;
use Logistics\SapConnector\Infrastructure\Providers\SapConnectorServiceProvider;
use Logistics\SellerPortal\Infrastructure\Providers\SellerPortalServiceProvider;
use Logistics\Sellers\Infrastructure\Providers\SellersServiceProvider;
use Logistics\Service\Infrastructure\Providers\ServiceServiceProvider;
use Logistics\Settings\Infrastructure\Providers\SettingsServiceProvider;
use Logistics\Settlement\Infrastructure\Providers\SettlementServiceProvider;
use Logistics\Shared\Infrastructure\Providers\SharedServiceProvider;
use Logistics\Shipments\Infrastructure\Providers\ShipmentsServiceProvider;
use Logistics\Telemetry\Infrastructure\Providers\TelemetryServiceProvider;
use Logistics\Tracking\Infrastructure\Providers\TrackingServiceProvider;
use Logistics\Treasury\Infrastructure\Providers\TreasuryServiceProvider;
use Logistics\Warehouse\Infrastructure\Providers\WarehouseServiceProvider;

// Única fuente de verdad del orden de registro: todos los logistics/* están en
// `extra.laravel.dont-discover` del composer.json raíz. Un package nuevo se agrega en
// los DOS lugares en el mismo cambio (bug de doble registro visto en dis-commerce).
//
// OJO: `php artisan filament:install` reescribe este archivo y pierde el orden; revisarlo
// después de correr cualquier instalador.
return [
    AppServiceProvider::class,

    // Observabilidad (auditoría M-6): registra el listener de consultas lentas (DB::listen) cuando
    // SLOW_QUERY_LOG_ENABLED está activo. Coste cero si no se habilita.
    SlowQueryLoggingServiceProvider::class,

    // Autenticación y autorización de las tres puertas de la API (Sanctum, roles,
    // credenciales por canal y de servicio). Temprano: expone alias de middleware,
    // rate limiters y gates que los contextos usan.
    AuthServiceProvider::class,

    // Núcleo compartido primero: expone el HandlerRegistry (CQRS) y los buses que los
    // contextos usan al registrar sus handlers, además del outbox y la configuración versionada.
    SharedServiceProvider::class,
    OutboxServiceProvider::class,
    SettingsServiceProvider::class,

    // Access: identidad, RBAC dinámico (roles y permisos) y tokens de integración. Autoridad de
    // autorización de la plataforma; aporta alias de middleware (access.token / access.permission) que
    // los contextos usan en sus rutas. Temprano, tras el núcleo compartido y el outbox del que depende.
    AccessServiceProvider::class,

    // Red y datos base
    NetworkServiceProvider::class,
    CoverageServiceProvider::class,
    FleetServiceProvider::class,
    FleetOpsServiceProvider::class,

    // Flujo de un envío
    ShipmentsServiceProvider::class,
    PlanningServiceProvider::class,
    LabelsServiceProvider::class,
    ExecutionServiceProvider::class,

    // Visibilidad
    TrackingServiceProvider::class,
    TelemetryServiceProvider::class,
    NotificationsServiceProvider::class,

    // Compensación por problemas de entrega (vales/cupones de un solo uso). Se alimenta de execution.* y
    // tracking.* por reactores del outbox (ver logistics-outbox.php).
    CompensationServiceProvider::class,

    // Motor de reglas de negocio (B7, scaffolding): observa el outbox y SIMULA «cuando X entonces Y»
    // (dry-run + auditoría append-only). Ejecución APAGADA (flag RULES_ENGINE_EXECUTE). Depende de shared+outbox.
    RulesServiceProvider::class,

    // Fase 2 — Prometer: cupos, promesa, conector SAP y transportistas
    CapacityServiceProvider::class,
    PromiseServiceProvider::class,
    SapConnectorServiceProvider::class,
    CarriersServiceProvider::class,

    // Marketplace / sellers (ADR 017, Fase 1): el seller como party. Depende solo del núcleo
    // compartido y el outbox (ya registrados arriba); el stock e inbound de terceros llegan en fases siguientes.
    SellersServiceProvider::class,

    // Procurement (OLA II/F1): proveedores + órdenes de compra → recepción de stock PROPIO. Emite el evento
    // procurement.purchase_order_received que inventory consume por outbox. Depende solo de shared+outbox.
    ProcurementServiceProvider::class,

    // Customs (OLA III/F2): depósito transitorio aduanero (régimen de importación). Emite el evento PIN
    // customs.goods_nationalized que inventory consume por outbox para crear stock PROPIO al nacionalizar.
    CustomsServiceProvider::class,

    // OLA IV: Treasury (F5, caja/tesorería del COD) y Replenishment (F7, reposición + recojo multi-origen).
    // Ambos dependen solo de shared+outbox; emiten/consumen por el outbox (ver logistics-outbox.php).
    TreasuryServiceProvider::class,
    ReplenishmentServiceProvider::class,

    // Marketplace fases 2-5 (ADR 017): recepción de proveedores (inbound usa capacity, ya registrado),
    // inventario con atribución de dueño, liquidación de sellers, devoluciones (logística inversa) y el
    // portal de autoservicio del seller (usa el token/permiso de Access, ya registrado arriba).
    InboundServiceProvider::class,
    InventoryServiceProvider::class,
    // WMS propio (OLA 3, decisión D4: reemplaza a Lisa/SAP). Maestro de ubicaciones de almacén e
    // inventario por ubicación; base del picking. Lecturas cross-context read-only (network/inventory por
    // DB), sin dependencia de package → extraíble a microservicio.
    WarehouseServiceProvider::class,
    SettlementServiceProvider::class,
    ReturnsServiceProvider::class,
    // Servicio técnico amplio (OLA 5, D5): órdenes de servicio (instalación/entrega/despacho/reparación),
    // agenda del técnico, evidencia. Contexto propio; nace de un pedido/envío o independiente.
    ServiceServiceProvider::class,
    SellerPortalServiceProvider::class,

    // Comercio / frente ecommerce (ADR 018, Fase 0): familia de contextos `commerce/*`. Dependen solo
    // del núcleo compartido y el outbox (ya registrados arriba); se integran con la logística aguas abajo
    // por eventos de outbox (una orden pagada → shipment), nunca por llamadas directas entre familias.
    CatalogServiceProvider::class,
    PricingServiceProvider::class,
    PromotionsServiceProvider::class,
    SearchServiceProvider::class,
    AccountsServiceProvider::class,
    CartServiceProvider::class,
    PaymentsServiceProvider::class,
    InvoicingServiceProvider::class,
    // Orders al final del bloque de comercio: su puente a fulfillment (Infrastructure) reutiliza
    // `shipments`, ya registrado más arriba; sus adaptadores de outbox se enganchan en el config del outbox.
    OrdersServiceProvider::class,

    // Admin web (al final: los resources de cada contexto ya están registrados)
    AdminPanelProvider::class,
];
