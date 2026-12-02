<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega a cada motivo de fallo las resoluciones permitidas y la resolución por defecto.
 * Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = 'execution_failure_reasons';

        if (Schema::hasColumn($table, 'allowed_resolutions')) {
            return;
        }

        Schema::table($table, function (Blueprint $t): void {
            $t->jsonb('allowed_resolutions')->nullable()->after('sort_order');
            $t->string('default_resolution', 30)->nullable()->after('allowed_resolutions');
        });
    }

    public function down(): void
    {
        Schema::table('execution_failure_reasons', function (Blueprint $t): void {
            $t->dropColumn(['allowed_resolutions', 'default_resolution']);
        });
    }
};
