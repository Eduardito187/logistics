<?php

declare(strict_types=1);

namespace Logistics\Capacity\Infrastructure\Settings;

use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Capacity\Application\ReadModel\ShiftView;
use Logistics\Capacity\Domain\Exception\CapacityException;
use Logistics\Capacity\Domain\ValueObject\ServiceShift;
use Logistics\Capacity\Domain\ValueObject\ShiftScope;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Catálogo de turnos leído de la configuración versionada de `logistics/settings`.
 *
 * Todo el catálogo de un ámbito vive bajo UNA clave (`capacity.service_shifts.delivery` /
 * `capacity.service_shifts.carrier`), cuyo valor es un mapa `municipioId => [ {id,name,start,end}, ... ]`.
 * Se guarda así —y no una clave por municipio— porque la clave de settings no admite guiones y un UUID de
 * municipio los tiene: el id del municipio es un VALOR dentro del mapa, nunca un segmento de la clave.
 *
 * Nota de contextos: lee el valor vigente de settings por su API de lectura pública (QueryBus +
 * GetSettingQuery), no contra su persistencia; la referencia entre contextos es por su API. El lado de
 * lectura de settings ya cachea su forma primitiva (array), así que este adaptador no cachea de más.
 */
final readonly class SettingsShiftCatalog implements ShiftCatalog
{
    /** Prefijo de la clave del catálogo; se completa con el valor del ámbito (delivery|carrier). */
    public const string SETTING_KEY_PREFIX = 'capacity.service_shifts.';

    public function __construct(
        private QueryBus $queryBus,
    ) {}

    /**
     * Clave de settings del catálogo de un ámbito, p. ej. `capacity.service_shifts.delivery`.
     */
    public static function keyFor(ShiftScope $scope): string
    {
        return self::SETTING_KEY_PREFIX.$scope->value;
    }

    public function shiftsFor(string $municipalityId, string $scope): array
    {
        $shifts = $this->readShifts($municipalityId, ShiftScope::fromLoose($scope));

        usort($shifts, static fn (ServiceShift $a, ServiceShift $b): int => $a->start() <=> $b->start());

        return array_values(array_map(
            static fn (ServiceShift $shift): ShiftView => new ShiftView(
                $shift->id,
                $shift->name,
                $shift->start(),
                $shift->end(),
            ),
            $shifts,
        ));
    }

    public function findShift(string $municipalityId, string $scope, string $shiftId): ?ShiftView
    {
        foreach ($this->shiftsFor($municipalityId, $scope) as $view) {
            if ($view->id === $shiftId) {
                return $view;
            }
        }

        return null;
    }

    /**
     * Turnos de un municipio (como VOs de dominio), saltando filas corruptas en lugar de romper la lectura.
     *
     * @return list<ServiceShift>
     */
    private function readShifts(string $municipalityId, ShiftScope $scope): array
    {
        $municipalityId = trim($municipalityId);
        if ($municipalityId === '') {
            return [];
        }

        $catalog = $this->readCatalog($scope);

        $rows = $catalog[$municipalityId] ?? null;
        if (!is_array($rows)) {
            return [];
        }

        $shifts = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            try {
                /** @var array<string, mixed> $row */
                $shifts[] = ServiceShift::fromArray($row);
            } catch (CapacityException) {
                // Fila mal formada en la configuración: se ignora, no debe tumbar la lectura del resto.
                continue;
            }
        }

        return $shifts;
    }

    /**
     * Mapa `municipioId => list<array>` vigente del ámbito, o vacío si no hay versión publicada.
     *
     * @return array<string, mixed>
     */
    private function readCatalog(ShiftScope $scope): array
    {
        /** @var mixed $value */
        $value = $this->queryBus->ask(new GetSettingQuery(self::keyFor($scope)));

        if (is_array($value)) {
            /** @var array<string, mixed> $value */
            return $value;
        }

        return [];
    }
}
