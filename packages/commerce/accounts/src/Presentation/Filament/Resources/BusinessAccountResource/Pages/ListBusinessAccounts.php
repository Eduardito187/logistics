<?php

declare(strict_types=1);

namespace Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource\Pages;

use Commerce\Accounts\Presentation\Filament\Resources\BusinessAccountResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Listado de cuentas de cliente B2B (empresa/mayorista/corporativo) en el admin. Solo lectura + acciones
 * de gestión por fila (fijar condiciones, suspender, activar); no hay alta manual (nace del storefront/API).
 */
final class ListBusinessAccounts extends ListRecords
{
    protected static string $resource = BusinessAccountResource::class;
}
