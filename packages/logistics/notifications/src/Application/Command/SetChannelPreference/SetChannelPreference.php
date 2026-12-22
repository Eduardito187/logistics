<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Command\SetChannelPreference;

use Logistics\Shared\Application\Command\Command;

/**
 * Fija la preferencia de un cliente para un canal (I4): opt-out (rechazado) u opt-in (habilitado). Lo usa
 * la pantalla de preferencias de la app del cliente y el panel de admin. `customerKey` identifica al
 * cliente (el mismo que viaja en el aviso para podar su cascada).
 */
final readonly class SetChannelPreference implements Command
{
    public function __construct(
        public string $customerKey,
        public string $channel,
        public bool $optedOut,
    ) {}
}
