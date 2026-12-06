<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\SetPickups\SetPickups;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\SetPickupsRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Reemplaza los puntos de recojo de una orden (solo en borrador) despachando SetPickups.
 */
final class SetPickupsController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(SetPickupsRequest $request, string $collectionOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $collectionOrderId): JsonResponse {
            $this->commands->dispatch(new SetPickups(
                collectionOrderId: $collectionOrderId,
                pickups: $this->normalizePickups($request->array('pickups')),
            ));

            return $this->accepted(['collection_order_id' => $collectionOrderId]);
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
