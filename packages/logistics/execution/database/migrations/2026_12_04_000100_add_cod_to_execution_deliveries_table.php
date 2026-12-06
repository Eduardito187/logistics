<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cobro en destino (COD) de la entrega: el cliente paga al recibir el pedido. Guarda el medio de pago, el
 * monto en centavos y la moneda del ÚLTIMO cobro, más cuándo se registró. Es una foto; el hecho inmutable
 * de cada cobro vive en los eventos `execution.payment_collected`. ADITIVA e idempotente (guardas hasColumn).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execution_deliveries', function (Blueprint $table): void {
            if (!Schema::hasColumn('execution_deliveries', 'cod_method')) {
                $table->string('cod_method')->nullable();
            }
            if (!Schema::hasColumn('execution_deliveries', 'cod_amount_cents')) {
                $table->bigInteger('cod_amount_cents')->nullable();
            }
            if (!Schema::hasColumn('execution_deliveries', 'cod_currency')) {
                $table->char('cod_currency', 3)->nullable();
            }
            if (!Schema::hasColumn('execution_deliveries', 'cod_collected_at')) {
                $table->timestampTz('cod_collected_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('execution_deliveries', function (Blueprint $table): void {
            foreach (['cod_method', 'cod_amount_cents', 'cod_currency', 'cod_collected_at'] as $column) {
                if (Schema::hasColumn('execution_deliveries', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
