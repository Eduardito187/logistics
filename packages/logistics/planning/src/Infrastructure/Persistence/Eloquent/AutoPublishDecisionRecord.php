<?php

declare(strict_types=1);

namespace Logistics\Planning\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de la tabla `planning_auto_publish_decisions` (bitácora de auto-publicación, B1). Detalle de
 * Infrastructure: nunca cruza a Application ni Domain. El mapeo lo hace el journal Eloquent.
 *
 * @property string               $id
 * @property string               $plan_id
 * @property string               $plan_date
 * @property string|null          $vehicle_id
 * @property bool                 $published
 * @property float                $confidence
 * @property float                $min_confidence
 * @property array<string, float> $components
 * @property list<string>         $reasons
 * @property string               $decided_at
 */
final class AutoPublishDecisionRecord extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'planning_auto_publish_decisions';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            'confidence' => 'float',
            'min_confidence' => 'float',
            'components' => 'array',
            'reasons' => 'array',
        ];
    }
}
