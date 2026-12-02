<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de la tabla `execution_pick_lines`: un bulto de una lista de picking, con su producto y ubicación.
 * `picked_at` null = pendiente de recoger.
 *
 * @property string      $id
 * @property string      $pick_task_id
 * @property string      $unit_id
 * @property string|null $sku
 * @property string|null $product_name
 * @property string|null $location_id
 * @property string|null $location_code
 * @property int         $quantity
 * @property string|null $picked_at
 */
final class PickLineRecord extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'execution_pick_lines';

    protected $guarded = [];
}
