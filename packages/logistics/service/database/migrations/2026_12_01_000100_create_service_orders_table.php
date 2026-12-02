<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_orders')) {
            return;
        }

        Schema::create('service_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Correlativo legible de cara al usuario (nunca el UUID). Único.
            $table->string('code')->unique();
            // install | deliver | dispatch | repair
            $table->string('type')->index();
            // Cliente: nombre legible (siempre presente) + id externo opcional (accounts, OLA 4).
            $table->string('customer_name');
            $table->string('customer_id')->nullable()->index();
            $table->string('address');
            // Origen opcional: nace de un pedido/envío (order | shipment) o es independiente (ambos null).
            $table->string('origin_kind')->nullable();
            $table->string('origin_reference')->nullable()->index();
            // Técnico asignado (id del usuario como texto). Nullable: se puede agendar sin técnico.
            $table->string('technician_id')->nullable()->index();
            // Agenda: día + ventana/turno (código configurable).
            $table->date('scheduled_date')->index();
            $table->string('window');
            // scheduled | on_site | resolved | rescheduled | cancelled
            $table->string('status')->index();
            // Fotos de la evidencia (prueba del servicio); el checklist va en service_order_evidence.
            $table->jsonb('evidence_photos')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_orders');
    }
};
