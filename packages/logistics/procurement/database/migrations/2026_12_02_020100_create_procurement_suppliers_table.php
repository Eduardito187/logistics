<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'procurement_suppliers';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('legal_name');
            $table->string('tax_id')->unique();
            // ISO-2 país del proveedor (p. ej. BO).
            $table->string('country', 2);
            // ISO-3 moneda por defecto (p. ej. BOB).
            $table->string('currency', 3);
            // Incoterm por defecto (EXW|FOB|CIF|DAP|...).
            $table->string('default_incoterm');
            // active | suspended
            $table->string('status')->index();
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_phone')->nullable();
            $table->timestamps();

            $table->index('legal_name', 'procurement_suppliers_legal_name_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
