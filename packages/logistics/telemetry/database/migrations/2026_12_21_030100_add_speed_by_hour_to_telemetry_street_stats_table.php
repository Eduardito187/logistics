<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Añade la VELOCIDAD por franja horaria al histórico de calles (Track C / ETA con tráfico). El histograma
| existente solo guarda el CONTEO de muestras por hora; esta columna guarda, por hora, {samples, sum_speed_kph}
| para derivar la velocidad promedio por hora y, con ella, el factor de tráfico avgGlobal/avgHora.
|
| ADITIVA e IDEMPOTENTE: no toca columnas existentes y no reejecuta si la columna ya existe. Nullable default
| null: las filas previas quedan sin velocidad-por-hora y el dominio las normaliza a 24 franjas vacías.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('telemetry_street_stats', 'speed_by_hour')) {
            return;
        }

        Schema::table('telemetry_street_stats', function (Blueprint $table): void {
            // 24 entradas {samples:int, sum_speed_kph:float}: velocidad acumulada por hora del día (0–23).
            $table->jsonb('speed_by_hour')->nullable()->default(null);
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('telemetry_street_stats', 'speed_by_hour')) {
            return;
        }

        Schema::table('telemetry_street_stats', function (Blueprint $table): void {
            $table->dropColumn('speed_by_hour');
        });
    }
};
