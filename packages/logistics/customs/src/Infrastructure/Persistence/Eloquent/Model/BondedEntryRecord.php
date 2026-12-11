<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Logistics\Customs\Database\Factories\BondedEntryFactory;

/**
 * Modelo Eloquent de la tabla `customs_bonded_entries`. Detalle de infraestructura.
 *
 * La PK es un UUID en texto (lo genera el dominio). Las líneas y los documentos se guardan como JSONB en
 * la misma fila (son value objects del agregado, no entidades consultables aparte).
 *
 * @property string                                                           $id
 * @property string                                                           $reference
 * @property string                                                           $bonded_node_id
 * @property ?string                                                          $supplier_id
 * @property ?string                                                          $purchase_order_number
 * @property ?string                                                          $purchase_order_id
 * @property string                                                           $currency
 * @property ?string                                                          $incoterm
 * @property ?string                                                          $regime
 * @property ?string                                                          $dui_number
 * @property ?string                                                          $customs_office
 * @property ?string                                                          $exchange_rate_from
 * @property ?string                                                          $exchange_rate_to
 * @property ?int                                                             $exchange_rate_micros
 * @property ?string                                                          $country_of_origin
 * @property ?string                                                          $foreign_supplier_name
 * @property ?string                                                          $idempotency_key
 * @property int                                                              $freight_cents
 * @property int                                                              $insurance_cents
 * @property int                                                              $clearance_cents
 * @property int                                                              $storage_cents
 * @property string                                                           $destination_warehouse_id
 * @property Carbon                                                           $deadline
 * @property list<array{sku: string, quantity: int, unit_cost_cents: int}>    $lines
 * @property list<array{type: string, reference: string, issued_at: ?string}> $documents
 * @property array<string, int>                                               $nationalized_quantities
 * @property array<string, int>                                               $rejected_quantities
 * @property string                                                           $status
 */
final class BondedEntryRecord extends Model
{
    /** @use HasFactory<BondedEntryFactory> */
    use HasFactory;

    protected $table = 'customs_bonded_entries';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'lines' => 'array',
        'documents' => 'array',
        'nationalized_quantities' => 'array',
        'rejected_quantities' => 'array',
        'deadline' => 'date',
        'freight_cents' => 'integer',
        'insurance_cents' => 'integer',
        'clearance_cents' => 'integer',
        'storage_cents' => 'integer',
        'exchange_rate_micros' => 'integer',
    ];

    protected static function newFactory(): BondedEntryFactory
    {
        return BondedEntryFactory::new();
    }
}
