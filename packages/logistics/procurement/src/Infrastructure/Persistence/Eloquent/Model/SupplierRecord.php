<?php

declare(strict_types=1);

namespace Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Logistics\Procurement\Database\Factories\SupplierFactory;

/**
 * Modelo Eloquent de la tabla `procurement_suppliers`. Detalle de infraestructura: nunca cruza a Domain.
 *
 * La PK es un UUID en texto (lo genera el dominio), no autoincremental.
 *
 * @property string      $id
 * @property string      $legal_name
 * @property string      $tax_id
 * @property string      $country
 * @property string      $currency
 * @property string      $default_incoterm
 * @property string      $status
 * @property string      $contact_name
 * @property string      $contact_email
 * @property string|null $contact_phone
 */
final class SupplierRecord extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    protected $table = 'procurement_suppliers';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected static function newFactory(): SupplierFactory
    {
        return SupplierFactory::new();
    }
}
