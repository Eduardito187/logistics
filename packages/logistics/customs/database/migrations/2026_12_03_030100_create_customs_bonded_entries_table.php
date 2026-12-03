<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'customs_bonded_entries';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Referencia humana correlativa (BOND-000123), lo que se muestra; nunca el UUID. Única.
            $table->string('reference')->unique();
            // Nodo de depósito transitorio (NodeType BondedWarehouse) donde está retenida la mercadería.
            $table->uuid('bonded_node_id')->index();
            // Proveedor de procurement (opcional, sin FK dura: cada contexto es extraíble a microservicio).
            $table->uuid('supplier_id')->nullable();
            // Número humano de la orden de compra, para trazabilidad (opcional).
            $table->string('purchase_order_number')->nullable();
            // ISO-3 moneda de la entrada.
            $table->string('currency', 3);
            // Incoterm pactado (opcional).
            $table->string('incoterm')->nullable();
            // Nodo destino donde caerá el stock propio al nacionalizar.
            $table->uuid('destination_warehouse_id');
            // Fecha límite del régimen transitorio (se barre a diario para alertar).
            $table->date('deadline')->index();
            // Líneas de la entrada (VO BondedLine) como JSONB: sku, quantity, unit_cost_cents.
            $table->jsonb('lines')->default('[]');
            // Documentos aduaneros (VO CustomsDocument) como JSONB: type, reference, issued_at.
            $table->jsonb('documents')->default('[]');
            // in_bond | nationalized | cancelled
            $table->string('status')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
