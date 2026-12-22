<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature flags runtime in-house (ADR 013): interruptores de producto que el admin enciende/apaga en
 * caliente, con despliegue por porcentaje (`rollout_percentage`, 0–100).
 *
 * Tabla de PLATAFORMA (vive en `app/`): sigue la convención de las tablas de `database/migrations`
 * (clave `bigint` autoincremental, no UUID). Lo resuelve `App\Features\FeatureFlags`, que degrada a un
 * default seguro si esta tabla aún no existe (works-on-fresh-docker).
 *
 * Aditiva e idempotente: no recrea la tabla si ya existe y siembra el catálogo con `insertOrIgnore`
 * (TODO apagado; solo descubribilidad, NO rewirea gates existentes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('feature_flags')) {
            Schema::create('feature_flags', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
                // Interruptor maestro: apagado por defecto (nace inerte, works-on-fresh-docker).
                $table->boolean('enabled')->default(false);
                // Despliegue por porcentaje (0–100): 0 = nadie, 100 = todos, 1–99 = cubo determinista.
                $table->smallInteger('rollout_percentage')->default(0);
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        $this->seedCatalog();
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_flags');
    }

    /**
     * Siembra el catálogo de flags conocidos, TODOS apagados (enabled=false, rollout=0). Idempotente:
     * `insertOrIgnore` por `name` único, no pisa filas ya editadas por el admin.
     */
    private function seedCatalog(): void
    {
        if (!Schema::hasTable('feature_flags')) {
            return;
        }

        /** @var array<string, string> $catalog */
        $catalog = (array) config('features.catalog', []);
        if ($catalog === []) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($catalog as $name => $description) {
            $rows[] = [
                'name' => (string) $name,
                'enabled' => false,
                'rollout_percentage' => 0,
                'description' => is_string($description) ? $description : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('feature_flags')->insertOrIgnore($rows);
    }
};
