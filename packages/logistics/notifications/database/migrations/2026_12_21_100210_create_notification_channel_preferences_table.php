<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferencias de canal por cliente (I4): opt-out explícito de un cliente para un canal. Una fila por
 * (customer_key, channel). Modelo TRANSPARENTE: si un cliente no tiene filas, no hay canales
 * deshabilitados y la cascada se comporta igual que hoy. `opted_out = true` ⇒ el cliente rechazó ese
 * canal; `false` ⇒ lo habilitó explícitamente (equivale a no tener fila, pero deja constancia del opt-in).
 *
 * Aditiva e idempotente: solo crea la tabla si no existe; no toca datos existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_channel_preferences')) {
            return;
        }

        Schema::create('notification_channel_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Identificador del cliente que declara el canal/origen del aviso (p. ej. customer_id). No es
            // un UUID tipado del contexto: es una clave opaca de cara al origen; por eso string, no uuid.
            $table->string('customer_key');
            $table->string('channel');
            $table->boolean('opted_out')->default(true);
            $table->timestamps();

            $table->unique(['customer_key', 'channel']);
            $table->index('customer_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_channel_preferences');
    }
};
