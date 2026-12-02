<?php

declare(strict_types=1);

namespace Logistics\Capacity\Domain\ValueObject;

use Logistics\Capacity\Domain\Exception\CapacityException;

/**
 * Turno de servicio configurable: un nombre legible (p. ej. "Mañana") y una ventana horaria HH:MM–HH:MM
 * validada. Se compone sobre {@see TimeSlot} (reutiliza su validación de formato y de inicio < fin) en
 * lugar de reimplementarla; agrega la identidad (UUID v7) y el nombre.
 *
 * Es inmutable y PHP puro: no conoce Laravel ni la persistencia. La forma primitiva (array) se usa para
 * cachear/serializar; nunca se guarda el objeto serializado (regla 7).
 */
final readonly class ServiceShift
{
    private function __construct(
        public string $id,
        public string $name,
        public TimeSlot $window,
    ) {}

    /**
     * Construye el turno validando identidad y nombre; la ventana ya viene validada por el VO TimeSlot.
     */
    public static function create(string $id, string $name, TimeSlot $window): self
    {
        $id = trim($id);
        if ($id === '') {
            throw CapacityException::because('un turno de servicio necesita un identificador.');
        }

        $name = trim($name);
        if ($name === '') {
            throw CapacityException::because('un turno de servicio necesita un nombre.');
        }

        return new self($id, $name, $window);
    }

    /**
     * Hidrata desde su forma primitiva: `['id' => ..., 'name' => ..., 'start' => 'HH:MM', 'end' => 'HH:MM']`.
     * La ventana admite también la forma unida `'window' => 'HH:MM-HH:MM'`.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $id = isset($data['id']) && is_scalar($data['id']) ? (string) $data['id'] : '';
        $name = isset($data['name']) && is_scalar($data['name']) ? (string) $data['name'] : '';

        return self::create($id, $name, self::windowFrom($data));
    }

    public function start(): string
    {
        return $this->window->start;
    }

    public function end(): string
    {
        return $this->window->end;
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id
            && $this->name === $other->name
            && $this->window->equals($other->window);
    }

    /**
     * Forma primitiva para persistir/cachear (nunca el objeto serializado).
     *
     * @return array{id: string, name: string, start: string, end: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start' => $this->window->start,
            'end' => $this->window->end,
        ];
    }

    /**
     * Arma el TimeSlot desde `start`/`end` separados o desde `window` unido.
     *
     * @param array<string, mixed> $data
     */
    private static function windowFrom(array $data): TimeSlot
    {
        if (isset($data['window']) && is_string($data['window'])) {
            return TimeSlot::fromString($data['window']);
        }

        $start = isset($data['start']) && is_scalar($data['start']) ? (string) $data['start'] : '';
        $end = isset($data['end']) && is_scalar($data['end']) ? (string) $data['end'] : '';

        return TimeSlot::fromString("{$start}-{$end}");
    }
}
