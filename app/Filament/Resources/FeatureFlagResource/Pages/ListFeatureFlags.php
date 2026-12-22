<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeatureFlagResource\Pages;

use App\Filament\Resources\FeatureFlagResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Listado de feature flags runtime (ver {@see FeatureFlagResource}).
 */
final class ListFeatureFlags extends ListRecords
{
    protected static string $resource = FeatureFlagResource::class;

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New flag')),
        ];
    }
}
