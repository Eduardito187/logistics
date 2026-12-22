<?php

declare(strict_types=1);

namespace Logistics\Rules\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de la tabla `rules_business_rules`. Detalle de infraestructura: nunca cruza a Domain.
 * La PK es un UUID en texto (lo genera el dominio); la condición y la acción se guardan como jsonb.
 *
 * @property string                                                                                      $id
 * @property string                                                                                      $name
 * @property string                                                                                      $trigger_event
 * @property array{field: string|null, operator: string, value: string|null, window_seconds: int|null} $condition
 * @property array{type: string, params: array<string, string>}                                         $action
 * @property int                                                                                         $priority
 * @property bool                                                                                        $active
 */
final class BusinessRuleRecord extends Model
{
    protected $table = 'rules_business_rules';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'condition' => 'array',
            'action' => 'array',
            'priority' => 'integer',
            'active' => 'boolean',
        ];
    }
}
