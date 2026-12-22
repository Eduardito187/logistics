<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de la tabla `notification_channel_preferences`: el opt-out/opt-in de un cliente para un canal (I4).
 * La identidad es un UUID v7 propio; la unicidad de negocio es (customer_key, channel).
 *
 * @property string $id
 * @property string $customer_key
 * @property string $channel
 * @property bool   $opted_out
 */
final class ChannelPreferenceRecord extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'notification_channel_preferences';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opted_out' => 'boolean',
        ];
    }
}
