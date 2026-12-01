<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega la resolución del fallo a la entrega: qué salida se le dio (reprogramar, reintentar, retornar).
 * Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = 'execution_deliveries';

        if (Schema::hasColumn($table, 'failure_resolution')) {
            return;
        }

        Schema::table($table, function (Blueprint $t): void {
            $t->string('failure_resolution', 30)->nullable()->after('failure_note');
            $t->string('failure_resolved_by')->nullable()->after('failure_resolution');
            $t->string('failure_resolution_target_date', 10)->nullable()->after('failure_resolved_by');
        });
    }

    public function down(): void
    {
        Schema::table('execution_deliveries', function (Blueprint $t): void {
            $t->dropColumn(['failure_resolution', 'failure_resolved_by', 'failure_resolution_target_date']);
        });
    }
};
