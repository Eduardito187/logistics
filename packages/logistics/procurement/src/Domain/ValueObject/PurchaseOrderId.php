<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\ValueObject;

use Logistics\Shared\Domain\ValueObject\AbstractId;

/**
 * Identidad tipada de una orden de compra. Por dentro es un UUID v7 (ver AbstractId).
 *
 * OJO: el UUID NO es el número visible de la orden; el número humano (`PO-000123`) es un correlativo
 * aparte que custodia el agregado y nunca se reemplaza por este id en la UI.
 */
final readonly class PurchaseOrderId extends AbstractId {}
