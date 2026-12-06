<?php

declare(strict_types=1);

namespace Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Logistics\Treasury\Database\Factories\CashSessionFactory;

/**
 * Modelo Eloquent de la tabla `treasury_cash_sessions`. Detalle de infraestructura.
 *
 * La PK es un UUID en texto (lo genera el dominio). Los cobros de la jornada se guardan como JSONB en la
 * misma fila (son value objects del agregado, no entidades consultables aparte). La clave natural de
 * negocio es (`actor_id`, `session_date`), con índice único.
 *
 * @property string                                                                                                                           $id
 * @property string                                                                                                                           $actor_id
 * @property Carbon                                                                                                                           $session_date
 * @property string                                                                                                                           $currency
 * @property int                                                                                                                              $collected_cents
 * @property list<array{delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}> $entries
 * @property string                                                                                                                           $status
 * @property ?int                                                                                                                             $declared_cents
 * @property ?int                                                                                                                             $variance_cents
 * @property ?string                                                                                                                          $reconciled_by
 * @property ?Carbon                                                                                                                          $reconciled_at
 */
final class CashSessionRecord extends Model
{
    /** @use HasFactory<CashSessionFactory> */
    use HasFactory;

    protected $table = 'treasury_cash_sessions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'entries' => 'array',
        'session_date' => 'date',
        'collected_cents' => 'integer',
        'declared_cents' => 'integer',
        'variance_cents' => 'integer',
        'reconciled_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): CashSessionFactory
    {
        return CashSessionFactory::new();
    }
}
