<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'replenishment_supply_orders';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Referencia humana correlativa (REP-000123), lo que se muestra; nunca el UUID. Única.
            $table->string('reference')->unique();
            // Nodo de origen (CD o tienda) desde donde sale la mercadería. Sin FK dura: contexto extraíble.
            $table->uuid('origin_node_id')->index();
            // Nodo de destino (tienda o CD) donde se recibe la mercadería.
            $table->uuid('destination_node_id')->index();
            // Líneas de la orden (VO SupplyLine) como JSONB: sku, quantity.
            $table->jsonb('lines')->default('[]');
            // draft | approved | in_transit | received | cancelled
            $table->string('status')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
