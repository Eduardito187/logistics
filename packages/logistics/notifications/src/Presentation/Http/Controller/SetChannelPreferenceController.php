<?php

declare(strict_types=1);

namespace Logistics\Notifications\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Notifications\Application\Command\SetChannelPreference\SetChannelPreference;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Notifications\Presentation\Http\Request\SetChannelPreferenceRequest;
use Logistics\Notifications\Presentation\Http\Support\ChannelCustomer;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;

/**
 * Fija el opt-in/out del cliente del canal para un canal de notificación (I4). Puerta `channels`:
 * PUT /channels/notification-preferences/{channel} con body { enabled: bool }.
 *
 * El cliente (`customer_key`) SALE del contexto del canal (header `X-Customer-Id`; respaldo query
 * `customer_id`), NUNCA del body. El canal viaja en la ruta y se valida case-insensitive contra el enum
 * `Channel` (422 si no existe). Idempotente: fijar el mismo valor dos veces deja el mismo estado (el
 * repositorio hace upsert por (customerKey, channel)). Responde 200 con el estado resultante del canal.
 */
final readonly class SetChannelPreferenceController
{
    use JsonEnvelope;

    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function __invoke(SetChannelPreferenceRequest $request, string $channel): JsonResponse
    {
        $customerKey = ChannelCustomer::keyFrom($request);
        if ($customerKey === null) {
            return $this->error('The channel must declare the customer it represents via X-Customer-Id.', 400, 'customer_required');
        }

        // El canal del path se valida server-side contra el enum (case-insensitive) antes de despachar.
        $resolved = Channel::tryFromLoose($channel);
        if ($resolved === null) {
            return $this->error(sprintf('"%s" is not a valid notification channel.', $channel), 422, 'invalid_channel');
        }

        $enabled = $request->boolean('enabled');

        // opt-out es el inverso de enabled: enabled=false → el cliente rechaza el canal.
        $this->commandBus->dispatch(new SetChannelPreference(
            customerKey: $customerKey,
            channel: $resolved->value,
            optedOut: ! $enabled,
        ));

        return $this->data([
            'channel' => $resolved->value,
            'enabled' => $enabled,
        ]);
    }
}
