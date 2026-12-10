<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de ubicación (OLA VI): `kind` distingue cómo se construye y se dibuja el bin en el gemelo 3D —
 * estantería abierta (`rack`), estante bajo (`shelf`) o armario cerrado (`cabinet`). Es un atributo
 * PRESENTACIONAL (no emite evento de dominio ni toca el outbox/SAP); por defecto `rack`.
 *
 * Aditiva e idempotente: solo agrega la columna si falta, con default 'rack' para no romper filas existentes
 * ni `create()` del agregado.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_locations';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'kind')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            // rack | shelf | cabinet (ver LocationKind). Default 'rack' = estantería abierta.
            $table->string('kind', 16)->default('rack');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'kind')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
