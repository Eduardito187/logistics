<?php

declare(strict_types=1);

namespace Logistics\Tracking\Application\Query\GetTrackingStateFlow;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el diagrama de flujo de estados del seguimiento (máquina de estados + conteos vivos). Sin filtros:
 * el número de estados es fijo y los conteos salen de una sola agrupación barata.
 */
final readonly class GetTrackingStateFlow implements Query {}
