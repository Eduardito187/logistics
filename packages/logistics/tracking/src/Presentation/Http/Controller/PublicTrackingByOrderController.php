<?php

declare(strict_types=1);

namespace Logistics\Tracking\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Tracking\Application\Query\GetPublicTrackingByReference\GetPublicTrackingByReference;
use Logistics\Tracking\Application\ReadModel\PublicLinkState;
use Logistics\Tracking\Application\ReadModel\PublicTrackingSnapshot;
use Logistics\Tracking\Presentation\Http\ApiResponder;
use Logistics\Tracking\Presentation\Http\PublicCacheHeaders;

/**
 * Seguimiento PÚBLICO por REFERENCIA de pedido (puerta /api/v1/channels/*). La consume la app de
 * clientes, la web y el call center, que pasan el id del pedido (o el UUID del pedido/envío) en vez del
 * token opaco. Mismo payload y mismas cabeceras de caché que la página por token: la foto sale del mismo
 * caché de lectura.
 *
 * 404 genérico si la referencia no corresponde a ningún seguimiento (no revela si existe); 410 si el enlace
 * venció. Presentation habla con Application vía el QueryBus; nunca toca Infrastructure ni el dominio.
 */
final class PublicTrackingByOrderController
{
    use ApiResponder;
    use PublicCacheHeaders;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $reference): JsonResponse
    {
        $snapshot = $this->queryBus->ask(new GetPublicTrackingByReference($reference));
        $view = $snapshot instanceof PublicTrackingSnapshot ? $snapshot->view : null;

        if (!$snapshot instanceof PublicTrackingSnapshot || $view === null) {
            if ($snapshot instanceof PublicTrackingSnapshot && $snapshot->state === PublicLinkState::Expired) {
                return $this->error('tracking_link_expired', 'This tracking link has expired.', 410);
            }

            return $this->error('tracking_not_found', 'No tracking matches this order reference.', 404);
        }

        $response = $this->data($view->toArray());

        return $this->withPublicCache(
            $request,
            $response,
            $snapshot->etag ?? hash('sha256', (string) $response->getContent()),
        );
    }
}
