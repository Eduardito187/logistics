<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de la tabla `notification_drift_observations`: el resumen de un drift de stock por (node_id,
 * drift_date) (B4). La identidad es un UUID v7 propio; la unicidad de negocio es (node_id, drift_date).
 *
 * @property string      $id
 * @property string      $node_id
 * @property string      $drift_date
 * @property int         $discrepancies
 * @property int         $checked_skus
 * @property float       $ratio
 * @property bool        $actionable
 * @property string|null $detected_at
 */
final class DriftObservationRecord extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'notification_drift_observations';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discrepancies' => 'integer',
            'checked_skus' => 'integer',
            'ratio' => 'float',
            'actionable' => 'boolean',
        ];
    }
}
