<?php

declare(strict_types=1);

use App\Http\Support\UserPreferenceSchema;

/**
 * Esquema de preferencias de la app: lista cerrada de claves tipadas + espacio libre `app.*`. Valida y
 * normaliza; una clave desconocida fuera de `app.*` se rechaza.
 */
it('rechaza un payload que es lista en vez de objeto', function (): void {
    $errors = UserPreferenceSchema::validate(['a', 'b']);

    expect($errors)->toHaveKey('preferences');
});

it('rechaza más de MAX_KEYS_PER_REQUEST claves', function (): void {
    $many = [];
    for ($i = 0; $i <= UserPreferenceSchema::MAX_KEYS_PER_REQUEST; $i++) {
        $many['app.k'.$i] = 1;
    }

    expect(UserPreferenceSchema::validate($many))->toHaveKey('preferences');
});

it('acepta un payload vacío y valores null (borrado) de claves conocidas o app.*', function (): void {
    expect(UserPreferenceSchema::validate([]))->toBe([])
        ->and(UserPreferenceSchema::validate(['ui.theme' => null, 'app.foo' => null]))->toBe([]);
});

it('valida cada tipo conocido (bool/enum/number/string/string_list)', function (): void {
    expect(UserPreferenceSchema::validate([
        'ui.high_contrast' => true,
        'ui.theme' => 'dark',
        'ui.text_scale' => 1.5,
        'printer.model' => 'Zebra',
        'ui.home_widgets' => ['a', 'b'],
    ]))->toBe([]);

    // Inválidos: uno por tipo.
    $bad = UserPreferenceSchema::validate([
        'ui.high_contrast' => 'no-bool',
        'ui.theme' => 'violeta',
        'ui.text_scale' => 99,
        'printer.model' => str_repeat('x', 200),
        'ui.home_widgets' => 'no-es-lista',
    ]);

    expect($bad)->toHaveKeys([
        'preferences.ui.high_contrast',
        'preferences.ui.theme',
        'preferences.ui.text_scale',
        'preferences.printer.model',
        'preferences.ui.home_widgets',
    ]);
});

it('valida los bordes de number y string_list', function (): void {
    expect(UserPreferenceSchema::validate(['ui.text_scale' => 'x']))->toHaveKey('preferences.ui.text_scale') // no numérico
        ->and(UserPreferenceSchema::validate(['ui.home_widgets' => array_fill(0, 40, 'x')]))->toHaveKey('preferences.ui.home_widgets') // demasiados
        ->and(UserPreferenceSchema::validate(['ui.home_widgets' => ['   ']]))->toHaveKey('preferences.ui.home_widgets') // ítem vacío
        ->and(UserPreferenceSchema::validate(['ui.home_widgets' => [str_repeat('x', 100)]]))->toHaveKey('preferences.ui.home_widgets'); // ítem largo
});

it('rechaza una clave desconocida fuera de app.*', function (): void {
    expect(UserPreferenceSchema::validate(['random.key' => 1]))->toHaveKey('preferences.random.key')
        ->and(UserPreferenceSchema::validate(['app.MAYUS' => 1]))->toHaveKey('preferences.app.MAYUS'); // patrón free inválido
});

it('valida el espacio libre app.* (JSON y tamaño)', function (): void {
    expect(UserPreferenceSchema::validate(['app.ok' => ['x' => 1]]))->toBe([])
        ->and(UserPreferenceSchema::validate(['app.inf' => INF]))->toHaveKey('preferences.app.inf') // JSON inválido
        ->and(UserPreferenceSchema::validate(['app.big' => str_repeat('a', 5000)]))->toHaveKey('preferences.app.big'); // excede bytes
});

it('normaliza valores validados', function (): void {
    expect(UserPreferenceSchema::normalize('ui.text_scale', 2))->toBe(2.0)
        ->and(UserPreferenceSchema::normalize('printer.model', '  Zebra  '))->toBe('Zebra')
        ->and(UserPreferenceSchema::normalize('ui.home_widgets', ['a', 'a', 'b', 123]))->toBe(['a', 'b', ''])
        ->and(UserPreferenceSchema::normalize('ui.theme', 'dark'))->toBe('dark')
        ->and(UserPreferenceSchema::normalize('clave.desconocida', 5))->toBe(5)
        ->and(UserPreferenceSchema::normalize('ui.text_scale', 'abc'))->toBe('abc')
        ->and(UserPreferenceSchema::normalize('printer.model', 123))->toBe(123)
        ->and(UserPreferenceSchema::normalize('ui.home_widgets', 'no-array'))->toBe('no-array');
});
