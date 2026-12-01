<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Logistics\Execution\Application\Command\UpdateFailureReason\UpdateFailureReason as UpdateCommand;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource;
use Logistics\Shared\Application\Command\CommandBus;

final class EditFailureReason extends EditRecord
{
    protected static string $resource = FailureReasonResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $code = (string) $record->getAttribute('code');

        try {
            app(CommandBus::class)->dispatch(new UpdateCommand(
                code: $code,
                label: is_string($data['label'] ?? null) ? $data['label'] : null,
                active: isset($data['active']) ? (bool) $data['active'] : null,
                requiresPhoto: isset($data['requires_photo']) ? (bool) $data['requires_photo'] : null,
                requiresNote: isset($data['requires_note']) ? (bool) $data['requires_note'] : null,
                noteLabel: is_string($data['note_label'] ?? null) ? $data['note_label'] : null,
                sortOrder: isset($data['sort_order']) ? (int) $data['sort_order'] : null,
                allowedResolutions: is_array($data['allowed_resolutions'] ?? null) ? array_values(array_filter($data['allowed_resolutions'], 'is_string')) : null,
                defaultResolution: is_string($data['default_resolution'] ?? null) ? $data['default_resolution'] : null,
            ));
        } catch (ExecutionException $e) {
            Notification::make()
                ->title(__('Could not update the failure reason'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }

        return $record->refresh();
    }
}
