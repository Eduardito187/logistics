<?php

declare(strict_types=1);

use App\Http\Support\AppClientConfig;

/**
 * Config server-driven de la app (versiones mínimas, feature flags, mapas, soporte, polling). Lee
 * config('app_client.*') de forma tolerante.
 */
function appClientConfig(): AppClientConfig
{
    return app(AppClientConfig::class);
}

it('normaliza la plataforma a android/ios o null', function (): void {
    expect(AppClientConfig::normalizePlatform('android'))->toBe('android')
        ->and(AppClientConfig::normalizePlatform('IOS'))->toBe('ios')
        ->and(AppClientConfig::normalizePlatform('windows-phone'))->toBeNull()
        ->and(AppClientConfig::normalizePlatform(null))->toBeNull()
        ->and(AppClientConfig::normalizePlatform(123))->toBeNull();
});

it('featureFlags descarta config no-array y filtra claves/valores inválidos', function (): void {
    config()->set('app_client.feature_flags', 'no-es-array');
    expect(appClientConfig()->featureFlags())->toBe([]);

    config()->set('app_client.feature_flags', [
        'pod_signature' => true,
        'otra' => 'false',
        '' => true,          // clave vacía: descartada
        'basura' => 'xyz',   // valor no booleano: descartado
    ]);

    $flags = appClientConfig()->featureFlags();
    expect($flags)->toHaveKey('pod_signature')
        ->and($flags['pod_signature'])->toBeTrue()
        ->and($flags)->toHaveKey('otra')
        ->and($flags['otra'])->toBeFalse()
        ->and($flags)->not->toHaveKey('')
        ->and($flags)->not->toHaveKey('basura');
});

it('expone versiones, mapas, soporte, polling y campos como arrays', function (): void {
    $c = appClientConfig();

    expect($c->minVersions())->toBeArray()
        ->and($c->map())->toBeArray()
        ->and($c->support())->toBeArray()
        ->and($c->polling())->toBeArray()
        ->and($c->field())->toBeArray()
        ->and($c->enforceMinVersion())->toBeBool();

    // Consultas por plataforma (pueden ser null si no hay config): no deben lanzar.
    $c->minVersion('android');
    $c->latestVersion('ios');
    $c->storeUrl('android');
    $c->minVersion(null);

    expect(true)->toBeTrue();
});
