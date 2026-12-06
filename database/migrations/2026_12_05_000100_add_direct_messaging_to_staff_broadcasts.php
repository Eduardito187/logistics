<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mensajería INTERNA entre operadores (peer-to-peer), extendiendo de forma ADITIVA las tablas de avisos
 * internos que ya existen. En vez de duplicar el fan-out, la lectura, el push y el tiempo real, un mensaje
 * directo es una fila más de `staff_broadcasts` marcada con `kind = 'direct'` y agrupada por `thread_id`:
 *
 *  - `thread_id`   agrupa todos los mensajes de una misma conversación (el primer mensaje abre el hilo y su
 *                  propio id es el `thread_id` de todos los que le siguen);
 *  - `reply_to_id` apunta al mensaje al que responde (null en el que abre el hilo);
 *  - `kind`        distingue el aviso masivo histórico (`broadcast`) del mensaje peer-to-peer (`direct`).
 *
 * El fan-out a los participantes sigue siendo `staff_broadcast_recipients` (una fila por participante, con su
 * `read_at` / `pushed_at`): así el badge unificado de `/app/inbox`, el push y `inbox.updated` funcionan sin
 * tocar nada. Aditiva e idempotente (guardas `hasColumn`). El default `broadcast` deja a las filas viejas como
 * avisos, y a `thread_id` nulo, de modo que no aparecen como hilos de mensajería.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('staff_broadcasts')) {
            return;
        }

        Schema::table('staff_broadcasts', function (Blueprint $table): void {
            if (!Schema::hasColumn('staff_broadcasts', 'kind')) {
                $table->string('kind', 20)->default('broadcast')->index();
            }
            if (!Schema::hasColumn('staff_broadcasts', 'thread_id')) {
                $table->uuid('thread_id')->nullable()->index();
            }
            if (!Schema::hasColumn('staff_broadcasts', 'reply_to_id')) {
                $table->uuid('reply_to_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('staff_broadcasts')) {
            return;
        }

        Schema::table('staff_broadcasts', function (Blueprint $table): void {
            foreach (['reply_to_id', 'thread_id', 'kind'] as $column) {
                if (Schema::hasColumn('staff_broadcasts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
