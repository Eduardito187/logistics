<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OLA 4: COBRO CONTRA ENTREGA (COD) y NIVEL DE SERVICIO + SLA por envío.
 *
 *  - `cod_amount_cents` (bigint, NULLABLE): monto a cobrar al entregar, EN CENTAVOS; null = NO es
 *    contra-entrega (toda fila existente queda null → sin COD).
 *  - `cod_currency` (char(3), NULLABLE): moneda ISO 4217 del COD (p. ej. 'BOB'); solo con monto.
 *  - `service_level` (string, NOT NULL, default 'standard'): standard | express | same_day. Default por
 *    el que toda fila existente queda `standard` (back-fill implícito). Indexada para segmentar por nivel.
 *  - `sla_minutes` (int, NULLABLE): SLA objetivo en minutos; null = se deriva del nivel aguas abajo.
 *
 * Aditiva e idempotente: solo agrega columna/índice si no existen. Nunca migrate:fresh/wipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', static function (Blueprint $table): void {
            if (!Schema::hasColumn('shipments', 'cod_amount_cents')) {
                $table->bigInteger('cod_amount_cents')->nullable()->after('transport_mode');
            }

            if (!Schema::hasColumn('shipments', 'cod_currency')) {
                $table->char('cod_currency', 3)->nullable()->after('cod_amount_cents');
            }

            if (!Schema::hasColumn('shipments', 'service_level')) {
                $table->string('service_level')->default('standard')->index()->after('cod_currency');
            }

            if (!Schema::hasColumn('shipments', 'sla_minutes')) {
                $table->integer('sla_minutes')->nullable()->after('service_level');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', static function (Blueprint $table): void {
            foreach (['cod_amount_cents', 'cod_currency', 'service_level', 'sla_minutes'] as $column) {
                if (Schema::hasColumn('shipments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
