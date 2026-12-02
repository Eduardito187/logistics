<?php

declare(strict_types=1);

namespace Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource\Pages;

use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Logistics\Service\Presentation\Filament\Resources\ServiceOrderResource;

/**
 * Ficha de detalle de una orden de servicio (infolist del Resource + acciones de ciclo en la cabecera:
 * asignar, marcar en sitio, resolver, reprogramar, cancelar). Título por el código legible, no el UUID.
 */
final class ViewServiceOrder extends ViewRecord
{
    protected static string $resource = ServiceOrderResource::class;

    public function getTitle(): string
    {
        $code = $this->getRecord()->getAttribute('code');
        if (is_string($code) && $code !== '') {
            return $code;
        }

        $title = parent::getTitle();

        return $title instanceof Htmlable ? $title->toHtml() : $title;
    }
}
