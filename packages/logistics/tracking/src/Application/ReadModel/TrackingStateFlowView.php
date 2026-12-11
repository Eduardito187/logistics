<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\ReadModel;

/**
 * Modelo de lectura del DIAGRAMA DE FLUJO DE ESTADOS del seguimiento (NET-003): la máquina de estados del
 * ciclo de vida del pedido (VisibleStatus) más el conteo VIVO de envíos en cada estado, para ver de un
 * vistazo dónde se atasca el flujo.
 *
 * Forma plana y primitiva (regla 7): se cachea su `toArray()`, nunca el enum de dominio. El `code` de cada
 * estado es su valor estable (p. ej. «ON_THE_WAY»); la ETIQUETA visible la pone la capa de presentación en
 * inglés vía `__()` (es.json EN→ES), para no filtrar el copy en español del dominio al admin.
 */
final readonly class TrackingStateFlowView
{
    /**
     * @param list<array{code: string, count: int, initial: bool, terminal: bool}> $states
     * @param list<array{from: string, to: string}>                                $transitions
     */
    public function __construct(
        public array $states,
        public array $transitions,
        public string $generatedAt,
    ) {}

    /**
     * @return array{states: list<array{code: string, count: int, initial: bool, terminal: bool}>, transitions: list<array{from: string, to: string}>, generated_at: string}
     */
    public function toArray(): array
    {
        return [
            'states' => $this->states,
            'transitions' => $this->transitions,
            'generated_at' => $this->generatedAt,
        ];
    }
}
