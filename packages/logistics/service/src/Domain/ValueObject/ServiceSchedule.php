<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use DateTimeImmutable;
use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Agenda de una visita técnica: la fecha (día) y la ventana horaria. Value object inmutable.
 *
 * La `window` es el código de la ventana/turno (texto libre: `morning`, `afternoon`, o el código de un
 * turno del catálogo de capacity si el orquestador lo cablea). No se modela como enum para no acoplar
 * service al catálogo de turnos, que es configurable (reusa el patrón de turnos, 0.3 del roadmap).
 */
final readonly class ServiceSchedule
{
    private function __construct(
        public DateTimeImmutable $date,
        public string $window,
    ) {}

    public static function of(DateTimeImmutable $date, string $window): self
    {
        $window = trim($window);
        if ($window === '') {
            throw ServiceException::because('La agenda debe indicar una ventana horaria (turno).');
        }

        // Normaliza a medianoche: la agenda es por día, la hora exacta la da la ventana.
        return new self($date->setTime(0, 0), $window);
    }

    public function equals(self $other): bool
    {
        return $this->date->format('Y-m-d') === $other->date->format('Y-m-d')
            && $this->window === $other->window;
    }

    /**
     * @return array{date: string, window: string}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->format('Y-m-d'),
            'window' => $this->window,
        ];
    }
}
