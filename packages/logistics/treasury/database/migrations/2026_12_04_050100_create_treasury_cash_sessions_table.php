<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'treasury_cash_sessions';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Actor que cobró (collected_by_user_id del COD): chofer u operador de mostrador.
            $table->string('actor_id')->index();
            // Jornada de la caja (Y-m-d): clave natural junto al actor.
            $table->date('session_date');
            // ISO-3 moneda de la caja.
            $table->char('currency', 3);
            // Total cobrado acumulado de la jornada, en centavos.
            $table->bigInteger('collected_cents')->default(0);
            // Cobros de la jornada (VO embebido) como JSONB: delivery_id, shipment_id, method, amount_cents,
            // currency, occurred_at.
            $table->jsonb('entries')->default('[]');
            // open | reconciled
            $table->string('status')->index();
            // Efectivo declarado por la oficina al conciliar (centavos). Null mientras está abierta.
            $table->bigInteger('declared_cents')->nullable();
            // Diferencia = declarado − cobrado (centavos). Null mientras está abierta.
            $table->bigInteger('variance_cents')->nullable();
            // Quién concilió (usuario/operador de oficina). Null mientras está abierta.
            $table->string('reconciled_by')->nullable();
            $table->timestampTz('reconciled_at')->nullable();
            $table->timestamps();

            // Una sola caja por actor y jornada.
            $table->unique(['actor_id', 'session_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
