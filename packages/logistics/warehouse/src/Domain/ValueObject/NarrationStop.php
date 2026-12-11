<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Parada de un recorrido guiado del gemelo (AI-004, narración automática). Encadena una CÁMARA del gemelo
 * (a qué mirar) con texto TEMPLADO: `titleKey` es la clave de plantilla del título y `bullets` una lista de
 * {clave de plantilla, params} con los NÚMEROS REALES ya calculados. El cliente resuelve las plantillas
 * (en es.json, inglés con placeholders) e inserta los params; NO se genera texto con un LLM.
 *
 * `focusType` dice qué encuadrar: 'overview' (el nodo completo), 'zone' (una zona), 'aisle' (un pasillo) o
 * 'bins' (un conjunto de bins, p. ej. anomalías). `locationIds` lleva los bins a enfocar cuando aplica
 * (nunca se muestran al usuario: son para `flyTo`); `focusKey` el nombre legible de la zona/pasillo.
 * PHP puro, inmutable.
 */
final readonly class NarrationStop
{
    /**
     * @param list<array{key: string, params: array<string, string|int|float>}> $bullets
     * @param list<string>                                                      $locationIds
     */
    public function __construct(
        public int $order,
        public string $focusType,
        public ?string $focusKey,
        public array $locationIds,
        public string $titleKey,
        public array $bullets,
    ) {}
}
