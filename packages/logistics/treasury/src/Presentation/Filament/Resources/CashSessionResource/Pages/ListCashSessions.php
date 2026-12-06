<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource;

/**
 * Listado de sesiones de caja (COD) en el admin. Sin alta manual: las cajas las abre el adaptador de
 * outbox al llegar el primer cobro del día.
 */
final class ListCashSessions extends ListRecords
{
    protected static string $resource = CashSessionResource::class;
}
