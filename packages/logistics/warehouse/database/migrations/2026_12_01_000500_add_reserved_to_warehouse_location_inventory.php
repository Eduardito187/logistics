<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega `reserved` al inventario por ubicación (OLA 3.2 picking). Aditiva e idempotente (hasColumn).
 *
 * `reserved` es la cantidad comprometida por picks en curso (reservada pero aún en el estante). La cantidad
 * DISPONIBLE para nuevas reservas es `quantity - reserved`. Al confirmar el pick, baja `reserved` y baja
 * `quantity` (la mercadería deja físicamente la ubicación). Permite picking concurrente sin sobre-asignar.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_location_inventory';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'reserved')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('reserved')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'reserved')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn('reserved');
        });
    }
};
