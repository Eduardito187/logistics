<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\Settings;

use Logistics\Execution\Domain\Contract\SignaturePolicy;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Resuelve la política de firma desde la configuración versionada (contexto settings).
 * Respaldo: por defecto la firma está DESHABILITADA (la foto es la prueba).
 */
final readonly class SettingsSignaturePolicy implements SignaturePolicy
{
    public const SETTING_KEY = 'execution.pod_signature_required';

    public function __construct(
        private QueryBus $queryBus,
    ) {}

    public function signatureRequired(): bool
    {
        try {
            /** @var mixed $value */
            $value = $this->queryBus->ask(new GetSettingQuery(self::SETTING_KEY));
        } catch (Throwable) {
            return false;
        }

        if (!is_array($value)) {
            return false;
        }

        return (bool) ($value['required'] ?? false);
    }
}
