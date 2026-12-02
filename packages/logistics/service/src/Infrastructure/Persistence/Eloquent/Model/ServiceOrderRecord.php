<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Logistics\Service\Database\Factories\ServiceOrderRecordFactory;

/**
 * Modelo Eloquent de la tabla `service_orders`. Detalle de infraestructura: nunca cruza a Domain.
 *
 * La PK es un UUID en texto (no autoincremental): el id lo genera el dominio. `scheduled_date` NO se castea
 * a fecha para devolver siempre un string 'Y-m-d' (evita el gotcha Carbon al reconstituir el VO).
 *
 * @property string            $id
 * @property string            $code
 * @property string            $type
 * @property string            $customer_name
 * @property string|null       $customer_id
 * @property string            $address
 * @property string|null       $origin_kind
 * @property string|null       $origin_reference
 * @property string|null       $technician_id
 * @property string            $scheduled_date
 * @property string            $window
 * @property string            $status
 * @property list<string>|null $evidence_photos
 */
final class ServiceOrderRecord extends Model
{
    /** @use HasFactory<ServiceOrderRecordFactory> */
    use HasFactory;

    protected $table = 'service_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'evidence_photos' => 'array',
    ];

    protected static function newFactory(): ServiceOrderRecordFactory
    {
        return ServiceOrderRecordFactory::new();
    }

    /**
     * Ítems del checklist técnico capturados al resolver.
     *
     * @return HasMany<ServiceOrderEvidenceRecord, $this>
     */
    public function checklist(): HasMany
    {
        return $this->hasMany(ServiceOrderEvidenceRecord::class, 'service_order_id');
    }
}
