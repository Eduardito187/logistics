<?php

declare(strict_types=1);

namespace Logistics\Labels\Infrastructure\Providers;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\ServiceProvider;
use Logistics\Labels\Application\Command\EmitOrderLabels\EmitOrderLabels;
use Logistics\Labels\Application\Command\EmitOrderLabels\EmitOrderLabelsHandler;
use Logistics\Labels\Application\Command\EmitShipmentLabels\EmitShipmentLabels;
use Logistics\Labels\Application\Command\EmitShipmentLabels\EmitShipmentLabelsHandler;
use Logistics\Labels\Application\Command\PreEmitOrderLabels\PreEmitOrderLabels;
use Logistics\Labels\Application\Command\PreEmitOrderLabels\PreEmitOrderLabelsHandler;
use Logistics\Labels\Application\Command\RegisterPrinter\RegisterPrinter;
use Logistics\Labels\Application\Command\RegisterPrinter\RegisterPrinterHandler;
use Logistics\Labels\Application\Command\RemovePrinter\RemovePrinter;
use Logistics\Labels\Application\Command\RemovePrinter\RemovePrinterHandler;
use Logistics\Labels\Application\Command\UpdatePrinter\UpdatePrinter;
use Logistics\Labels\Application\Command\UpdatePrinter\UpdatePrinterHandler;
use Logistics\Labels\Application\Contract\DispatchAuthorizationReader;
use Logistics\Labels\Application\Contract\DispatchLinesReader;
use Logistics\Labels\Application\Contract\LabelEnricher;
use Logistics\Labels\Application\Contract\LabelUnitResolver;
use Logistics\Labels\Application\Contract\MissingLabelOrdersReader;
use Logistics\Labels\Application\Contract\OrderLabelEmissionPlanReader;
use Logistics\Labels\Application\Contract\OrderLabelIdsReader;
use Logistics\Labels\Application\Contract\OriginResolver;
use Logistics\Labels\Application\Contract\PrinterReader;
use Logistics\Labels\Application\Contract\ProductMeasuresReader;
use Logistics\Labels\Application\Query\GetDispatchLines\GetDispatchLines;
use Logistics\Labels\Application\Query\GetDispatchLines\GetDispatchLinesHandler;
use Logistics\Labels\Application\Query\GetOrderLabelIds\GetOrderLabelIds;
use Logistics\Labels\Application\Query\GetOrderLabelIds\GetOrderLabelIdsHandler;
use Logistics\Labels\Application\Query\GetPublicKeysBundle\GetPublicKeysBundle;
use Logistics\Labels\Application\Query\GetPublicKeysBundle\GetPublicKeysBundleHandler;
use Logistics\Labels\Application\Query\GetShipmentLabels\GetShipmentLabels;
use Logistics\Labels\Application\Query\GetShipmentLabels\GetShipmentLabelsHandler;
use Logistics\Labels\Application\Query\ListAvailablePrinters\ListAvailablePrinters;
use Logistics\Labels\Application\Query\ListAvailablePrinters\ListAvailablePrintersHandler;
use Logistics\Labels\Application\Query\ResolveLabelUnit\ResolveLabelUnit;
use Logistics\Labels\Application\Query\ResolveLabelUnit\ResolveLabelUnitHandler;
use Logistics\Labels\Domain\Contract\EmittedLabelRepository;
use Logistics\Labels\Domain\Contract\LabelRenderer;
use Logistics\Labels\Domain\Contract\LabelSigner;
use Logistics\Labels\Domain\Contract\LabelSizePolicyProvider;
use Logistics\Labels\Domain\Contract\LabelSymbologyProvider;
use Logistics\Labels\Domain\Contract\LabelVerifier;
use Logistics\Labels\Domain\Contract\PrinterRepository;
use Logistics\Labels\Domain\Contract\PublicKeyDirectory;
use Logistics\Labels\Infrastructure\Catalog\EloquentProductMeasuresReader;
use Logistics\Labels\Infrastructure\Crypto\ConfigPublicKeyDirectory;
use Logistics\Labels\Infrastructure\Crypto\OpenLabelSigner;
use Logistics\Labels\Infrastructure\Crypto\SigningKeyRegistry;
use Logistics\Labels\Infrastructure\Crypto\SodiumLabelSigner;
use Logistics\Labels\Infrastructure\Crypto\SodiumLabelVerifier;
use Logistics\Labels\Infrastructure\Persistence\Eloquent\EloquentEmittedLabelRepository;
use Logistics\Labels\Infrastructure\Persistence\Eloquent\EloquentPrinterRepository;
use Logistics\Labels\Infrastructure\ReadModel\DbDispatchAuthorizationReader;
use Logistics\Labels\Infrastructure\ReadModel\DbMissingLabelOrdersReader;
use Logistics\Labels\Infrastructure\ReadModel\DbOrderLabelIdsReader;
use Logistics\Labels\Infrastructure\ReadModel\EloquentDispatchLinesReader;
use Logistics\Labels\Infrastructure\ReadModel\EloquentLabelEnricher;
use Logistics\Labels\Infrastructure\ReadModel\EloquentLabelUnitResolver;
use Logistics\Labels\Infrastructure\ReadModel\EloquentOriginResolver;
use Logistics\Labels\Infrastructure\ReadModel\EloquentPrinterReader;
use Logistics\Labels\Infrastructure\Settings\SettingsLabelSizePolicyProvider;
use Logistics\Labels\Infrastructure\Settings\SettingsLabelSymbologyProvider;
use Logistics\Labels\Infrastructure\Zpl\ZplLabelRenderer;
use Logistics\Labels\Presentation\Console\EmitMissingLabelsCommand;
use Logistics\Labels\Presentation\Console\ExportPublicKeysCommand;
use Logistics\Labels\Presentation\Console\GenerateSigningKeyCommand;
use Logistics\Labels\Presentation\Filament\Configuration\LabelFormatSection;
use Logistics\Labels\Presentation\Filament\Configuration\LabelSizeSection;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationRegistry;
use Logistics\Shared\Application\HandlerRegistry;
use RuntimeException;

