<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Command\SetChannelPreference;

use Logistics\Notifications\Domain\Contract\ChannelPreferenceRepository;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Guarda la preferencia de canal del cliente. Valida el canal de forma estricta (entrada de usuario) y la
 * clave del cliente; delega el upsert al repositorio.
 *
 * @implements CommandHandler<SetChannelPreference>
 */
final class SetChannelPreferenceHandler implements CommandHandler
{
    public function __construct(
        private readonly ChannelPreferenceRepository $preferences,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof SetChannelPreference) {
            throw NotificationsException::because('SetChannelPreferenceHandler solo maneja SetChannelPreference');
        }

        $customerKey = trim($command->customerKey);
        if ($customerKey === '') {
            throw NotificationsException::because('la preferencia necesita la clave del cliente');
        }

        $channel = Channel::fromLoose($command->channel);

        $this->preferences->setPreference($customerKey, $channel, $command->optedOut);
    }
}
