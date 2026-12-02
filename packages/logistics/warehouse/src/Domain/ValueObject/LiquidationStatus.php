<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Estado de una liquidación de bodega: `open` (borrador, ya agrupa sus ítems valorizados) o `confirmed`
 * (cerrada contablemente). Confirmar es terminal.
 */
enum LiquidationStatus: string
{
    case Open = 'open';
    case Confirmed = 'confirmed';
}
