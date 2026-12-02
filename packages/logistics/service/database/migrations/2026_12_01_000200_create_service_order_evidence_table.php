<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_order_evidence')) {
            return;
        }

        Schema::create('service_order_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_order_id')->index();
            // Ítem del checklist técnico capturado al resolver la visita.
            $table->string('label');
            $table->boolean('passed')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_evidence');
    }
};
