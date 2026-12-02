<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\ValueObject;

use Logistics\Service\Domain\Exception\ServiceException;

/**
 * Evidencia de una visita técnica resuelta: las fotos (prueba de servicio, al menos una) y el checklist
 * técnico de ítems. Value object inmutable.
 *
 * La FOTO es la prueba (igual que el POD, R6 del roadmap): resolver sin al menos una foto es inválido. El
 * checklist puede venir vacío (no toda orden exige comprobaciones), pero las fotos no.
 */
final readonly class ServiceEvidence
{
    /**
     * @param list<string>        $photoUrls
     * @param list<ChecklistItem> $checklist
     */
    private function __construct(
        public array $photoUrls,
        public array $checklist,
    ) {}

    /**
     * @param list<string>        $photoUrls
     * @param list<ChecklistItem> $checklist
     */
    public static function of(array $photoUrls, array $checklist = []): self
    {
        $photoUrls = array_values(array_filter(
            array_map(static fn (string $url): string => trim($url), $photoUrls),
            static fn (string $url): bool => $url !== '',
        ));
        if ($photoUrls === []) {
            throw ServiceException::because('La evidencia de la visita técnica exige al menos una foto.');
        }

        return new self($photoUrls, array_values($checklist));
    }

    /**
     * @return list<array{label: string, passed: bool, note: string|null}>
     */
    public function checklistToArray(): array
    {
        return array_map(static fn (ChecklistItem $item): array => $item->toArray(), $this->checklist);
    }

    /**
     * @return array{photo_urls: list<string>, checklist: list<array{label: string, passed: bool, note: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'photo_urls' => $this->photoUrls,
            'checklist' => $this->checklistToArray(),
        ];
    }
}
