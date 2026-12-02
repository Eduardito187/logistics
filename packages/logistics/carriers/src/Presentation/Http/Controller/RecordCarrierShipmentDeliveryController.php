<?php

declare(strict_types=1);

namespace Logistics\Carriers\Presentation\Http\Controller;

use App\Http\Problem\ErrorCode;
use App\Http\Problem\ProblemDetails;
use DateTimeImmutable;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Logistics\Carriers\Application\Command\RecordCarrierShipmentDelivery\RecordCarrierShipmentDelivery;
use Logistics\Carriers\Application\Query\GetCarrierTrip\GetCarrierTrip;
use Logistics\Carriers\Application\ReadModel\CarrierTripView;
use Logistics\Carriers\Domain\Exception\CarrierTripNotFound;
use Logistics\Carriers\Presentation\Http\Request\RecordCarrierShipmentDeliveryRequest;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\Exception\DomainException;

/**
 * `POST /app/carriers/trips/{tripId}/shipments/{shipmentId}/delivery`: el tercerizado (usuario
 * transportadora) sube la prueba de entrega de UN envío (foto + hora elegida o la actual). No cierra el
 * viaje entero. Responde 200 con el estado del viaje; es idempotente por (viaje, envío). Errores en
 * RFC 7807: viaje inexistente o id inválido → 404; envío ajeno al viaje o viaje no en ruta → 422
 * `business_rule_violation`. La autorización por dueño la hace EnsureCarrierScope (modo trip).
 */
final class RecordCarrierShipmentDeliveryController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly Clock $clock,
    ) {}

    public function __invoke(RecordCarrierShipmentDeliveryRequest $request, string $tripId, string $shipmentId): JsonResponse
    {
        try {
            $photoUrl = $request->filled('photo_url') ? $request->string('photo_url')->toString() : null;
            $evidenceId = $request->filled('evidence_id') ? $request->string('evidence_id')->toString() : null;

            $this->commands->dispatch(new RecordCarrierShipmentDelivery(
                tripId: $tripId,
                shipmentId: $shipmentId,
                evidencePhotoUrl: $photoUrl,
                evidenceId: $evidenceId,
                deliveredAt: $this->resolveDeliveredAt($request),
                actorId: $this->actorId($request),
            ));

            $trip = $this->queries->ask(new GetCarrierTrip(tripId: $tripId));
            assert($trip instanceof CarrierTripView);

            return new JsonResponse(['data' => $trip->toArray()]);
        } catch (CarrierTripNotFound | InvalidArgumentException) {
            return ProblemDetails::fromCode(ErrorCode::NotFound, 'Trip not found.')->toResponse($request);
        } catch (DomainException $e) {
            return ProblemDetails::fromCode(ErrorCode::BusinessRuleViolation, $e->getMessage())->toResponse($request);
        }
    }

    /**
     * Hora de entrega: la del cuerpo (ya validada como fecha) o la actual si no vino.
     */
    private function resolveDeliveredAt(Request $request): DateTimeImmutable
    {
        if (!$request->filled('delivered_at')) {
            return $this->clock->now();
        }

        try {
            return new DateTimeImmutable($request->string('delivered_at')->toString());
        } catch (Exception) {
            return $this->clock->now();
        }
    }

    /**
     * Id del usuario autenticado como texto (auditoría del actor). El escaneo nunca confía en el cuerpo.
     */
    private function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return \is_int($id) || \is_string($id) ? (string) $id : '';
    }
}
