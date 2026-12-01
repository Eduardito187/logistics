<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Logistics\Execution\Application\Command\CreateFailureReason\CreateFailureReason as CreateCommand;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource;
use Logistics\Shared\Application\Command\CommandBus;

final class CreateFailureReason extends CreateRecord
{
    protected static string $resource = FailureReasonResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $label = is_string($data['label'] ?? null) ? $data['label'] : '';
        $code = is_string($data['code'] ?? null) && trim((string) $data['code']) !== ''
            ? (string) $data['code']
            : null;

        try {
            app(CommandBus::class)->dispatch(new CreateCommand(
                label: $label,
                code: $code,
                active: (bool) ($data['active'] ?? true),
                requiresPhoto: (bool) ($data['requires_photo'] ?? false),
                requiresNote: (bool) ($data['requires_note'] ?? false),
                noteLabel: is_string($data['note_label'] ?? null) ? $data['note_label'] : null,
                sortOrder: (int) ($data['sort_order'] ?? 0),
                allowedResolutions: is_array($data['allowed_resolutions'] ?? null) ? array_values(array_filter($data['allowed_resolutions'], 'is_string')) : [],
                defaultResolution: is_string($data['default_resolution'] ?? null) ? $data['default_resolution'] : null,
            ));
        } catch (ExecutionException $e) {
            Notification::make()
                ->title(__('Could not create the failure reason'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }

        return FailureReasonRecord::query()
            ->where('label', trim($label))
            ->orderByDesc('created_at')
            ->firstOrFail();
    }
}
