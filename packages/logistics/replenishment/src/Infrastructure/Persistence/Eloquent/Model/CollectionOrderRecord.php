<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Replenishment\Database\Factories\CollectionOrderFactory;

/**
 * Modelo Eloquent de la tabla `replenishment_collection_orders`. Detalle de infraestructura.
 *
 * La PK es un UUID en texto (lo genera el dominio). Los puntos de recojo se guardan como JSONB en la misma
 * fila (son value objects del agregado, no entidades consultables aparte).
 *
 * @property string                                                                   $id
 * @property string                                                                   $reference
 * @property list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}> $pickups
 * @property string                                                                   $consolidation_node_id
 * @property string                                                                   $status
 * @property ?string                                                                  $vehicle_id
 * @property ?string                                                                  $date
 */
final class CollectionOrderRecord extends Model
{
    /** @use HasFactory<CollectionOrderFactory> */
    use HasFactory;

    protected $table = 'replenishment_collection_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * `date` se deja SIN cast (string 'Y-m-d'): el dominio y el evento PIN la manejan como texto; castear a
     * date la volvería Carbon y arriesgaría desfases de zona horaria al re-serializar.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'pickups' => 'array',
    ];

    protected static function newFactory(): CollectionOrderFactory
    {
        return CollectionOrderFactory::new();
    }
}
