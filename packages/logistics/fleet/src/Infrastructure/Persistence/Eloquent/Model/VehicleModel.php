<?php

declare(strict_types=1);

namespace Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;

/**
 * Modelo Eloquent de la tabla `fleet_vehicles`. Es detalle de infraestructura: nunca cruza a Domain.
 *
 * La PK es un UUID en texto (no autoincremental): el id lo genera el dominio.
 *
 * @property string                                        $id
 * @property string                                        $plate
 * @property int                                           $capacity_kg
 * @property float                                         $capacity_m3
 * @property float|null                                    $cargo_length_cm
 * @property float|null                                    $cargo_width_cm
 * @property float|null                                    $cargo_height_cm
 * @property string                                        $home_base_node_id
 * @property string                                        $status
 * @property list<array{type: string, expires_on: string}> $documents
 * @property string|null                                   $make
 * @property string|null                                   $model
 * @property int|null                                      $model_year
 * @property string|null                                   $vin
 * @property string|null                                   $engine_number
 * @property string|null                                   $color
 * @property string|null                                   $photo_front
 * @property string|null                                   $photo_back
 * @property string|null                                   $photo_left
 * @property string|null                                   $photo_right
 * @property string|null                                   $unfit_since
 * @property string|null                                   $unfit_reason
 * @property string|null                                   $unfit_inspection_id
 * @property list<string>|null                             $unfit_items
 * @property string|null                                   $dedicated_customer_id
 * @property string|null                                   $dedicated_customer_name
 * @property-read NodeRecord|null                          $homeBaseNode
 */
final class VehicleModel extends Model
{
    protected $table = 'fleet_vehicles';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity_kg' => 'integer',
            'capacity_m3' => 'float',
            // Dimensiones interiores del cajón de carga (cm) para el empaque volumétrico (F11.5).
            'cargo_length_cm' => 'float',
            'cargo_width_cm' => 'float',
            'cargo_height_cm' => 'float',
            'documents' => 'array',
            'model_year' => 'integer',
            // `unfit_since` se deja sin cast: Postgres devuelve la fecha como texto 'Y-m-d'.
            'unfit_items' => 'array',
        ];
    }

    /**
     * Nodo base del vehículo (la sede/almacén desde donde opera).
     *
     * Permite mostrar el nombre legible del nodo en la UI vía `homeBaseNode.name` en vez del UUID,
     * y eager-load para evitar N+1.
     *
     * @return BelongsTo<NodeRecord, $this>
     */
    public function homeBaseNode(): BelongsTo
    {
        return $this->belongsTo(NodeRecord::class, 'home_base_node_id');
    }
}
