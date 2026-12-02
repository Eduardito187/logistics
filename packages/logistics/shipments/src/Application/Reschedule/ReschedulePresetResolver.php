<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Reschedule;

use DateTimeImmutable;

/**
 * Deriva, del lado del servidor, la fecha + ventana de una reprogramación a partir de un PRESET y de los
 * turnos de entrega configurados para el municipio. Es PHP puro y determinista (recibe el "ahora" como
 * parámetro): toda su lógica es unit-testeable sin Laravel ni base.
 *
 * Presets:
 *  - `next_day`     : el día siguiente a la fecha actual del envío (o a hoy, el que sea posterior),
 *                     con el primer turno del municipio o, si no hay turnos, la ventana solicitada.
 *  - `next_shift`   : el PRÓXIMO turno del municipio desde el "ahora" (hoy si queda uno por empezar, si
 *                     no el primero de mañana). Sin turnos configurados no se puede resolver → null.
 *  - `specific_time`: fecha + ventana explícitas (o la ventana del turno indicado). Sin fecha → null.
 *
 * Un `null` significa "el preset no se puede resolver con estos datos" (p. ej. «siguiente turno» sin
 * turnos): el llamador lo traduce a un rechazo o a un fallback. Nunca lanza.
 */
final class ReschedulePresetResolver
{
    public const NEXT_DAY = 'next_day';

    public const NEXT_SHIFT = 'next_shift';

    public const SPECIFIC_TIME = 'specific_time';

    /**
     * @param  list<array{id: string, starts_at: string, ends_at: string}> $shifts      turnos del municipio ('H:i'), en cualquier orden
     * @param  string                                                      $preset      uno de self::NEXT_DAY|NEXT_SHIFT|SPECIFIC_TIME
     * @param  ?string                                                     $currentDate fecha comprometida del envío ('Y-m-d'), o null
     * @return ?ResolvedSchedule                                           null si el preset no puede resolverse con los datos dados
     */
    public function resolve(
        string $preset,
        DateTimeImmutable $now,
        ?string $currentDate,
        array $shifts,
        ?string $shiftId,
        ?string $requestedDate,
        ?string $requestedWindowStart,
        ?string $requestedWindowEnd,
    ): ?ResolvedSchedule {
        $shifts = $this->ordered($shifts);

        return match ($preset) {
            self::NEXT_DAY => $this->nextDay($now, $currentDate, $shifts, $shiftId, $requestedWindowStart, $requestedWindowEnd),
            self::NEXT_SHIFT => $this->nextShift($now, $shifts),
            self::SPECIFIC_TIME => $this->specificTime($shifts, $shiftId, $requestedDate, $requestedWindowStart, $requestedWindowEnd),
            default => null,
        };
    }

    /**
     * Día siguiente a la fecha actual del envío (o a hoy, el posterior), con el primer turno del municipio;
     * sin turnos, con la ventana solicitada (o la del turno indicado). Sin ventana posible → null.
     *
     * @param list<array{id: string, starts_at: string, ends_at: string}> $shifts
     */
    private function nextDay(
        DateTimeImmutable $now,
        ?string $currentDate,
        array $shifts,
        ?string $shiftId,
        ?string $requestedWindowStart,
        ?string $requestedWindowEnd,
    ): ?ResolvedSchedule {
        $base = $this->parseDate($currentDate) ?? $now;
        $today = $now->setTime(0, 0);
        if ($base < $today) {
            $base = $today;
        }

        $date = $base->modify('+1 day')->format('Y-m-d');

        $window = $this->windowFor($shifts, $shiftId, $requestedWindowStart, $requestedWindowEnd);
        if ($window === null) {
            return null;
        }

        return new ResolvedSchedule($date, $window[0], $window[1]);
    }

