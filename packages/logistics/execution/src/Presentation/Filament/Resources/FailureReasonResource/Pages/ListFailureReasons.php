<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource;

final class ListFailureReasons extends ListRecords
{
    protected static string $resource = FailureReasonResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New failure reason')),
        ];
    }
}
