<?php

declare(strict_types=1);

namespace Logistics\Carriers\Infrastructure\ReadSide;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Logistics\Carriers\Application\Contract\CarrierServiceShifts;

/**
 * Lectura/escritura SQL de los turnos de servicio de transportista por municipio (tabla
 * `carrier_service_shifts`). Solo acceso de datos: no conoce el dominio.
 */
final readonly class DbCarrierServiceShifts implements CarrierServiceShifts
{
    private const TABLE = 'carrier_service_shifts';

    public function shiftIdsFor(string $carrierId, string $municipality): array
    {
        $municipality = trim($municipality);
        if ($carrierId === '' || $municipality === '') {
            return [];
        }

        return array_values(
            DB::table(self::TABLE)
                ->where('carrier_id', $carrierId)
                ->where('municipality', $municipality)
                ->orderBy('shift_id')
                ->pluck('shift_id')
                ->map(static fn (mixed $id): string => \is_string($id) ? $id : '')
                ->all(),
        );
    }

    public function set(string $carrierId, string $municipality, string $shiftId): void
    {
        $municipality = trim($municipality);
        $shiftId = trim($shiftId);
        if ($carrierId === '' || $municipality === '' || $shiftId === '') {
            return;
        }

        DB::table(self::TABLE)->insertOrIgnore([
            'carrier_id' => $carrierId,
            'municipality' => $municipality,
            'shift_id' => $shiftId,
            'created_at' => new DateTimeImmutable,
        ]);
    }

    public function allFor(string $carrierId): array
    {
        if ($carrierId === '') {
            return [];
        }

        $rows = DB::table(self::TABLE)
            ->where('carrier_id', $carrierId)
            ->orderBy('municipality')
            ->orderBy('shift_id')
            ->get(['municipality', 'shift_id']);

        /** @var list<array{municipality: string, shift_id: string}> $out */
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'municipality' => \is_string($row->municipality) ? $row->municipality : '',
                'shift_id' => \is_string($row->shift_id) ? $row->shift_id : '',
            ];
        }

        return $out;
    }
}
