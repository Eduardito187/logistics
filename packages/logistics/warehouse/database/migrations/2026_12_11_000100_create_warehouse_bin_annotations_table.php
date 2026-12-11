<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anotaciones/pins del gemelo 3D del almacén (roadmap 3D GW-011): una nota corta anclada a un bin (p. ej.
 * "revisar discrepancia"), visible como pin 3D en la escena. Es un dato PRESENTACIONAL del visor, NO un
 * concepto de dominio: no emite eventos, no toca el outbox ni SAP, y se lee/escribe directamente desde la
 * Page del admin (tolerante). Por eso vive en su propia tabla aditiva en vez de en un agregado del WMS.
 *
 * Aditiva e idempotente (guarda hasTable): solo crea la tabla si falta; no toca datos existentes. PK UUID v7
 * (texto, ordenable en el tiempo). El tiempo es `timestamptz` (memoria eloquent-timestamptz-offset).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_bin_annotations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Nodo y bin al que se ancla la nota (el bin se dibuja desde warehouse_locations).
            $table->uuid('node_id');
            $table->uuid('location_id');
            // Texto corto de la nota/tarea.
            $table->text('body');
            // open | done: la nota se puede marcar resuelta sin borrarla.
            $table->string('status', 16)->default('open');
            // Autor (id del usuario del admin) auditado cuando la Page lo inyecta; opcional.
            $table->string('author_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('resolved_at')->nullable();

            // Listado por nodo (lo que pide el visor al cambiar de nodo) y por bin (pins de un bin).
            $table->index(['node_id', 'status'], 'warehouse_bin_annotations_node_status_idx');
            $table->index('location_id', 'warehouse_bin_annotations_location_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
