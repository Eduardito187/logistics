<?php

declare(strict_types=1);

namespace App\Models;

use App\Features\FeatureFlags;
use Illuminate\Database\Eloquent\Model;

/**
 * Feature flag runtime (ADR 013): un interruptor de producto que el admin enciende/apaga en caliente,
 * con despliegue por porcentaje. La semántica de resolución vive en {@see FeatureFlags}; este modelo es
 * solo persistencia/CRUD del admin.
 *
 * Al guardarse o borrarse invalida la caché de lectura del servicio para que el cambio surta efecto de
 * inmediato (no espera al TTL).
 *
 * @property int         $id
 * @property string      $name
 * @property bool        $enabled
 * @property int         $rollout_percentage
 * @property string|null $description
 */
class FeatureFlag extends Model
{
    protected $table = 'feature_flags';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'enabled',
        'rollout_percentage',
        'description',
    ];

    protected static function booted(): void
    {
        // Togglear en el admin invalida la caché de lectura (no espera al TTL): efecto inmediato.
        static::saved(static fn () => app(FeatureFlags::class)->flush());
        static::deleted(static fn () => app(FeatureFlags::class)->flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'rollout_percentage' => 'integer',
        ];
    }
}
