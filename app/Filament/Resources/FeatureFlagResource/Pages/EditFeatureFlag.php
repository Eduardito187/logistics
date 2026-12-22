<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeatureFlagResource\Pages;

use App\Filament\Resources\FeatureFlagResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Edición de un feature flag runtime: togglear, ajustar el porcentaje de despliegue y la descripción.
 * Guardar invalida la caché del servicio (efecto inmediato). Ver {@see FeatureFlagResource}.
 */
final class EditFeatureFlag extends EditRecord
{
    protected static string $resource = FeatureFlagResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
