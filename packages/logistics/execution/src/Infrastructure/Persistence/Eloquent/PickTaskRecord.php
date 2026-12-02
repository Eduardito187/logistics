<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fila de la tabla `execution_pick_tasks`. PK uuid string no incremental (UUID v7 del dominio). Es detalle
 * de Infrastructure: nunca cruza a Application ni Domain. El mapeo a/desde el agregado lo hace PickTaskMapper.
 *
 * @property string      $id
 * @property string      $shipment_id
 * @property string|null $node_id
 * @property string      $status
 * @property string      $opened_at
 * @property string|null $closed_at
 */
final class PickTaskRecord extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'execution_pick_tasks';

    protected $guarded = [];

    /**
     * Renglones de la lista (un bulto por fila).
     *
     * @return HasMany<PickLineRecord, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PickLineRecord::class, 'pick_task_id');
    }
}
