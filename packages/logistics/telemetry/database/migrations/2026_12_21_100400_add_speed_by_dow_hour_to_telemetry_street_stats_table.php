<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Añade la VELOCIDAD por (DÍA-DE-SEMANA, hora) al histórico de calles (Track C / ETA con tráfico, C3-evo). La
| columna `speed_by_hour` guarda la velocidad por hora (24 franjas); esta guarda la misma noción afinada al día
| de la semana: 7 días (0=domingo … 6=sábado) × 24 horas, cada celda {samples, sum_speed_kph}. Con ella el
| factor de tráfico puede distinguir, p. ej., el lunes 18 h del domingo 18 h, cayendo al factor solo-hora
| cuando una celda no tiene muestras suficientes.
|
| ADITIVA e IDEMPOTENTE: no toca columnas existentes y no reejecuta si la columna ya existe. Nullable default
| null: las filas previas quedan sin velocidad-por-día-y-hora y el dominio las normaliza a 7×24 celdas vacías.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('telemetry_street_stats', 'speed_by_dow_hour')) {
            return;
        }

        Schema::table('telemetry_street_stats', function (Blueprint $table): void {
            // 7×24 celdas {samples:int, sum_speed_kph:float}: velocidad acumulada por (día 0–6, hora 0–23).
            $table->jsonb('speed_by_dow_hour')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('telemetry_street_stats', 'speed_by_dow_hour')) {
            return;
        }

        Schema::table('telemetry_street_stats', function (Blueprint $table): void {
            $table->dropColumn('speed_by_dow_hour');
        });
    }
};
