<?php

declare(strict_types=1);

namespace Logistics\Outbox\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Logistics\Outbox\Infrastructure\Persistence\Eloquent\Factories\OutboxMessageFactory;

/**
 * Registro Eloquent de la tabla outbox_messages.
 *
 * La clave primaria es un UUID (no autoincremental) y los timestamps se manejan por columnas propias
 * (created_at / dispatched_at / available_at), no por el par updated_at/created_at de Eloquent.
 *
 * @property string               $id
 * @property string               $event_id
 * @property string               $aggregate_type
 * @property string               $aggregate_id
 * @property string               $event_name
 * @property array<string, mixed> $payload
 * @property string               $status
 * @property int                  $attempts
 * @property Carbon               $available_at
 * @property Carbon               $created_at
 * @property Carbon|null          $dispatched_at
 * @property string|null          $last_error
 */
final class OutboxMessageRecord extends Model
{
    /** @use HasFactory<OutboxMessageFactory> */
    use HasFactory;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'outbox_messages';

    protected $keyType = 'string';

    /**
     * Formato de fecha CON offset (`P`) al escribir. Las columnas son `timestamptz`; el cast `datetime` por
     * defecto formatea SIN offset (`Y-m-d H:i:s`), así que Postgres interpreta el valor en la zona de la
     * SESIÓN. Si la sesión está en UTC (CI) pero la app en America/La_Paz, el instante se corre 4 h y un
     * `available_at` futuro se guarda en el pasado → el watchdog lo toma como atascado por error. Con el
     * offset explícito el instante es independiente de la zona de sesión (local y CI coinciden). Mismo
     * criterio que `TrackingRecord`.
     */
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = [];

    /**
     * Factory del package (autoload PSR-4 bajo src/). Permite seeders y tests con datos realistas.
     */
    protected static function newFactory(): OutboxMessageFactory
    {
        return OutboxMessageFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'created_at' => 'datetime',
            'dispatched_at' => 'datetime',
        ];
    }
}
