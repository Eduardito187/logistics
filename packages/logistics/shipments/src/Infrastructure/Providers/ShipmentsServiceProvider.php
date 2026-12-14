<?php

declare(strict_types=1);

namespace Logistics\Shipments\Infrastructure\Providers;

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Logistics\Network\Application\Contract\ItineraryPlanner;
use Logistics\Shared\Application\HandlerRegistry;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Command\AdvanceShipmentStatus\AdvanceShipmentStatus;
use Logistics\Shipments\Application\Command\AdvanceShipmentStatus\AdvanceShipmentStatusHandler;
use Logistics\Shipments\Application\Command\BuildShipmentItinerary\BuildShipmentItinerary;
use Logistics\Shipments\Application\Command\BuildShipmentItinerary\BuildShipmentItineraryHandler;
use Logistics\Shipments\Application\Command\CancelShipment\CancelShipment;
use Logistics\Shipments\Application\Command\CancelShipment\CancelShipmentHandler;
use Logistics\Shipments\Application\Command\ChangeServiceLevel\ChangeServiceLevel;
use Logistics\Shipments\Application\Command\ChangeServiceLevel\ChangeServiceLevelHandler;
use Logistics\Shipments\Application\Command\GeocodeShipmentAddress\GeocodeShipmentAddress;
use Logistics\Shipments\Application\Command\GeocodeShipmentAddress\GeocodeShipmentAddressHandler;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipmentHandler;
use Logistics\Shipments\Application\Command\RecordCustomerPickup\RecordCustomerPickup;
use Logistics\Shipments\Application\Command\RecordCustomerPickup\RecordCustomerPickupHandler;
use Logistics\Shipments\Application\Command\RescheduleShipmentDelivery\RescheduleShipmentDelivery;
use Logistics\Shipments\Application\Command\RescheduleShipmentDelivery\RescheduleShipmentDeliveryHandler;
use Logistics\Shipments\Application\Command\SetCod\SetCod;
use Logistics\Shipments\Application\Command\SetCod\SetCodHandler;
use Logistics\Shipments\Application\Command\SetDeliverySlot\SetDeliverySlot;
use Logistics\Shipments\Application\Command\SetDeliverySlot\SetDeliverySlotHandler;
use Logistics\Shipments\Application\Contract\BusinessAccountReader;
use Logistics\Shipments\Application\Contract\CatalogMeasurementsReader;
use Logistics\Shipments\Application\Contract\DailyKpisReader;
use Logistics\Shipments\Application\Contract\DeliveryModeReader;
use Logistics\Shipments\Application\Contract\ItineraryNameResolver;
use Logistics\Shipments\Application\Contract\ItineraryRouter;
use Logistics\Shipments\Application\Contract\LiveShipmentEtaReader;
use Logistics\Shipments\Application\Contract\MagentoOrderReader;
use Logistics\Shipments\Application\Contract\NetworkNodeLookup;
use Logistics\Shipments\Application\Contract\OrderLookupReader;
use Logistics\Shipments\Application\Contract\ReturnsWarehouseResolver;
use Logistics\Shipments\Application\Contract\ScannedLabelResolver;
use Logistics\Shipments\Application\Contract\ShipmentBalanceReader;
use Logistics\Shipments\Application\Contract\ShipmentDeliveryEvidenceReader;
use Logistics\Shipments\Application\Contract\ShipmentDispatchFactsReader;
use Logistics\Shipments\Application\Contract\ShipmentLegReader;
use Logistics\Shipments\Application\Contract\ShipmentListReader;
use Logistics\Shipments\Application\Contract\ShipmentProgressReader;
use Logistics\Shipments\Application\Contract\ShipmentRoutingFactsReader;
use Logistics\Shipments\Application\Contract\ShipmentScopeReader;
use Logistics\Shipments\Application\Contract\ShipmentSpreadsheetParser;
use Logistics\Shipments\Application\Contract\ShipmentSummaryReader;
use Logistics\Shipments\Application\Measurement\LineMeasureResolver;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScope;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScopeHandler;
use Logistics\Shipments\Application\Query\CountShipmentsByStatus\CountShipmentsByStatus;
use Logistics\Shipments\Application\Query\CountShipmentsByStatus\CountShipmentsByStatusHandler;
use Logistics\Shipments\Application\Query\FindShipment\FindShipment;
use Logistics\Shipments\Application\Query\FindShipment\FindShipmentHandler;
use Logistics\Shipments\Application\Query\GetBusinessAccountBalance\GetBusinessAccountBalance;
use Logistics\Shipments\Application\Query\GetBusinessAccountBalance\GetBusinessAccountBalanceHandler;
use Logistics\Shipments\Application\Query\GetDailyKpis\GetDailyKpis;
use Logistics\Shipments\Application\Query\GetDailyKpis\GetDailyKpisHandler;
use Logistics\Shipments\Application\Query\GetOrderDispatchFacts\GetOrderDispatchFacts;
use Logistics\Shipments\Application\Query\GetOrderDispatchFacts\GetOrderDispatchFactsHandler;
use Logistics\Shipments\Application\Query\GetShipmentBalance\GetShipmentBalance;
use Logistics\Shipments\Application\Query\GetShipmentBalance\GetShipmentBalanceHandler;
use Logistics\Shipments\Application\Query\GetShipmentDestinationNode\GetShipmentDestinationNode;
use Logistics\Shipments\Application\Query\GetShipmentDestinationNode\GetShipmentDestinationNodeHandler;
use Logistics\Shipments\Application\Query\GetShipmentItinerary\GetShipmentItinerary;
use Logistics\Shipments\Application\Query\GetShipmentItinerary\GetShipmentItineraryHandler;
use Logistics\Shipments\Application\Query\GetShipmentSummary\GetShipmentSummary;
use Logistics\Shipments\Application\Query\GetShipmentSummary\GetShipmentSummaryHandler;
use Logistics\Shipments\Application\Query\ListLowConfidenceAddresses\ListLowConfidenceAddresses;
use Logistics\Shipments\Application\Query\ListLowConfidenceAddresses\ListLowConfidenceAddressesHandler;
use Logistics\Shipments\Application\Query\ListShipmentProducts\ListShipmentProducts;
use Logistics\Shipments\Application\Query\ListShipmentProducts\ListShipmentProductsHandler;
use Logistics\Shipments\Application\Query\ListShipments\ListShipments;
use Logistics\Shipments\Application\Query\ListShipments\ListShipmentsHandler;
use Logistics\Shipments\Application\Query\ListShipmentsByCursor\ListShipmentsByCursor;
use Logistics\Shipments\Application\Query\ListShipmentsByCursor\ListShipmentsByCursorHandler;
use Logistics\Shipments\Application\Query\LookupOrders\LookupOrders;
use Logistics\Shipments\Application\Query\LookupOrders\LookupOrdersHandler;
use Logistics\Shipments\Application\Service\OutsourcingDecision;
use Logistics\Shipments\Domain\Contract\AddressConfidenceScorer;
use Logistics\Shipments\Domain\Contract\Geocoder;
use Logistics\Shipments\Domain\Contract\ShipmentLegRepository;
use Logistics\Shipments\Domain\Contract\ShipmentRepository;
use Logistics\Shipments\Infrastructure\Console\BackfillShipmentCityCommand;
use Logistics\Shipments\Infrastructure\Console\BackfillShipmentLegsCommand;
use Logistics\Shipments\Infrastructure\Console\BackfillShipmentLineMeasurementsCommand;
use Logistics\Shipments\Infrastructure\Console\BackfillShipmentScopeCommand;
use Logistics\Shipments\Infrastructure\Console\RebuildShipmentItinerariesCommand;
use Logistics\Shipments\Infrastructure\Console\SyncShipmentStatusCommand;
use Logistics\Shipments\Infrastructure\Geocoding\CachingGeocoder;
use Logistics\Shipments\Infrastructure\Geocoding\GeocodeScoring;
use Logistics\Shipments\Infrastructure\Geocoding\NominatimGeocoder;
use Logistics\Shipments\Infrastructure\Geocoding\NullGeocoder;
use Logistics\Shipments\Infrastructure\Geocoding\ProvisionalAddressConfidenceScorer;
use Logistics\Shipments\Infrastructure\Ingestion\CsvShipmentSpreadsheetParser;
use Logistics\Shipments\Infrastructure\Ingestion\DelegatingShipmentSpreadsheetParser;
use Logistics\Shipments\Infrastructure\Magento\HttpMagentoOrderReader;
use Logistics\Shipments\Infrastructure\Magento\NullMagentoOrderReader;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\EloquentShipmentLegRepository;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\EloquentShipmentRepository;
use Logistics\Shipments\Infrastructure\ReadModel\CachedDailyKpisReader;
use Logistics\Shipments\Infrastructure\ReadModel\CatalogTablesMeasurementsReader;
use Logistics\Shipments\Infrastructure\ReadModel\DailyKpisCache;
use Logistics\Shipments\Infrastructure\ReadModel\DbDailyKpisReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbDeliveryModeReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbItineraryNameResolver;
use Logistics\Shipments\Infrastructure\ReadModel\DbNetworkNodeLookup;
use Logistics\Shipments\Infrastructure\ReadModel\DbOrderLookupReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentBalanceReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentDeliveryEvidenceReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentDispatchFactsReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentLegReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentListReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentProgressReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentRoutingFactsReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentScopeReader;
use Logistics\Shipments\Infrastructure\ReadModel\DbShipmentSummaryReader;
use Logistics\Shipments\Infrastructure\ReadModel\NetworkItineraryRouter;
use Logistics\Shipments\Infrastructure\ReadModel\NetworkReturnsWarehouseResolver;
use Logistics\Shipments\Infrastructure\ReadModel\QueryBusBusinessAccountReader;
use Logistics\Shipments\Infrastructure\ReadModel\QueryBusLiveShipmentEtaReader;
use Logistics\Shipments\Infrastructure\ReadModel\QueryBusScannedLabelResolver;
use Logistics\Shipments\Infrastructure\ReadModel\ShortReadCache;
use Logistics\Shipments\Presentation\Console\PullMagentoOrdersCommand;
use Logistics\Shipments\Presentation\Console\ReceiveManualShipmentCommand;
use Logistics\Shipments\Presentation\Http\Middleware\EnsureOrderScope;

