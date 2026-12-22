<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Query\GetChannelPreferences;

use Logistics\Shared\Application\Query\Query;

/**
 * Preferencias de canal de un cliente (I4): devuelve el catálogo completo de canales con el estado
 * (habilitado/rechazado) de cada uno para `customerKey`. Para la pantalla de preferencias de la app.
 */
final readonly class GetChannelPreferences implements Query
{
    public function __construct(
        public string $customerKey,
    ) {}
}
