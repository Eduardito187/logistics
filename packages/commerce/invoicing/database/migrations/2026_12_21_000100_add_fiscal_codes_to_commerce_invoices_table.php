<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega el CUF y el CUFD a `commerce_invoices` (identidad fiscal del SFE del SIN en Bolivia).
 *
 * ADITIVA e idempotente: columnas nullable (nulas en las facturas ya emitidas por el stub y mientras no
 * haya integración real del SIN). El adaptador `sandbox` las simula; el conector real del SIN las llenará.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_invoices', function (Blueprint $table): void {
            if (!Schema::hasColumn('commerce_invoices', 'cuf')) {
                // Código Único de Factura: identifica el documento ante el SIN. Nulo si no se asignó.
                $table->string('cuf')->nullable()->after('number');
            }
            if (!Schema::hasColumn('commerce_invoices', 'cufd')) {
                // Código Único de Facturación Diaria: habilita la emisión del día. Nulo si no se asignó.
                $table->string('cufd')->nullable()->after('cuf');
            }
        });
    }

    public function down(): void
    {
        Schema::table('commerce_invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('commerce_invoices', 'cufd')) {
                $table->dropColumn('cufd');
            }
            if (Schema::hasColumn('commerce_invoices', 'cuf')) {
                $table->dropColumn('cuf');
            }
        });
    }
};
