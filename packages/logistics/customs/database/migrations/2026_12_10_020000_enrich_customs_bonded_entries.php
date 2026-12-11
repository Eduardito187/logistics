<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADITIVA e idempotente (regla "works on fresh docker"): enriquece la entrada en depósito transitorio de la
 * Ola 2 de importaciones:
 *  - Régimen aduanero (I-004), número de DUI/DIM de primera clase y aduana/recinto (I-003/I-027).
 *  - Tipo de cambio aplicado USD→moneda nacional (I-011).
 *  - País de origen y proveedor del exterior (I-022).
 *  - Clave de idempotencia del registro (I-023).
 *  - Saldos nacionalizados/rechazados por SKU para la nacionalización parcial (I-015/I-016), JSONB.
 *  - Secuencia Postgres para `nextReference()` atómico y sin full scan (I-036/I-037).
 *  - Índices para buscar por DUI/proveedor/clave y GIN sobre los documentos JSONB (I-038).
 *
 * Todas las columnas son nullable/con default: las entradas existentes quedan intactas.
 */
return new class extends Migration
{
    private const string TABLE = 'customs_bonded_entries';

    private const string SEQUENCE = 'customs_bonded_entry_ref_seq';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'regime')) {
                $table->string('regime')->nullable()->after('incoterm');
            }
            if (!Schema::hasColumn(self::TABLE, 'dui_number')) {
                $table->string('dui_number')->nullable()->after('regime');
            }
            if (!Schema::hasColumn(self::TABLE, 'customs_office')) {
                $table->string('customs_office')->nullable()->after('dui_number');
            }
            if (!Schema::hasColumn(self::TABLE, 'exchange_rate_from')) {
                $table->string('exchange_rate_from', 3)->nullable()->after('customs_office');
            }
            if (!Schema::hasColumn(self::TABLE, 'exchange_rate_to')) {
                $table->string('exchange_rate_to', 3)->nullable()->after('exchange_rate_from');
            }
            if (!Schema::hasColumn(self::TABLE, 'exchange_rate_micros')) {
                $table->bigInteger('exchange_rate_micros')->nullable()->after('exchange_rate_to');
            }
            if (!Schema::hasColumn(self::TABLE, 'country_of_origin')) {
                $table->string('country_of_origin')->nullable()->after('exchange_rate_micros');
            }
            if (!Schema::hasColumn(self::TABLE, 'foreign_supplier_name')) {
                $table->string('foreign_supplier_name')->nullable()->after('country_of_origin');
            }
            if (!Schema::hasColumn(self::TABLE, 'idempotency_key')) {
                $table->string('idempotency_key')->nullable()->after('foreign_supplier_name');
            }
            if (!Schema::hasColumn(self::TABLE, 'nationalized_quantities')) {
                $table->jsonb('nationalized_quantities')->default('{}');
            }
            if (!Schema::hasColumn(self::TABLE, 'rejected_quantities')) {
                $table->jsonb('rejected_quantities')->default('{}');
            }
        });

        // DDL específico de Postgres (la plataforma corre siempre sobre PostgreSQL). Idempotente.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Secuencia para la referencia humana atómica (I-036/I-037). Arranca por delante del máximo existente.
        DB::statement('CREATE SEQUENCE IF NOT EXISTS '.self::SEQUENCE);
        $row = DB::selectOne(
            "select coalesce(max(substring(reference from '[0-9]+$')::bigint), 0) as m "
            .'from '.self::TABLE." where reference like 'BOND-%'",
        );
        $max = $row !== null && isset($row->m) ? (int) $row->m : 0;
        if ($max > 0) {
            DB::statement('select setval(?, ?, true)', [self::SEQUENCE, $max]);
        }

        // Índices de búsqueda (I-038): proveedor, DUI, clave de idempotencia y GIN sobre documentos JSONB.
        DB::statement('CREATE INDEX IF NOT EXISTS customs_bonded_entries_supplier_id_index ON '.self::TABLE.' (supplier_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS customs_bonded_entries_dui_number_index ON '.self::TABLE.' (dui_number)');
        DB::statement('CREATE INDEX IF NOT EXISTS customs_bonded_entries_idempotency_key_index ON '.self::TABLE.' (idempotency_key)');
        DB::statement('CREATE INDEX IF NOT EXISTS customs_bonded_entries_status_deadline_index ON '.self::TABLE.' (status, deadline)');
        DB::statement('CREATE INDEX IF NOT EXISTS customs_bonded_entries_documents_gin ON '.self::TABLE.' USING GIN (documents jsonb_path_ops)');
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach ([
                'customs_bonded_entries_supplier_id_index',
                'customs_bonded_entries_dui_number_index',
                'customs_bonded_entries_idempotency_key_index',
                'customs_bonded_entries_status_deadline_index',
                'customs_bonded_entries_documents_gin',
            ] as $index) {
                DB::statement('DROP INDEX IF EXISTS '.$index);
            }
            DB::statement('DROP SEQUENCE IF EXISTS '.self::SEQUENCE);
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            foreach ([
                'regime',
                'dui_number',
                'customs_office',
                'exchange_rate_from',
                'exchange_rate_to',
                'exchange_rate_micros',
                'country_of_origin',
                'foreign_supplier_name',
                'idempotency_key',
                'nationalized_quantities',
                'rejected_quantities',
            ] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
