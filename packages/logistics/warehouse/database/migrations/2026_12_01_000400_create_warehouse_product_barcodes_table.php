<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mapeo código de barras de producto (GTIN/EAN/SKU) → SKU del catálogo (OLA 3.3). Aditiva e idempotente.
 *
 * Una fila por código de barras. El `barcode` es ÚNICO globalmente (su clave natural): lo que el operador
 * escanea resuelve a un único SKU. Un mismo SKU puede tener varias filas (EAN de caja, EAN de unidad, SKU
 * interno). `node_id` opcional: mapeo global o específico de un nodo. PK UUID v7 (texto).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_product_barcodes';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Código tal como se escanea, ya normalizado (trim + mayúsculas). Clave natural.
            $table->string('barcode', 128);
            $table->string('sku');
            // Nodo opcional: si es null, el mapeo vale para todo el catálogo. Sin FK dura (desacoplable).
            $table->uuid('node_id')->nullable();
            $table->timestamps();

            // Un código resuelve a UN solo SKU: unicidad global del código.
            $table->unique('barcode', 'warehouse_product_barcodes_barcode_unique');
            // "¿Qué códigos tiene este SKU?" (listados/auditoría).
            $table->index('sku', 'warehouse_product_barcodes_sku_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