/**
 * Registro del bounded context Etiquetas QR firmadas.
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover)
 * para que el orden de registro lo controle siempre el proyecto.
 */
final class LabelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../../config/logistics-labels.php', 'logistics-labels');

        // Registro append-only de públicas por key_id (memoria de integridad; tolerante si falta la tabla).
        $this->app->singleton(SigningKeyRegistry::class, function ($app): SigningKeyRegistry {
            return new SigningKeyRegistry($app->make(ConnectionInterface::class));
        });

        // Lazy: sin LABELS_SIGNING_KEY la app arranca igual; falla recién quien intente firmar,
        // con un mensaje que dice exactamente qué falta.
        $this->app->singleton(SodiumLabelSigner::class, function ($app): SodiumLabelSigner {
            /** @var Repository $config */
            $config = $app->make(Repository::class);
            $encoded = $config->get('logistics-labels.signing_key');
            if (!is_string($encoded) || $encoded === '') {
                throw new RuntimeException(
                    'LABELS_SIGNING_KEY is not configured. Generate one with: php artisan logistics:labels:keygen',
                );
            }
            $secret = base64_decode($encoded, true);
            if ($secret === false) {
                throw new RuntimeException('LABELS_SIGNING_KEY is not valid base64.');
            }

            $activeId = (int) $config->get('logistics-labels.active_key_id', 1);
            $signer = new SodiumLabelSigner($activeId, $secret);

            // Guardia anti-pisada (invariante append-only): si este key_id YA firmó con otra pública, NO se
            // firma con la nueva bajo el id viejo (rompería la verificación de lo ya emitido). Hay que
            // asignarle un key_id NUEVO. Si no hay colisión, se registra (append-only, idempotente) para que
            // su pública se sirva siempre por ese id. Resolver el firmante = intención de firmar.
            $registry = $app->make(SigningKeyRegistry::class);
            $publicKey = base64_encode($signer->publicKey());
            if ($registry->conflicts($activeId, $publicKey)) {
                throw new RuntimeException(
                    "LABELS_SIGNING_KEY changed for key_id {$activeId}: a different public key already signed labels ".
                    'with that id. Assign a NEW LABELS_ACTIVE_KEY_ID instead of reusing it, so already-issued '.
                    'labels keep verifying.',
                );
            }
            $registry->register($activeId, $publicKey);

            return $signer;
        });

        // Firmante efectivo: ABIERTO (sin clave) o firmado (Sodium). Modo abierto cuando LABELS_OPEN=true o
        // cuando NO hay LABELS_SIGNING_KEY: la etiqueta es un JSON abierto y su autenticidad la da el registro
        // (label_id rastreado), no una firma. Así una etiqueta impresa NUNCA se descarta por un problema de
        // clave, y generar/validar funciona sin claves (decisión del dueño). Con clave y LABELS_OPEN=false se
        // firma con Sodium como antes.
        $this->app->bind(LabelSigner::class, function ($app): LabelSigner {
            /** @var Repository $config */
            $config = $app->make(Repository::class);
            $key = $config->get('logistics-labels.signing_key');
            $open = (bool) $config->get('logistics-labels.open', false) || !is_string($key) || $key === '';

            return $open
                ? $app->make(OpenLabelSigner::class)
                : $app->make(SodiumLabelSigner::class);
        });

        // El verificador valida contra EXACTAMENTE lo que publica el directorio (registro append-only +
        // anteriores de config + activa), así una etiqueta válida nunca se rechaza. No resuelve el firmante
        // (no dispara la guardia ni escribe): es solo lectura de las públicas.
        $this->app->singleton(LabelVerifier::class, function ($app): LabelVerifier {
            $bundle = $app->make(PublicKeyDirectory::class)->bundle();
            $keys = [];
            foreach ($bundle as $id => $publicKeys) {
                foreach ($publicKeys as $base64) {
                    $bytes = base64_decode($base64, true);
                    if ($bytes !== false) {
                        $keys[$id][] = $bytes;
                    }
                }
            }

            return new SodiumLabelVerifier($keys);
        });

        // Renderizado ZPL para Zebra y persistencia de etiquetas emitidas.
        $this->app->bind(LabelRenderer::class, ZplLabelRenderer::class);
        $this->app->bind(EmittedLabelRepository::class, EloquentEmittedLabelRepository::class);
        // Enriquecimiento cross-context de etiquetas (producto/origen/destino humanos) en lectura.
        $this->app->bind(LabelEnricher::class, EloquentLabelEnricher::class);
        // Autorización de despacho: plan publicado O asignación directa del camión (entrega/parada en ruta).
        $this->app->bind(DispatchAuthorizationReader::class, DbDispatchAuthorizationReader::class);
        $this->app->bind(MissingLabelOrdersReader::class, DbMissingLabelOrdersReader::class);
        // Etiquetas emitidas de un pedido (sus label_id) para la auditoría del ciclo de vida al reasignar
        // camión (ejecución): lectura SQL de solo lectura, sin acoplar esa Presentation a `labels_emitted`.
        $this->app->bind(OrderLabelIdsReader::class, DbOrderLabelIdsReader::class);
        $this->app->bind(DispatchLinesReader::class, EloquentDispatchLinesReader::class);
        // Plan de emisión por orden (body vacío) y resolución del CD de origen del QR.
        $this->app->bind(OrderLabelEmissionPlanReader::class, EloquentDispatchLinesReader::class);
        $this->app->bind(OriginResolver::class, EloquentOriginResolver::class);
        $this->app->bind(LabelUnitResolver::class, EloquentLabelUnitResolver::class);

        // Simbología de la etiqueta (QR / Code128 / ambos): regla versionada en settings, con caída a la
        // config del package. El contenedor autoinyecta el QueryBus y el repositorio de config.
        $this->app->bind(LabelSymbologyProvider::class, SettingsLabelSymbologyProvider::class);

        // Política de TAMAÑO de etiqueta (perfil por defecto, reglas por SKU, umbrales de medidas): regla
        // versionada en settings con caída a la config del package (roadmap 03 — Etiquetas Lite/chicas).
        $this->app->bind(LabelSizePolicyProvider::class, SettingsLabelSizePolicyProvider::class);

        // Medidas del producto para elegir el tamaño: lectura SOLO-LECTURA y tolerante de las tablas del
        // catálogo (commerce). Si catalog no está desplegado, devuelve null y se degrada a Standard.
        $this->app->bind(ProductMeasuresReader::class, EloquentProductMeasuresReader::class);

        // Directorio de claves públicas para distribuir el bundle de verificación offline a la app.
        $this->app->bind(PublicKeyDirectory::class, ConfigPublicKeyDirectory::class);

        // Registro central de impresoras de red por sede (escritura por agregado, lectura por ReadModel SQL).
        $this->app->bind(PrinterRepository::class, EloquentPrinterRepository::class);
        $this->app->bind(PrinterReader::class, EloquentPrinterReader::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        // Los handlers se registran contra el HandlerRegistry singleton del núcleo compartido.
        // El bus los resuelve del contenedor, así reciben sus dependencias inyectadas.
        $registry = $this->app->make(HandlerRegistry::class);
        $registry->register(EmitShipmentLabels::class, EmitShipmentLabelsHandler::class);
        $registry->register(EmitOrderLabels::class, EmitOrderLabelsHandler::class);
        $registry->register(PreEmitOrderLabels::class, PreEmitOrderLabelsHandler::class);
        $registry->register(GetShipmentLabels::class, GetShipmentLabelsHandler::class);
        $registry->register(GetDispatchLines::class, GetDispatchLinesHandler::class);
        $registry->register(GetOrderLabelIds::class, GetOrderLabelIdsHandler::class);
        $registry->register(ResolveLabelUnit::class, ResolveLabelUnitHandler::class);
        $registry->register(GetPublicKeysBundle::class, GetPublicKeysBundleHandler::class);
        $registry->register(RegisterPrinter::class, RegisterPrinterHandler::class);
        $registry->register(UpdatePrinter::class, UpdatePrinterHandler::class);
        $registry->register(RemovePrinter::class, RemovePrinterHandler::class);
        $registry->register(ListAvailablePrinters::class, ListAvailablePrintersHandler::class);

        // Secciones de la pantalla «Configuración» (estilo Magento): formato (simbología) y tamaño de la etiqueta.
        $configuration = $this->app->make(ConfigurationRegistry::class);
        $configuration->register(LabelFormatSection::class);
        $configuration->register(LabelSizeSection::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateSigningKeyCommand::class,
                ExportPublicKeysCommand::class,
                EmitMissingLabelsCommand::class,
            ]);
        }
    }
}
