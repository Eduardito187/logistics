<?php

declare(strict_types=1);

namespace Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Logistics\Treasury\Presentation\Filament\Resources\CashSessionResource;

/**
 * Vista de detalle de una sesión de caja (COD): cabecera (esperado/declarado/diferencia) + cobros.
 */
final class ViewCashSession extends ViewRecord
{
    protected static string $resource = CashSessionResource::class;

    public function getTitle(): string
    {
        $date = $this->getRecord()->getAttribute('session_date');

        return is_object($date) && method_exists($date, 'format')
            ? (string) $date->format('Y-m-d')
            : 'Cash session';
    }
}
