<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Persistence\Eloquent;

use Logistics\Notifications\Domain\Contract\ChannelPreferenceRepository;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Throwable;

/**
 * Implementación Eloquent de las preferencias de canal por cliente (I4). Una fila por (customer_key,
 * channel). La lectura es TOLERANTE: traduce alias históricos de canal y, ante cualquier error, devuelve
 * "sin preferencias" para no alterar el envío (fail-open hacia el comportamiento por defecto).
 */
final class EloquentChannelPreferenceRepository implements ChannelPreferenceRepository
{
    public function disabledChannelsFor(string $customerKey): array
    {
        try {
            $rows = ChannelPreferenceRecord::query()
                ->where('customer_key', $customerKey)
                ->where('opted_out', true)
                ->get(['channel']);
        } catch (Throwable) {
            return [];
        }

        $channels = [];
        foreach ($rows as $row) {
            $channel = Channel::fromStored($row->channel);
            if ($channel !== null && !in_array($channel, $channels, true)) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }

    public function setPreference(string $customerKey, Channel $channel, bool $optedOut): void
    {
        $record = ChannelPreferenceRecord::query()->firstOrNew(
            ['customer_key' => $customerKey, 'channel' => $channel->value],
        );

        // El UUID v7 propio se fija solo al crear; en un update se conserva la identidad existente.
        if (!$record->exists) {
            $record->id = Uuid::generate()->value;
        }

        $record->opted_out = $optedOut;
        $record->save();
    }

    public function preferencesFor(string $customerKey): array
    {
        $preferences = [];
        foreach (ChannelPreferenceRecord::query()->where('customer_key', $customerKey)->get(['channel', 'opted_out']) as $row) {
            $channel = Channel::fromStored($row->channel);
            if ($channel !== null) {
                $preferences[$channel->value] = (bool) $row->opted_out;
            }
        }

        return $preferences;
    }
}
