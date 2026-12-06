<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sourcing y prioridad en el catálogo (OLA I, F4.1/F4.2/F3): códigos de barras de fábrica (GTIN/EAN) como
 * JSONB, referencia ligera de proveedor (código + nombre) y prioridad operativa (hot | normal) en el
 * producto.
 *
 * Aditiva e idempotente: solo agrega columnas que falten (guardas hasTable/hasColumn); no toca datos
 * existentes. Los códigos son value objects del agregado Product, por eso viajan como JSONB en la fila.
 */
return new class extends Migration
{
    private const TABLE = 'commerce_products';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $columns = [
            'barcodes' => !Schema::hasColumn(self::TABLE, 'barcodes'),
            'supplier_code' => !Schema::hasColumn(self::TABLE, 'supplier_code'),
            'supplier_name' => !Schema::hasColumn(self::TABLE, 'supplier_name'),
            'priority' => !Schema::hasColumn(self::TABLE, 'priority'),
        ];

        if (!in_array(true, $columns, true)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($columns): void {
            if ($columns['barcodes']) {
                $table->jsonb('barcodes')->default('[]');
            }
            if ($columns['supplier_code']) {
                $table->string('supplier_code')->nullable();
            }
            if ($columns['supplier_name']) {
                $table->string('supplier_name')->nullable();
            }
            if ($columns['priority']) {
                $table->string('priority')->default('normal');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $existing = array_values(array_filter(
            ['barcodes', 'supplier_code', 'supplier_name', 'priority'],
            static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column),
        ));

        if ($existing !== []) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
