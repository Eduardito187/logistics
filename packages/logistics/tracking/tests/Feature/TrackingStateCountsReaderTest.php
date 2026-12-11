<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Logistics\Tracking\Application\Contract\TrackingStateCountsReader;

/**
 * Conteos vivos por estado de punta a punta contra PostgreSQL (base logistics_test): se insertan envíos de
 * seguimiento con distintos estados y el lector los agrupa por estado. Tolerante: una tabla ausente daría un
 * mapa vacío (no se puede provocar aquí, pero la rama está cubierta por el try/catch del lector).
 */
it('counts tracking shipments grouped by visible status', function (): void {
    $insert = static function (string $status) {
        DB::table('tracking_shipments')->insert([
            'id' => (string) Str::uuid(),
            'shipment_id' => (string) Str::uuid(),
            'token' => (string) Str::uuid(),
            'status' => $status,
            'remaining_stops' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $insert('ON_THE_WAY');
    $insert('ON_THE_WAY');
    $insert('DELIVERED');

    /** @var TrackingStateCountsReader $reader */
    $reader = app(TrackingStateCountsReader::class);
    $counts = $reader->countsByStatus();

    expect($counts['ON_THE_WAY'] ?? 0)->toBe(2)
        ->and($counts['DELIVERED'] ?? 0)->toBe(1);
});
