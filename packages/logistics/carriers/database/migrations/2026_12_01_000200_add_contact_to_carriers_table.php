<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contacto del proveedor tercerizado (OLA 2.2): teléfono y nombre de contacto para la coordinación de
 * llegada ("el proveedor te contactará"). Ambos opcionales.
 *
 * ADITIVA e IDEMPOTENTE: cada columna se agrega solo si falta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('carriers')) {
            return;
        }

        Schema::table('carriers', function (Blueprint $table): void {
            if (!Schema::hasColumn('carriers', 'contact_phone')) {
                $table->string('contact_phone', 32)->nullable();
            }
            if (!Schema::hasColumn('carriers', 'contact_name')) {
                $table->string('contact_name', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('carriers')) {
            return;
        }

        Schema::table('carriers', function (Blueprint $table): void {
            foreach (['contact_phone', 'contact_name'] as $column) {
                if (Schema::hasColumn('carriers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
