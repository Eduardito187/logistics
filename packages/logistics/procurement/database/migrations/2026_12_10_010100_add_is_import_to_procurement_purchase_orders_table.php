<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADITIVA e idempotente: marca una OC como de IMPORTACIÓN. Una OC de importación NO crea stock directo al
 * recibir; su mercadería pasa por el depósito transitorio aduanero (bonded) y el stock nace al nacionalizar
 * (camino ÚNICO de stock, I-040/I-082/I-080/I-081). Default false: las OC existentes siguen siendo nacionales.
 */
return new class extends Migration
{
    private const string TABLE = 'procurement_purchase_orders';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'is_import')) {
                $table->boolean('is_import')->default(false)->after('incoterm');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (Schema::hasColumn(self::TABLE, 'is_import')) {
                $table->dropColumn('is_import');
            }
        });
    }
};
