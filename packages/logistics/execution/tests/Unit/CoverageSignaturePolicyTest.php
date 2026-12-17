<?php

declare(strict_types=1);

use Logistics\Execution\Infrastructure\Settings\SettingsSignaturePolicy;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Cobertura de la política de firma resuelta desde la configuración versionada (SettingsSignaturePolicy).
 * Dominio de infraestructura puro: se le inyecta un QueryBus de prueba, sin BD ni Laravel. No caza bugs:
 * ejercita la lectura tolerante del flag `required` y el respaldo seguro (firma deshabilitada) ante
 * cualquier forma de valor o fallo del bus.
 */

/**
 * QueryBus de prueba que devuelve un valor fijo (o lanza) para toda consulta. Verifica, de paso, que la
 * política pregunta por la clave de configuración esperada.
 */
function coverageSignatureBus(mixed $value, bool $throws = false): QueryBus
{
    return new class($value, $throws) implements QueryBus
    {
        public ?string $askedKey = null;

        public function __construct(private mixed $value, private bool $throws) {}

        public function ask(Query $query): mixed
        {
            if ($query instanceof GetSettingQuery) {
                $this->askedKey = $query->key;
            }

            if ($this->throws) {
                throw new RuntimeException('settings caído');
            }

            return $this->value;
        }
    };
}

it('exige firma cuando el flag required de la configuración es verdadero', function (): void {
    $bus = coverageSignatureBus(['required' => true]);

    $policy = new SettingsSignaturePolicy($bus);

    expect($policy->signatureRequired())->toBeTrue()
        ->and($bus->askedKey)->toBe(SettingsSignaturePolicy::SETTING_KEY);
});

it('no exige firma cuando el flag required es falso', function (): void {
    expect((new SettingsSignaturePolicy(coverageSignatureBus(['required' => false])))->signatureRequired())
        ->toBeFalse();
});

it('no exige firma cuando el valor no trae el flag required', function (): void {
    expect((new SettingsSignaturePolicy(coverageSignatureBus([])))->signatureRequired())->toBeFalse();
});

it('respalda a firma deshabilitada cuando la configuración no es un arreglo', function (): void {
    expect((new SettingsSignaturePolicy(coverageSignatureBus(null)))->signatureRequired())->toBeFalse()
        ->and((new SettingsSignaturePolicy(coverageSignatureBus('nope')))->signatureRequired())->toBeFalse();
});

it('respalda a firma deshabilitada cuando el bus de consultas lanza', function (): void {
    expect((new SettingsSignaturePolicy(coverageSignatureBus(null, throws: true)))->signatureRequired())
        ->toBeFalse();
});
