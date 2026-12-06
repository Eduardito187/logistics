<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\CreateCollectionOrder\CreateCollectionOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\CreateCollectionOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Crea una orden de recojo multi-origen despachando CreateCollectionOrder al bus CQRS (el id y la
 * referencia los genera el dominio/repositorio).
 */
final class CreateCollectionOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CreateCollectionOrderRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $this->commands->dispatch(new CreateCollectionOrder(
                pickups: $this->normalizePickups($request->array('pickups')),
                consolidationNodeId: $request->string('consolidation_node_id')->toString(),
            ));

            return $this->accepted(['consolidation_node_id' => $request->string('consolidation_node_id')->toString()]);
        });
    }

    /**
     * @param  array<int|string, mixed>                                                 $raw
     * @return list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}>
     */
    private function normalizePickups(array $raw): array
    {
        $pickups = [];
        foreach ($raw as $pickup) {
            if (!is_array($pickup)) {
                continue;
            }
            $lat = $pickup['lat'] ?? null;
            $lng = $pickup['lng'] ?? null;
            $address = $pickup['address'] ?? null;
            $pickups[] = [
                'node_id' => (string) ($pickup['node_id'] ?? ''),
                'lat' => is_numeric($lat) ? (float) $lat : null,
                'lng' => is_numeric($lng) ? (float) $lng : null,
                'address' => is_string($address) && $address !== '' ? $address : null,
            ];
        }

        return $pickups;
    }
}
