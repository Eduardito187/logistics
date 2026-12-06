<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'procurement_purchase_orders';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Número humano correlativo (PO-000123), lo que se muestra; nunca el UUID. Único.
            $table->string('number')->unique();
            // Referencia al proveedor (sin FK dura: cada contexto es extraíble a microservicio).
            $table->uuid('supplier_id')->index();
            // ISO-3 moneda de la orden.
            $table->string('currency', 3);
            // Incoterm pactado de la orden.
            $table->string('incoterm');
            // draft | approved | partially_received | received | closed | cancelled
            $table->string('status')->index();
            // Líneas de la orden (VO PoLine) como JSONB: sku, quantity, unit_cost_cents, received_quantity.
            $table->jsonb('lines')->default('[]');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
