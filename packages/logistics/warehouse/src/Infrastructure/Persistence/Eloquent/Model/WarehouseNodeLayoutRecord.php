<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo Eloquent de `warehouse_node_layouts`: la envolvente espacial de un nodo (OLA VI, F11.1). Detalle de
 * infraestructura; nunca cruza a Domain. La PK es el `node_id` (texto UUID, no autoincremental).
 *
 * @property string      $node_id
 * @property string      $width
 * @property string      $depth
 * @property string      $height
 * @property string|null $exit_x
 * @property string|null $exit_y
 */
final class WarehouseNodeLayoutRecord extends Model
{
    protected $table = 'warehouse_node_layouts';

    protected $primaryKey = 'node_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];
}
