<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Configuration;

use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Logistics\Execution\Domain\Contract\SignaturePolicy;
use Logistics\Execution\Infrastructure\Settings\SettingsSignaturePolicy;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationSection;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;

/**
 * Switch global de firma en la prueba de entrega. Cuando está desactivado (default), la foto de la
 * mercadería y la confirmación QR/texto son la prueba suficiente. Cuando se activa, la app exige al
 * chofer recoger la firma del cliente en un pad digital.
 */
final class PodSignatureSection extends ConfigurationSection
{
    use ResolvesUserRoles;

    public static function slug(): string
    {
        return 'execution-pod-signature';
    }

    public static function tab(): string
    {
        return 'Delivery';
    }

    public static function tabSort(): int
    {
        return 30;
    }

    public static function label(): string
    {
        return 'Proof of delivery';
    }

    public static function sort(): int
    {
        return 10;
    }

    public static function canAccess(): bool
    {
        return self::authUserHasAnyRoleValue('admin');
    }

    public function components(): array
    {
        return [
            Section::make(__('Digital signature'))
                ->collapsible()
                ->schema([
                    Toggle::make('required')
                        ->label(self::scoped('Require customer signature'))
                        ->helperText(__('When enabled, the driver app requires a digital signature from the customer to complete the delivery. When disabled, photos and QR/text confirmation are sufficient proof.'))
                        ->default(false),
                ]),
        ];
    }

    public function state(): array
    {
        return ['required' => app(SignaturePolicy::class)->signatureRequired()];
    }

    public function save(array $data): void
    {
        $this->publish(SettingsSignaturePolicy::SETTING_KEY, ['required' => self::bool($data, 'required')]);
    }
}
