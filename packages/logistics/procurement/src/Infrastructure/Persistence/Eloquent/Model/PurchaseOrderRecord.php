<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Logistics\Procurement\Database\Factories\PurchaseOrderFactory;

/**
 * Modelo Eloquent de la tabla `procurement_purchase_orders`. Detalle de infraestructura.
 *
 * La PK es un UUID en texto (lo genera el dominio). Las líneas se guardan como JSONB en la misma fila
 * (son value objects del agregado, no entidades consultables aparte).
 *
 * @property string                                                                                $id
 * @property string                                                                                $number
 * @property string                                                                                $supplier_id
 * @property string                                                                                $currency
 * @property string                                                                                $incoterm
 * @property bool                                                                                  $is_import
 * @property string                                                                                $status
 * @property list<array{sku: string, quantity: int, unit_cost_cents: int, received_quantity: int}> $lines
 */
final class PurchaseOrderRecord extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    protected $table = 'procurement_purchase_orders';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'lines' => 'array',
        'is_import' => 'boolean',
    ];

    protected static function newFactory(): PurchaseOrderFactory
    {
        return PurchaseOrderFactory::new();
    }

    /**
     * Proveedor de la orden. Relación de solo lectura para el admin (resolver la razón social sin
     * exponer el UUID); las mutaciones pasan por los comandos CQRS.
     *
     * @return BelongsTo<SupplierRecord, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(SupplierRecord::class, 'supplier_id');
    }
}
