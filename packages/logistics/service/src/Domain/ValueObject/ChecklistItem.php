<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Ítem del checklist técnico capturado al resolver la visita: una comprobación con su resultado y una nota
 * opcional. Value object inmutable.
 *
 * Ejemplos: "Equipo enciende" (passed), "Cableado revisado" (passed), "Prueba de agua" (failed + nota).
 */
final readonly class ChecklistItem
{
    private function __construct(
        public string $label,
        public bool $passed,
        public ?string $note,
    ) {}

    public static function of(string $label, bool $passed, ?string $note = null): self
    {
        $label = trim($label);
        if ($label === '') {
            throw ServiceException::because('Un ítem del checklist técnico debe tener una etiqueta.');
        }
        $note = $note !== null ? trim($note) : null;
        $note = $note === '' ? null : $note;

        return new self($label, $passed, $note);
    }

    public function equals(self $other): bool
    {
        return $this->label === $other->label
            && $this->passed === $other->passed
            && $this->note === $other->note;
    }

    /**
     * @return array{label: string, passed: bool, note: string|null}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'passed' => $this->passed,
            'note' => $this->note,
        ];
    }
}
