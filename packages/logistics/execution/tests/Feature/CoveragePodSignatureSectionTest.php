<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Logistics\Execution\Domain\Contract\SignaturePolicy;
use Logistics\Execution\Infrastructure\Settings\SettingsSignaturePolicy;
use Logistics\Execution\Presentation\Filament\Configuration\PodSignatureSection;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Cobertura de la sección de configuración «Proof of delivery» del admin ({@see PodSignatureSection}): el
 * switch global de firma en la prueba de entrega. Verifica sus metadatos (slug/tab/orden/label), el acceso
 * por rol, el armado de sus componentes Filament y el viaje estado→guardado contra la configuración
 * versionada. No caza bugs: ejercita el código real de la sección contra el stack completo (logistics_test).
 */
beforeEach(function (): void {
    // nada
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('expone los metadatos estables de la sección de configuración', function (): void {
    expect(PodSignatureSection::slug())->toBe('execution-pod-signature')
        ->and(PodSignatureSection::tab())->toBe('Delivery')
        ->and(PodSignatureSection::tabSort())->toBe(30)
        ->and(PodSignatureSection::label())->toBe('Proof of delivery')
        ->and(PodSignatureSection::sort())->toBe(10);
});

it('solo deja acceder a un administrador', function (): void {
    expect(PodSignatureSection::canAccess())->toBeFalse();

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);

    expect(PodSignatureSection::canAccess())->toBeTrue();
});

it('arma sus componentes Filament (el fieldset de firma digital)', function (): void {
    $components = (new PodSignatureSection)->components();

    expect($components)->toBeArray()
        ->and($components)->not->toBeEmpty();
});

it('precarga el estado con la firma deshabilitada por defecto', function (): void {
    expect((new PodSignatureSection)->state())->toBe(['required' => false]);
});

it('guarda la exigencia de firma y la relee desde la configuración versionada', function (): void {
    $section = new PodSignatureSection;

    $section->save(['required' => true]);

    // La política resuelve el valor vigente recién publicado (effectiveFrom = ahora).
    expect(app(SignaturePolicy::class)->signatureRequired())->toBeTrue()
        ->and($section->state())->toBe(['required' => true]);

    // Y al apagarlo vuelve a la prueba por foto.
    $section->save(['required' => false]);

    expect((new SettingsSignaturePolicy(app(QueryBus::class)))->signatureRequired())
        ->toBeFalse();
});
