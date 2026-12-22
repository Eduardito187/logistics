<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de la tabla `rules_evaluations` (auditoría append-only del dry-run). La PK es un UUID
 * en texto. `evaluated_at` NO se castea a datetime a propósito: se guarda como texto ATOM y se lee tal
 * cual, para esquivar el desfase +4h de los casts datetime sobre columnas timestamptz (ver memoria
 * eloquent-timestamptz-offset).
 *
 * @property string                     $id
 * @property string                     $rule_id
 * @property string                     $rule_name
 * @property string                     $event_id
 * @property string                     $event_name
 * @property bool                       $matched
 * @property bool                       $would_execute
 * @property string|null                $simulated_action
 * @property array<string, string>|null $simulated_action_params
 * @property string                     $evaluated_at
 */
final class RuleEvaluationRecord extends Model
{
    protected $table = 'rules_evaluations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'matched' => 'boolean',
            'would_execute' => 'boolean',
            'simulated_action_params' => 'array',
        ];
    }
}
