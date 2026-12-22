<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\ReadModel;

use Logistics\Notifications\Domain\ValueObject\Channel;

/**
 * Modelo de lectura de la preferencia de un cliente para un canal (I4): el canal y si está habilitado.
 * `enabled = true` significa que el cliente recibirá avisos por ese canal (no hizo opt-out).
 */
final readonly class ChannelPreferenceView
{
    public function __construct(
        public string $channel,
        public bool $enabled,
    ) {}

    public static function of(Channel $channel, bool $enabled): self
    {
        return new self($channel->value, $enabled);
    }

    /**
     * @return array{channel: string, enabled: bool}
     */
    public function toArray(): array
    {
        return [
            'channel' => $this->channel,
            'enabled' => $this->enabled,
        ];
    }
}