/**
 * Registro del bounded context Recepción de envíos.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 *
 * @phpstan-type OutsourcingMap array<string, array{carrier_id: string, carrier_hub_node_id: string|null}>
 */
final class ShipmentsServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler del contexto (comandos y consultas).
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        ReceiveShipment::class => ReceiveShipmentHandler::class,
        BuildShipmentItinerary::class => BuildShipmentItineraryHandler::class,
        CancelShipment::class => CancelShipmentHandler::class,
        AdvanceShipmentStatus::class => AdvanceShipmentStatusHandler::class,
        SetDeliverySlot::class => SetDeliverySlotHandler::class,
        SetCod::class => SetCodHandler::class,
        ChangeServiceLevel::class => ChangeServiceLevelHandler::class,
        RescheduleShipmentDelivery::class => RescheduleShipmentDeliveryHandler::class,
        RecordCustomerPickup::class => RecordCustomerPickupHandler::class,
        GeocodeShipmentAddress::class => GeocodeShipmentAddressHandler::class,
        FindShipment::class => FindShipmentHandler::class,
        ListShipments::class => ListShipmentsHandler::class,
        ListShipmentsByCursor::class => ListShipmentsByCursorHandler::class,
        ListShipmentProducts::class => ListShipmentProductsHandler::class,
        ListLowConfidenceAddresses::class => ListLowConfidenceAddressesHandler::class,
        GetShipmentSummary::class => GetShipmentSummaryHandler::class,
        CountShipmentsByStatus::class => CountShipmentsByStatusHandler::class,
        GetDailyKpis::class => GetDailyKpisHandler::class,
        GetShipmentItinerary::class => GetShipmentItineraryHandler::class,
        GetShipmentBalance::class => GetShipmentBalanceHandler::class,
        GetBusinessAccountBalance::class => GetBusinessAccountBalanceHandler::class,
        LookupOrders::class => LookupOrdersHandler::class,
        CheckShipmentScope::class => CheckShipmentScopeHandler::class,
        // Hechos de despacho de `shipments` que consume la puerta de ejecución (asignar camión, alcance POD),
        // para que esa Presentation no lea el esquema de este contexto directo (meta extraíble a microservicio).
        GetOrderDispatchFacts::class => GetOrderDispatchFactsHandler::class,
        GetShipmentDestinationNode::class => GetShipmentDestinationNodeHandler::class,
    ];

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-shipments.php', 'logistics-shipments');

        $this->app->bind(ShipmentRepository::class, EloquentShipmentRepository::class);

        // Tramos del envío (modelo hub-and-spoke, cimiento): repositorio del agregado ShipmentItinerary y
        // lado de lectura SQL de sus tramos (lo consumirán las olas de ruteo/UI/mapas).
        $this->app->bind(ShipmentLegRepository::class, EloquentShipmentLegRepository::class);
        $this->app->bind(ShipmentLegReader::class, function ($app): ShipmentLegReader {
            return new DbShipmentLegReader($app->make(ConnectionInterface::class));
        });

        // Resolución de nombres del itinerario (OLA VII — puntos de control por tramo): traduce en lote los
        // ids de nodo y de transportadora a su nombre para la exposición, sin UUID a la vista ni acople de
        // dominios (lee `network_nodes` y `carriers` en solo lectura).
        $this->app->bind(ItineraryNameResolver::class, function ($app): ItineraryNameResolver {
            return new DbItineraryNameResolver($app->make(ConnectionInterface::class));
        });

        // Construcción del itinerario (decisión propia/tercerizado + ruteo de la red):
        //  - ItineraryRouter: puerta propia de shipments que DELEGA en el planificador de la red (`network`),
        //    para no acoplar la aplicación de shipments al contrato concreto de otro contexto.
        //  - OutsourcingDecision: política que lee el mapa `outsourcing` (departamento destino → terceriza).
        //  - ShipmentRoutingFactsReader: lado de lectura de los extremos del envío que alimentan el router.
        $this->app->bind(ItineraryRouter::class, function ($app): ItineraryRouter {
            return new NetworkItineraryRouter($app->make(ItineraryPlanner::class));
        });
        $this->app->singleton(OutsourcingDecision::class, function ($app): OutsourcingDecision {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $raw = $config->get('logistics-shipments.outsourcing', []);

            return new OutsourcingDecision(self::outsourcingMap(is_array($raw) ? $raw : []));
        });
        $this->app->bind(ShipmentRoutingFactsReader::class, function ($app): ShipmentRoutingFactsReader {
            return new DbShipmentRoutingFactsReader($app->make(ConnectionInterface::class));
        });

        // Lado de lectura (CQRS) del listado de envíos: implementación SQL que empuja los filtros a la
        // base y no reconstruye el agregado (ver ShipmentListReader).
        $this->app->bind(ShipmentListReader::class, DbShipmentListReader::class);

        // Avance operativo de los envíos (camión, preparado, cargado, entregado, etiquetas) para el listado
        // de la app: lectura cruzada de solo lectura de ejecución/planificación/flota/etiquetas, en lote.
        $this->app->bind(ShipmentProgressReader::class, function ($app): ShipmentProgressReader {
            return new DbShipmentProgressReader($app->make(ConnectionInterface::class));
        });

        // Saldo «x de n» (backorder, OLA 4.5): entregado vs pendiente por SKU/bulto, derivado del estado por
        // bulto (OLA 0.1). Lectura cruzada read-only de shipments + ejecución, en lote.
        $this->app->bind(ShipmentBalanceReader::class, function ($app): ShipmentBalanceReader {
            return new DbShipmentBalanceReader($app->make(ConnectionInterface::class));
        });

        // Cuenta B2B que originó el pedido (OLA 4): se resuelve por el QueryBus de commerce/accounts
        // (GetAccount) para heredar el default de transporte y exponer sus condiciones. Tolerante.
        $this->app->bind(BusinessAccountReader::class, function ($app): BusinessAccountReader {
            return new QueryBusBusinessAccountReader($app->make(QueryBus::class));
        });

        // Evidencia de la entrega (firma / foto / documento) de los envíos entregados: lectura cruzada de solo
        // lectura de las tablas de ejecución, en lote por página.
        $this->app->bind(ShipmentDeliveryEvidenceReader::class, function ($app): ShipmentDeliveryEvidenceReader {
            return new DbShipmentDeliveryEvidenceReader($app->make(ConnectionInterface::class));
        });

        // Modalidad de entrega (domicilio / recojo en tienda) derivada del tipo del nodo destino: lectura de
        // la red en solo lectura, en lote por página.
        $this->app->bind(DeliveryModeReader::class, function ($app): DeliveryModeReader {
            return new DbDeliveryModeReader($app->make(ConnectionInterface::class));
        });

        // Consulta abierta de pedidos (GET /app/orders/lookup): lectura puntual de envíos, seguimiento, rutas
        // y red; la etiqueta escaneada se resuelve preguntándole al contexto de etiquetas por su QueryBus.
        $this->app->bind(OrderLookupReader::class, function ($app): OrderLookupReader {
            return new DbOrderLookupReader($app->make(ConnectionInterface::class));
        });
        $this->app->bind(ScannedLabelResolver::class, function ($app): ScannedLabelResolver {
            return new QueryBusScannedLabelResolver($app->make(QueryBus::class));
        });

        // Alcance por rol (ciudad / tienda / asignación): regla única que usan el listado, `can_process` de
        // la consulta de pedidos y la guarda de escrituras (middleware `order.scope`).
        $this->app->bind(LiveShipmentEtaReader::class, function ($app): LiveShipmentEtaReader {
            return new QueryBusLiveShipmentEtaReader($app->make(QueryBus::class));
        });

        $this->app->bind(ShipmentScopeReader::class, function ($app): ShipmentScopeReader {
            return new DbShipmentScopeReader($app->make(ConnectionInterface::class));
        });

        // Hechos de despacho del envío (envíos del pedido; nodo destino del POD): lectura SQL de solo lectura
        // que consume la puerta de ejecución por el QueryBus, sin acoplar su Presentation a `shipments`.
        $this->app->bind(ShipmentDispatchFactsReader::class, function ($app): ShipmentDispatchFactsReader {
            return new DbShipmentDispatchFactsReader($app->make(ConnectionInterface::class));
        });

        // Lecturas agregadas de tablero (resumen de envíos, conteo por estado, KPIs del día): SQL de solo
        // lectura + caché CORTA de la forma primitiva (store por defecto si no se configura otro).
        $this->app->bind(ShortReadCache::class, function ($app): ShortReadCache {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $store = $config->get('logistics-shipments.read_cache.store');

            /** @var CacheFactory $cacheFactory */
            $cacheFactory = $app->make(CacheFactory::class);

            return new ShortReadCache(
                $cacheFactory->store(is_string($store) && $store !== '' ? $store : null),
                (int) $config->get('logistics-shipments.read_cache.ttl', 45),
            );
        });
        $this->app->bind(ShipmentSummaryReader::class, function ($app): ShipmentSummaryReader {
            return new DbShipmentSummaryReader($app->make(ConnectionInterface::class), $app->make(ShortReadCache::class));
        });
        // KPIs del día (lectura caliente del tablero): caché dedicada con anti-stampede
        // (`Cache::flexible`) e invalidación POR EVENTO del outbox (generación por día). El decorador
        // {@see CachedDailyKpisReader} envuelve al lector EN VIVO {@see DbDailyKpisReader} y es la ÚNICA
        // capa de caché de los KPIs, para que la invalidación no quede derrotada por un segundo caché.
        // La misma instancia singleton de {@see DailyKpisCache} la usa el observador del outbox
        // (DailyKpisCacheInvalidator) para invalidar: así el lector lee la generación y el observador la
        // sube contra el MISMO store. Degradable: si Valkey cae, se lee en vivo.
        $this->app->singleton(DailyKpisCache::class, function ($app): DailyKpisCache {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $store = $config->get('logistics-shipments.kpis_cache.store');

            /** @var CacheFactory $cacheFactory */
            $cacheFactory = $app->make(CacheFactory::class);
            $repository = $cacheFactory->store(is_string($store) && $store !== '' ? $store : null);
            assert($repository instanceof CacheRepository);

            return new DailyKpisCache(
                $repository,
                (bool) $config->get('logistics-shipments.kpis_cache.enabled', true),
                (int) $config->get('logistics-shipments.kpis_cache.ttl_fresh', 15),
                (int) $config->get('logistics-shipments.kpis_cache.ttl_stale', 90),
            );
        });
        $this->app->bind(DailyKpisReader::class, function ($app): DailyKpisReader {
            return new CachedDailyKpisReader(
                new DbDailyKpisReader($app->make(ConnectionInterface::class)),
                $app->make(DailyKpisCache::class),
            );
        });

        // Código de tienda/CD → id de nodo (regla del nodo destino del ingreso): lectura de la red.
        $this->app->bind(NetworkNodeLookup::class, function ($app): NetworkNodeLookup {
            return new DbNetworkNodeLookup($app->make(ConnectionInterface::class));
        });

        // Resolución del almacén central de retornos (cancelación con logística inversa): lee la red en
        // solo lectura por el query builder, sin acoplar el dominio de `network`. Es el último recurso de
        // OrderCancelledFulfillmentDispatcher (tras el nodo destino del envío y el id por env).
        $this->app->bind(ReturnsWarehouseResolver::class, function ($app): ReturnsWarehouseResolver {
            return new NetworkReturnsWarehouseResolver($app->make(ConnectionInterface::class));
        });

        // Foto de medidas por línea (Roadmap 02, Fase 2.1): lectura cruzada read-only de las tablas del
        // catálogo (sin depender de su dominio) + resolutor de la cascada producto → categoría → default.
        $this->app->bind(CatalogMeasurementsReader::class, function ($app): CatalogMeasurementsReader {
            return new CatalogTablesMeasurementsReader($app->make(ConnectionInterface::class));
        });
        $this->app->bind(LineMeasureResolver::class, function ($app): LineMeasureResolver {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new LineMeasureResolver(
                $app->make(CatalogMeasurementsReader::class),
                (float) $config->get('logistics-shipments.measurements.default_unit_weight_kg', LineMeasureResolver::FALLBACK_WEIGHT_KG),
                (float) $config->get('logistics-shipments.measurements.default_unit_volume_m3', LineMeasureResolver::FALLBACK_VOLUME_M3),
            );
        });

        // Parser de planillas de carga (SHP-06): detecta el formato por el contenido. Hoy procesa CSV
        // (librería estándar, sin dependencias) y reconoce binarios de Excel para devolver un error
        // accionable (exportar a CSV) en vez de leerlos como texto.
        $this->app->bind(ShipmentSpreadsheetParser::class, function ($app): ShipmentSpreadsheetParser {
            return new DelegatingShipmentSpreadsheetParser($app->make(CsvShipmentSpreadsheetParser::class));
        });

        // Lector de pedidos de Magento (SHP-07): adaptador HTTP real si hay base_url; si no, el stub
        // neutro, para que la app arranque sin credenciales. La selección se resuelve lazy, al primer uso.
        $this->app->singleton(MagentoOrderReader::class, function ($app): MagentoOrderReader {
            /** @var Config $config */
            $config = $app->make(Config::class);

            $baseUrl = $config->get('logistics-shipments.magento.base_url');
            $accessToken = $config->get('logistics-shipments.magento.access_token');
            if (!is_string($baseUrl) || $baseUrl === '' || !is_string($accessToken) || $accessToken === '') {
                return new NullMagentoOrderReader;
            }

            return new HttpMagentoOrderReader(
                $app->make(HttpClient::class),
                $baseUrl,
                $accessToken,
                (string) $config->get('logistics-shipments.magento.status', 'processing'),
                (int) $config->get('logistics-shipments.magento.page_size', 100),
                (int) $config->get('logistics-shipments.magento.timeout', 10),
                self::stringMap($config->get('logistics-shipments.magento.pickup_location_map', [])),
                self::stringList($config->get('logistics-shipments.magento.pickup_code_attributes', ['pickup_location_code'])),
            );
        });

        // Geocodificador de direcciones: Nominatim/OSM (open-source self-host, sin clave) o el stub
        // neutro, según config (driver) con 'nominatim' por defecto, para que la app arranque y se
        // desarrolle sin servicios de pago (ADR: I/O externo configurable y degradable). Se resuelve
        // lazy, al primer uso.
        $this->app->singleton(Geocoder::class, function ($app): Geocoder {
            /** @var Config $config */
            $config = $app->make(Config::class);

            $geocoder = self::makeGeocoder($app->make(HttpClient::class), $app->make(CacheFactory::class), $config);

            return self::withPersistentCache($geocoder, $app->make(ConnectionInterface::class), $config);
        });

        // Scorer del INGRESO (y del seeder): provisional, local y sin I/O. El ingreso corre dentro de un
        // request/transacción de usuario, donde no se hace HTTP síncrono a terceros (regla del proyecto):
        // la geocodificación real (el Geocoder de arriba) la hace después, asíncrona, el comando
        // GeocodeShipmentAddress vía el worker del outbox.
        $this->app->bind(AddressConfidenceScorer::class, function ($app): AddressConfidenceScorer {
            /** @var Config $config */
            $config = $app->make(Config::class);

            return new ProvisionalAddressConfidenceScorer(
                (int) $config->get('logistics-shipments.geocoder.provisional.with_coordinates', 70),
                (int) $config->get('logistics-shipments.geocoder.provisional.without_coordinates', 30),
            );
        });
    }

    /**
     * Selecciona y arma el geocodificador según la configuración del contexto.
     */
    private static function makeGeocoder(HttpClient $http, CacheFactory $cacheFactory, Config $config): Geocoder
    {
        $driver = $config->get('logistics-shipments.geocoder.driver');
        $driver = is_string($driver) && $driver !== '' ? strtolower($driver) : null;

        $nominatimEnabled = (bool) $config->get('logistics-shipments.geocoder.nominatim.enabled', true);

        // AUTO: Nominatim si está habilitado; si no, el stub neutro. (Sin servicios de pago.)
        if ($driver === null) {
            $driver = $nominatimEnabled ? 'nominatim' : 'null';
        }

        $store = $config->get('logistics-shipments.geocoder.cache_store');
        $cache = $cacheFactory->store(is_string($store) && $store !== '' ? $store : null);

        $scoringConfig = $config->get('logistics-shipments.geocoder.scoring');
        $scoring = GeocodeScoring::fromConfig(is_array($scoringConfig) ? $scoringConfig : []);

        $cacheTtl = (int) $config->get('logistics-shipments.geocoder.cache_ttl', 2592000);

        if ($driver === 'nominatim') {
            return new NominatimGeocoder(
                $http,
                $cache,
                $scoring,
                (string) $config->get('logistics-shipments.geocoder.nominatim.endpoint'),
                (string) $config->get('logistics-shipments.geocoder.nominatim.user_agent'),
                (string) $config->get('logistics-shipments.geocoder.nominatim.country_codes', 'bo'),
                (string) $config->get('logistics-shipments.geocoder.nominatim.language', 'es'),
                (int) $config->get('logistics-shipments.geocoder.nominatim.timeout', 5),
                $cacheTtl,
                (int) $config->get('logistics-shipments.geocoder.nominatim.min_interval_ms', 1000),
            );
        }

        return new NullGeocoder;
    }

    /**
     * Envuelve el geocoder real con el decorador de DEDUP PERSISTENTE (tabla geocoding_cache), salvo que
     * se deshabilite por config o que el geocoder sea el stub neutro (NullGeocoder): el stub no hace I/O
     * ni resuelve nada real, así que cachear sus respuestas solo ensuciaría la tabla.
     */
    private static function withPersistentCache(Geocoder $geocoder, ConnectionInterface $connection, Config $config): Geocoder
    {
        $enabled = (bool) $config->get('logistics-shipments.geocoder.persistent_cache.enabled', true);
        if (!$enabled || $geocoder instanceof NullGeocoder) {
            return $geocoder;
        }

        $provider = $config->get('logistics-shipments.geocoder.driver');
        $provider = is_string($provider) && $provider !== '' ? strtolower($provider) : 'nominatim';

        $country = (string) $config->get('logistics-shipments.geocoder.nominatim.country_codes', 'bo');

        return new CachingGeocoder($geocoder, $connection, $provider, $country);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Vistas del contexto (parciales Blade del admin: mapa de entrega y pedidos del cliente).
        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'logistics-shipments');

        // Guarda de alcance de las escrituras de operación: 403 con `code` propio si el pedido o el envío no
        // es del alcance del usuario. La usan también las rutas de etiquetas y de ejecución.
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('order.scope', EnsureOrderScope::class);

        /** @var HandlerRegistry $registry */
        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                ReceiveManualShipmentCommand::class,
                PullMagentoOrdersCommand::class,
                BackfillShipmentLineMeasurementsCommand::class,
                BackfillShipmentCityCommand::class,
                BackfillShipmentScopeCommand::class,
                BackfillShipmentLegsCommand::class,
                RebuildShipmentItinerariesCommand::class,
                SyncShipmentStatusCommand::class,
            ]);
        }
    }

    /**
     * Normaliza el mapa `outsourcing` de config al shape que consume {@see OutsourcingDecision}: descarta
     * entradas sin departamento o sin `carrier_id`, y deja `carrier_hub_node_id` en null si falta.
     *
     * @param  array<array-key, mixed> $raw
     * @return OutsourcingMap
     */
    private static function outsourcingMap(array $raw): array
    {
        $map = [];
        foreach ($raw as $department => $entry) {
            if (!is_string($department) || !is_array($entry)) {
                continue;
            }

            $key = strtolower(trim($department));
            $carrierId = is_string($entry['carrier_id'] ?? null) ? trim($entry['carrier_id']) : '';
            if ($key === '' || $carrierId === '') {
                continue;
            }

            $hub = is_string($entry['carrier_hub_node_id'] ?? null) ? trim($entry['carrier_hub_node_id']) : '';
            $map[$key] = [
                'carrier_id' => $carrierId,
                'carrier_hub_node_id' => $hub !== '' ? $hub : null,
            ];
        }

        return $map;
    }

    /**
     * Mapa de config a `array<string, string>` (descarta claves o valores no texto o vacíos).
     *
     * @return array<string, string>
     */
    private static function stringMap(mixed $raw): array
    {
        $map = [];
        foreach (is_array($raw) ? $raw : [] as $key => $value) {
            if (is_string($key) && is_scalar($value) && trim($key) !== '' && trim((string) $value) !== '') {
                $map[trim($key)] = trim((string) $value);
            }
        }

        return $map;
    }

    /**
     * Lista de config a `list<string>` (descarta valores no texto o vacíos).
     *
     * @return list<string>
     */
    private static function stringList(mixed $raw): array
    {
        $list = [];
        foreach (is_array($raw) ? $raw : [] as $value) {
            if (is_string($value) && trim($value) !== '') {
                $list[] = trim($value);
            }
        }

        return $list;
    }
}
