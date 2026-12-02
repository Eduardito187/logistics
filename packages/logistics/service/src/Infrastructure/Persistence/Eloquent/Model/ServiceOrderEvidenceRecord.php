<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de la tabla `service_order_evidence` (un ítem del checklist técnico de una orden
 * resuelta). Detalle de infraestructura. Las fotos de evidencia viven en `service_orders.evidence_photos`.
 *
 * @property string      $id
 * @property string      $service_order_id
 * @property string      $label
 * @property bool        $passed
 * @property string|null $note
 */
final class ServiceOrderEvidenceRecord extends Model
{
    protected $table = 'service_order_evidence';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'passed' => 'boolean',
    ];
}
