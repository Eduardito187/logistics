<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Replenishment\Database\Factories\ReorderRuleFactory;
use Logistics\Replenishment\Domain\ValueObject\ReorderRule;

/**
 * Modelo Eloquent de la tabla `replenishment_reorder_rules` (reglas de punto de reorden, B3). Es
 * CONFIGURACIÓN: el admin Filament hace el CRUD directo sobre esta fila (no es un agregado con ciclo de
 * vida). La corrida automática la lee como {@see ReorderRule}.
 *
 * @property string      $id
 * @property string      $sku
 * @property string      $node_id
 * @property int         $reorder_point
 * @property int         $reorder_up_to
 * @property string|null $origin_node_id
 * @property bool        $active
 */
final class ReorderRuleRecord extends Model
{
    /** @use HasFactory<ReorderRuleFactory> */
    use HasFactory;

    protected $table = 'replenishment_reorder_rules';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'reorder_point' => 'integer',
        'reorder_up_to' => 'integer',
        'active' => 'boolean',
    ];

    protected static function newFactory(): ReorderRuleFactory
    {
        return ReorderRuleFactory::new();
    }
}
