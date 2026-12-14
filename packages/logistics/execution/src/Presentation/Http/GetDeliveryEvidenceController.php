<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Execution\Application\Query\GetDeliveryEvidence\GetDeliveryEvidence;
use Logistics\Execution\Application\ReadModel\DeliveryEvidenceView;
use Logistics\Execution\Presentation\Support\EvidenceFileUrl;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScope;
use Logistics\Shipments\Application\ReadModel\ShipmentScopeDecision;
use Logistics\Shipments\Presentation\Http\Support\ScopeActorResolver;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /app/deliveries/{shipmentId}/evidence — lista las evidencias del envío con su ESTADO DE VALIDACIÓN
 * anti-fraude (pending|ok|review|mismatch), más recientes primero. La app muestra el estado por evidencia.
 */
final class GetDeliveryEvidenceController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        // Alcance por rol (ciudad / nodo / asignación): la evidencia lleva PII del cliente (firma, documento,
        // fotos) y enlaces firmados para verla. Se valida ANTES de resolver cualquier URL, así una URL firmada
        // nunca se filtra a quien está fuera de alcance. Oficina / admin / supervisor pasan (actor sin límite).
        $actor = ScopeActorResolver::fromUser($request->user());
        if (!$actor->unrestricted) {
            /** @var ShipmentScopeDecision $decision */
            $decision = $this->queryBus->ask(new CheckShipmentScope($actor, shipmentIds: [$shipmentId]));
            if (!$decision->allowed) {
                return $this->problem((string) $decision->code, (string) $decision->message, Response::HTTP_FORBIDDEN);
            }
        }

        /** @var list<DeliveryEvidenceView> $views */
        $views = $this->queryBus->ask(new GetDeliveryEvidence($shipmentId));

        return new JsonResponse([
            // `url`: enlace temporal para VER el archivo (firma, foto, documento); null si ya no existe.
            'data' => array_map(static fn (DeliveryEvidenceView $v): array => [
                ...$v->toArray(),
                'url' => EvidenceFileUrl::forDisk($v->storageDisk, $v->storagePath),
            ], $views),
        ]);
    }
}
