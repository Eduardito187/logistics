<?php

declare(strict_types=1);

namespace Logistics\Notifications\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Notifications\Application\Query\GetChannelPreferences\GetChannelPreferences;
use Logistics\Notifications\Application\ReadModel\ChannelPreferenceView;
use Logistics\Notifications\Presentation\Http\Support\ChannelCustomer;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;

/**
 * Devuelve el catálogo completo de canales de notificación con el estado (habilitado/rechazado) del
 * cliente del canal (I4), para la pantalla de preferencias de la app del cliente. Puerta `channels`.
 *
 * El cliente (`customer_key`) SALE del contexto del canal (header `X-Customer-Id`; respaldo query
 * `customer_id`), igual que las otras puertas channels; NUNCA del body. Sin cliente declarado no hay
 * preferencias propias que leer → 400 (el canal debe declarar al cliente que representa).
 *
 * Solo habla con el QueryBus y devuelve ChannelPreferenceView en forma primitiva; nunca el objeto de dominio.
 */
final readonly class GetChannelPreferencesController
{
    use JsonEnvelope;

    public function __construct(
        private QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $customerKey = ChannelCustomer::keyFrom($request);
        if ($customerKey === null) {
            return $this->error('The channel must declare the customer it represents via X-Customer-Id.', 400, 'customer_required');
        }

        /** @var list<ChannelPreferenceView> $views */
        $views = $this->queryBus->ask(new GetChannelPreferences(customerKey: $customerKey));

        return $this->data(array_map(
            static fn (ChannelPreferenceView $view): array => $view->toArray(),
            $views,
        ));
    }
}
