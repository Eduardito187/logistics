<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * READ MODEL del PRONÓSTICO DE DEMANDA persistido (C2-evo): una fila por SKU×nodo con la última demanda
 * estimada ya calculada, para que el admin la consulte SIN recomputar el suavizado en cada request. La llena
 * de forma idempotente el comando `logistics:replenishment:recompute-forecasts` (upsert por sku+node). Es una
 * PROYECCIÓN derivada del ledger de inventory; no es fuente de verdad: se puede truncar y reconstruir.
 *
 * ADITIVA e idempotente: si la tabla ya existe no hace nada (funciona en docker nuevo sin configurar nada).
 */
return new class extends Migration
{
    private const string TABLE = 'replenishment_demand_forecasts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // SKU pronosticado (puente 1:1 con el catálogo, nunca un UUID).
            $table->string('sku');
            // Nodo (tienda/CD) al que corresponde el pronóstico; proviene de la regla de reorden.
            $table->uuid('node_id');
            // Ventana histórica (días hacia atrás) que miró el pronóstico.
            $table->integer('window_days');
            // Horizonte pronosticado (días; típicamente el lead time) sobre el que se proyectó la demanda.
            $table->integer('horizon_days');
            // Demanda diaria estimada (unidades/día): nivel suavizado o media simple según confianza.
            $table->decimal('avg_daily_demand', 14, 4);
            // Demanda proyectada sobre el horizonte (para SES = avg·horizonte; con estacionalidad = suma del perfil).
            $table->decimal('estimated_demand', 14, 4);
            // Confianza del pronóstico: 'high' (se fió del suavizado) | 'low' (cayó a la media por señal rala).
            $table->string('confidence', 8);
            // Método aplicado: 'ses' (suavizado exponencial) | 'seasonal_weekly' (estacionalidad semanal).
            $table->string('method', 32);
            // Días del rango con salida > 0 (señal de confianza).
            $table->integer('observed_days');
            // Perfil por día de la semana (ISO 1..7 → demanda esperada) cuando el método es estacional; null si no.
            $table->jsonb('weekly_profile')->nullable();
            // Momento del cálculo (timestamptz): cuándo se recomputó esta fila.
            $table->timestampTz('calculated_at');
            $table->timestamps();

            // Una sola fila vigente por SKU y nodo: recalcular pisa la anterior (idempotencia del read model).
            $table->unique(['sku', 'node_id']);
            // Filtros del admin: por método y por frescura del cálculo.
            $table->index(['method']);
            $table->index(['calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