    /**
     * Próximo turno desde el "ahora": hoy si queda alguno por empezar, si no el primero de mañana.
     *
     * @param list<array{id: string, starts_at: string, ends_at: string}> $shifts
     */
    private function nextShift(DateTimeImmutable $now, array $shifts): ?ResolvedSchedule
    {
        if ($shifts === []) {
            return null;
        }

        $nowTime = $now->format('H:i');
        foreach ($shifts as $shift) {
            if ($shift['starts_at'] > $nowTime) {
                return new ResolvedSchedule($now->format('Y-m-d'), $shift['starts_at'], $shift['ends_at']);
            }
        }

        $first = $shifts[0];

        return new ResolvedSchedule($now->modify('+1 day')->format('Y-m-d'), $first['starts_at'], $first['ends_at']);
    }

    /**
     * Fecha + ventana explícitas (o la ventana del turno indicado). Sin fecha o sin ventana → null.
     *
     * @param list<array{id: string, starts_at: string, ends_at: string}> $shifts
     */
    private function specificTime(
        array $shifts,
        ?string $shiftId,
        ?string $requestedDate,
        ?string $requestedWindowStart,
        ?string $requestedWindowEnd,
    ): ?ResolvedSchedule {
        if ($this->parseDate($requestedDate) === null || $requestedDate === null) {
            return null;
        }

        // Hora puntual: el turno indicado manda; si no, la ventana EXPLÍCITA pedida (es "puntual"); recién
        // después, como respaldo, el primer turno del municipio. (A diferencia de next_day, acá la ventana
        // solicitada gana al primer turno.)
        $window = null;
        if ($shiftId !== null) {
            foreach ($shifts as $shift) {
                if ($shift['id'] === $shiftId) {
                    $window = [$shift['starts_at'], $shift['ends_at']];
                    break;
                }
            }
        }
        if ($window === null && $requestedWindowStart !== null && $requestedWindowEnd !== null) {
            $window = [$requestedWindowStart, $requestedWindowEnd];
        }
        if ($window === null && $shifts !== []) {
            $window = [$shifts[0]['starts_at'], $shifts[0]['ends_at']];
        }
        if ($window === null) {
            return null;
        }

        return new ResolvedSchedule($requestedDate, $window[0], $window[1]);
    }

    /**
     * Ventana a usar: la del turno indicado si existe, luego el primer turno del municipio, luego la ventana
     * solicitada. Null si no hay ninguna.
     *
     * @param  list<array{id: string, starts_at: string, ends_at: string}> $shifts
     * @return array{0: string, 1: string}|null
     */
    private function windowFor(array $shifts, ?string $shiftId, ?string $requestedWindowStart, ?string $requestedWindowEnd): ?array
    {
        if ($shiftId !== null) {
            foreach ($shifts as $shift) {
                if ($shift['id'] === $shiftId) {
                    return [$shift['starts_at'], $shift['ends_at']];
                }
            }
        }

        if ($shifts !== []) {
            return [$shifts[0]['starts_at'], $shifts[0]['ends_at']];
        }

        if ($requestedWindowStart !== null && $requestedWindowEnd !== null) {
            return [$requestedWindowStart, $requestedWindowEnd];
        }

        return null;
    }

    /**
     * Turnos ordenados por hora de inicio (los que vengan mal formados se descartan).
     *
     * @param  list<array{id: string, starts_at: string, ends_at: string}> $shifts
     * @return list<array{id: string, starts_at: string, ends_at: string}>
     */
    private function ordered(array $shifts): array
    {
        $clean = [];
        foreach ($shifts as $shift) {
            if ($shift['starts_at'] !== '' && $shift['ends_at'] !== '') {
                $clean[] = $shift;
            }
        }

        usort($clean, static fn (array $a, array $b): int => $a['starts_at'] <=> $b['starts_at']);

        return $clean;
    }

    /** Fecha `Y-m-d` válida como DateTimeImmutable a medianoche, o null. */
    private function parseDate(?string $date): ?DateTimeImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed === false ? null : $parsed;
    }
}
