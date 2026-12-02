<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega la columna que acumula los IDs de bultos ya entregados (entrega parcial).
 * Aditiva e idempotente: no toca columnas existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('execution_deliveries', 'delivered_unit_ids')) {
            return;
        }

        Schema::table('execution_deliveries', static function (Blueprint $table): void {
            $table->jsonb('delivered_unit_ids')->nullable()->after('pod_evidence_ids');
        });
    }

    public function down(): void
    {
        Schema::table('execution_deliveries', static function (Blueprint $table): void {
            $table->dropColumn('delivered_unit_ids');
        });
    }
};
