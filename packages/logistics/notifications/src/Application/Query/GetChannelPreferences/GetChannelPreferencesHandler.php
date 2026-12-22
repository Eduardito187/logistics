<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Query\GetChannelPreferences;

use Logistics\Notifications\Application\ReadModel\ChannelPreferenceView;
use Logistics\Notifications\Domain\Contract\ChannelPreferenceRepository;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve el catálogo completo de canales con el estado de preferencia del cliente: habilitado por
 * defecto (sin opt-out) y deshabilitado si el cliente rechazó el canal. Así la app puede mostrar todos
 * los canales y su estado, aunque el cliente nunca haya tocado sus preferencias.
 *
 * @implements QueryHandler<GetChannelPreferences, list<ChannelPreferenceView>>
 */
final class GetChannelPreferencesHandler implements QueryHandler
{
    public function __construct(
        private readonly ChannelPreferenceRepository $preferences,
    ) {}

    /**
     * @return list<ChannelPreferenceView>
     */
    public function handle(Query $query): array
    {
        if (!$query instanceof GetChannelPreferences) {
            throw NotificationsException::because('GetChannelPreferencesHandler solo maneja GetChannelPreferences');
        }

        $stored = $this->preferences->preferencesFor($query->customerKey);

        $views = [];
        foreach (Channel::cases() as $channel) {
            // Habilitado salvo que exista una fila con opt-out true para ese canal.
            $enabled = !($stored[$channel->value] ?? false);
            $views[] = ChannelPreferenceView::of($channel, $enabled);
        }

        return $views;
    }
}
