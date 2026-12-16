<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\CockpitNote;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserRole;

/**
 * Modelos simples de la capa app (preferencias/actividad humana, no dominio): casts, relaciones y helpers.
 */
it('UserRole castea el rol y resuelve su usuario', function (): void {
    $user = User::factory()->create();
    $row = UserRole::create(['user_id' => $user->id, 'role' => Role::Chofer]);

    expect($row->role)->toBe(Role::Chofer)
        ->and($row->user->id)->toBe($user->id);
});

it('UserPreference castea los mapas y resuelve su usuario', function (): void {
    $user = User::factory()->create();
    $pref = UserPreference::create([
        'user_id' => $user->id,
        'preferences' => ['ui.theme' => 'dark'],
        'key_updated_at' => ['ui.theme' => '2026-12-16T00:00:00Z'],
    ]);

    expect($pref->preferences)->toBe(['ui.theme' => 'dark'])
        ->and($pref->key_updated_at)->toBe(['ui.theme' => '2026-12-16T00:00:00Z'])
        ->and($pref->user->id)->toBe($user->id);
});

it('CockpitNote.isOpenTask distingue tarea pendiente de nota o tarea hecha', function (): void {
    $task = CockpitNote::create([
        'subject_type' => 'order', 'subject_id' => 'o-1', 'body' => 'x',
        'kind' => CockpitNote::KIND_TASK, 'done_at' => null,
    ]);
    $note = CockpitNote::create([
        'subject_type' => 'order', 'subject_id' => 'o-1', 'body' => 'y',
        'kind' => CockpitNote::KIND_NOTE,
    ]);
    $doneTask = CockpitNote::create([
        'subject_type' => 'order', 'subject_id' => 'o-1', 'body' => 'z',
        'kind' => CockpitNote::KIND_TASK, 'done_at' => now(),
    ]);

    expect($task->isOpenTask())->toBeTrue()
        ->and($note->isOpenTask())->toBeFalse()
        ->and($doneTask->isOpenTask())->toBeFalse();
});
