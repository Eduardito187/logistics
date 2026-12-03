<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de un conteo cíclico de inventario. UUID v7 por dentro (ver AbstractId): ordenable en el
 * tiempo, lo que mantiene compactos los índices del historial aun con millones de conteos.
 */
final readonly class CycleCountId extends AbstractId {}
