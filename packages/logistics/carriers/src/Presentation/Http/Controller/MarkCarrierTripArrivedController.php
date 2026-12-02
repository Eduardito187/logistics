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
use Logistics\Carriers\Application\Command\MarkCarrierTripArrived\MarkCarrierTripArrived;
use Logistics\Carriers\Application\Query\GetCarrierTrip\GetCarrierTrip;
use Logistics\Carriers\Application\ReadModel\CarrierTripView;
use Logistics\Carriers\Domain\Exception\CarrierTripNotFound;
use Logistics\Carriers\Presentation\Http\Request\MarkCarrierTripArrivedRequest;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\Exception\DomainException;

/**
 * `POST /app/carriers/trips/{tripId}/arrived`: el tercerizado marca que el viaje llegó a la ciudad destino
 * (hito de coordinación, OLA 2.2). No cierra el viaje. Responde 200 con el estado del viaje; es idempotente.
 * Errores en RFC 7807: viaje inexistente o id inválido → 404; viaje no en ruta → 422
 * `business_rule_violation`. La autorización por dueño la hace EnsureCarrierScope (modo trip).
 */
final class MarkCarrierTripArrivedController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly Clock $clock,
    ) {}

    public function __invoke(MarkCarrierTripArrivedRequest $request, string $tripId): JsonResponse
    {
        try {
            $municipality = $request->filled('destination_municipality')
                ? $request->string('destination_municipality')->toString()
                : null;

            $this->commands->dispatch(new MarkCarrierTripArrived(
                tripId: $tripId,
                destinationMunicipality: $municipality,
                arrivedAt: $this->resolveArrivedAt($request),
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
     * Hora de llegada: la del cuerpo (ya validada como fecha) o la actual si no vino.
     */
    private function resolveArrivedAt(Request $request): DateTimeImmutable
    {
        if (!$request->filled('arrived_at')) {
            return $this->clock->now();
        }

        try {
            return new DateTimeImmutable($request->string('arrived_at')->toString());
        } catch (Exception) {
            return $this->clock->now();
        }
    }

    private function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return \is_int($id) || \is_string($id) ? (string) $id : '';
    }
}
