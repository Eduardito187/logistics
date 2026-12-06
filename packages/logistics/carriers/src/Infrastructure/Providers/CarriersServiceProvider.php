<?php

declare(strict_types=1);

namespace Logistics\Carriers\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Carriers\Application\Command\ApproveSettlement\ApproveSettlement;
use Logistics\Carriers\Application\Command\ApproveSettlement\ApproveSettlementHandler;
use Logistics\Carriers\Application\Command\AssignShipmentsToCarrierTrip\AssignShipmentsToCarrierTrip;
use Logistics\Carriers\Application\Command\AssignShipmentsToCarrierTrip\AssignShipmentsToCarrierTripHandler;
use Logistics\Carriers\Application\Command\AttachSettlementDocument\AttachSettlementDocument;
use Logistics\Carriers\Application\Command\AttachSettlementDocument\AttachSettlementDocumentHandler;
use Logistics\Carriers\Application\Command\CancelCarrierTrip\CancelCarrierTrip;
use Logistics\Carriers\Application\Command\CancelCarrierTrip\CancelCarrierTripHandler;
use Logistics\Carriers\Application\Command\CloseCarrierTrip\CloseCarrierTrip;
use Logistics\Carriers\Application\Command\CloseCarrierTrip\CloseCarrierTripHandler;
use Logistics\Carriers\Application\Command\DisputeSettlement\DisputeSettlement;
use Logistics\Carriers\Application\Command\DisputeSettlement\DisputeSettlementHandler;
use Logistics\Carriers\Application\Command\MarkCarrierTripArrived\MarkCarrierTripArrived;
use Logistics\Carriers\Application\Command\MarkCarrierTripArrived\MarkCarrierTripArrivedHandler;
use Logistics\Carriers\Application\Command\MarkSettlementPaid\MarkSettlementPaid;
use Logistics\Carriers\Application\Command\MarkSettlementPaid\MarkSettlementPaidHandler;
use Logistics\Carriers\Application\Command\RateCarrier\RateCarrier;
use Logistics\Carriers\Application\Command\RateCarrier\RateCarrierHandler;
use Logistics\Carriers\Application\Command\ReactivateCarrier\ReactivateCarrier;
use Logistics\Carriers\Application\Command\ReactivateCarrier\ReactivateCarrierHandler;
use Logistics\Carriers\Application\Command\RecordCarrierCodCollected\RecordCarrierCodCollected;
use Logistics\Carriers\Application\Command\RecordCarrierCodCollected\RecordCarrierCodCollectedHandler;
use Logistics\Carriers\Application\Command\RecordCarrierShipmentDelivery\RecordCarrierShipmentDelivery;
use Logistics\Carriers\Application\Command\RecordCarrierShipmentDelivery\RecordCarrierShipmentDeliveryHandler;
use Logistics\Carriers\Application\Command\RegisterCarrier\RegisterCarrier;
use Logistics\Carriers\Application\Command\RegisterCarrier\RegisterCarrierHandler;
use Logistics\Carriers\Application\Command\RemoveShipmentFromCarrierTrip\RemoveShipmentFromCarrierTrip;
use Logistics\Carriers\Application\Command\RemoveShipmentFromCarrierTrip\RemoveShipmentFromCarrierTripHandler;
use Logistics\Carriers\Application\Command\ScheduleCarrierTrip\ScheduleCarrierTrip;
use Logistics\Carriers\Application\Command\ScheduleCarrierTrip\ScheduleCarrierTripHandler;
use Logistics\Carriers\Application\Command\SetCarrierServiceShift\SetCarrierServiceShift;
use Logistics\Carriers\Application\Command\SetCarrierServiceShift\SetCarrierServiceShiftHandler;
use Logistics\Carriers\Application\Command\SetTariff\SetTariff;
use Logistics\Carriers\Application\Command\SetTariff\SetTariffHandler;
use Logistics\Carriers\Application\Command\StartCarrierTrip\StartCarrierTrip;
use Logistics\Carriers\Application\Command\StartCarrierTrip\StartCarrierTripHandler;
use Logistics\Carriers\Application\Command\SubmitSettlement\SubmitSettlement;
use Logistics\Carriers\Application\Command\SubmitSettlement\SubmitSettlementHandler;
use Logistics\Carriers\Application\Command\SuspendCarrier\SuspendCarrier;
use Logistics\Carriers\Application\Command\SuspendCarrier\SuspendCarrierHandler;
use Logistics\Carriers\Application\Contract\CarrierAssignmentReader;
use Logistics\Carriers\Application\Contract\CarrierCorridorReader;
use Logistics\Carriers\Application\Contract\CarrierServiceShifts;
use Logistics\Carriers\Application\Contract\CarrierShipmentLocator;
use Logistics\Carriers\Application\Query\AssignCarrierForVolume\AssignCarrierForVolume;
use Logistics\Carriers\Application\Query\AssignCarrierForVolume\AssignCarrierForVolumeHandler;
use Logistics\Carriers\Application\Query\CheapestCarrierForCorridor\CheapestCarrierForCorridor;
use Logistics\Carriers\Application\Query\CheapestCarrierForCorridor\CheapestCarrierForCorridorHandler;
use Logistics\Carriers\Application\Query\GetCarrierTrip\GetCarrierTrip;
use Logistics\Carriers\Application\Query\GetCarrierTrip\GetCarrierTripHandler;
use Logistics\Carriers\Application\Query\GetSettlement\GetSettlement;
use Logistics\Carriers\Application\Query\GetSettlement\GetSettlementHandler;
use Logistics\Carriers\Application\Query\GetTariffForCorridor\GetTariffForCorridor;
use Logistics\Carriers\Application\Query\GetTariffForCorridor\GetTariffForCorridorHandler;
use Logistics\Carriers\Application\Query\ListCarrierAssignments\ListCarrierAssignments;
use Logistics\Carriers\Application\Query\ListCarrierAssignments\ListCarrierAssignmentsHandler;
use Logistics\Carriers\Application\Query\ListCarrierCorridors\ListCarrierCorridors;
use Logistics\Carriers\Application\Query\ListCarrierCorridors\ListCarrierCorridorsHandler;
use Logistics\Carriers\Application\Query\ListCarriers\ListCarriers;
use Logistics\Carriers\Application\Query\ListCarriers\ListCarriersHandler;
use Logistics\Carriers\Application\Query\ListSettlements\ListSettlements;
use Logistics\Carriers\Application\Query\ListSettlements\ListSettlementsHandler;
use Logistics\Carriers\Domain\Contract\CarrierRepository;
use Logistics\Carriers\Domain\Contract\CarrierTripRepository;
use Logistics\Carriers\Domain\Contract\SettlementRepository;
use Logistics\Carriers\Domain\Contract\TariffRepository;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Repository\EloquentCarrierRepository;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Repository\EloquentCarrierTripRepository;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Repository\EloquentSettlementRepository;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Repository\EloquentTariffRepository;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierAssignmentReader;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierCorridorReader;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierServiceShifts;
use Logistics\Carriers\Infrastructure\ReadSide\DbCarrierShipmentLocator;
use Logistics\Carriers\Infrastructure\ReadSide\NullShiftCatalog;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Transportistas (tarifas por corredor y calificación).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class CarriersServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        RegisterCarrier::class => RegisterCarrierHandler::class,
        SuspendCarrier::class => SuspendCarrierHandler::class,
        ReactivateCarrier::class => ReactivateCarrierHandler::class,
        SetTariff::class => SetTariffHandler::class,
        RateCarrier::class => RateCarrierHandler::class,
        SubmitSettlement::class => SubmitSettlementHandler::class,
        ApproveSettlement::class => ApproveSettlementHandler::class,
        MarkSettlementPaid::class => MarkSettlementPaidHandler::class,
        DisputeSettlement::class => DisputeSettlementHandler::class,
        AttachSettlementDocument::class => AttachSettlementDocumentHandler::class,
        ListCarriers::class => ListCarriersHandler::class,
        GetTariffForCorridor::class => GetTariffForCorridorHandler::class,
        CheapestCarrierForCorridor::class => CheapestCarrierForCorridorHandler::class,
        AssignCarrierForVolume::class => AssignCarrierForVolumeHandler::class,
        ListSettlements::class => ListSettlementsHandler::class,
        GetSettlement::class => GetSettlementHandler::class,
        // Viajes de transportista (carga asignada, auditoría app #4).
        ScheduleCarrierTrip::class => ScheduleCarrierTripHandler::class,
        AssignShipmentsToCarrierTrip::class => AssignShipmentsToCarrierTripHandler::class,
        RemoveShipmentFromCarrierTrip::class => RemoveShipmentFromCarrierTripHandler::class,
        StartCarrierTrip::class => StartCarrierTripHandler::class,
        CloseCarrierTrip::class => CloseCarrierTripHandler::class,
        CancelCarrierTrip::class => CancelCarrierTripHandler::class,
        // POD por envío del tercerizado + llegada a la ciudad (OLA 2.1 / 2.2).
        RecordCarrierShipmentDelivery::class => RecordCarrierShipmentDeliveryHandler::class,
        // COD cobrado por el transportista → su liquidación del período (OLA IV).
        RecordCarrierCodCollected::class => RecordCarrierCodCollectedHandler::class,
        MarkCarrierTripArrived::class => MarkCarrierTripArrivedHandler::class,
        // Turnos de servicio por municipio (OLA 2.3).
        SetCarrierServiceShift::class => SetCarrierServiceShiftHandler::class,
        GetCarrierTrip::class => GetCarrierTripHandler::class,
        ListCarrierAssignments::class => ListCarrierAssignmentsHandler::class,
        // Corredores tarifados (selector de corredor de la app, sin escribir slugs a mano).
        ListCarrierCorridors::class => ListCarrierCorridorsHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(CarrierRepository::class, EloquentCarrierRepository::class);
        $this->app->bind(TariffRepository::class, EloquentTariffRepository::class);
        $this->app->bind(SettlementRepository::class, EloquentSettlementRepository::class);
        $this->app->bind(CarrierTripRepository::class, EloquentCarrierTripRepository::class);
        $this->app->bind(CarrierAssignmentReader::class, DbCarrierAssignmentReader::class);
        $this->app->bind(CarrierCorridorReader::class, DbCarrierCorridorReader::class);
        // Lector que ubica un envío en su viaje (lo usa el puente de COD → liquidación, OLA IV).
        $this->app->bind(CarrierShipmentLocator::class, DbCarrierShipmentLocator::class);
        $this->app->bind(CarrierServiceShifts::class, DbCarrierServiceShifts::class);

        // Catálogo de turnos: lo provee capacity (contrato cross-context). Mientras capacity no ligue su
        // implementación real, un null-object fail-open mantiene la programación de viajes sin bloquear
        // (OLA 2.3). `bindIf` cede ante la implementación real de capacity cuando está presente.
        $this->app->bindIf(ShiftCatalog::class, NullShiftCatalog::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
