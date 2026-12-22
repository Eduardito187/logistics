<?php

declare(strict_types=1);

namespace Logistics\Service\Infrastructure\Providers;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\ServiceProvider;
use Logistics\Service\Application\Command\AssignTechnician\AssignTechnician;
use Logistics\Service\Application\Command\AssignTechnician\AssignTechnicianHandler;
use Logistics\Service\Application\Command\CancelServiceOrder\CancelServiceOrder;
use Logistics\Service\Application\Command\CancelServiceOrder\CancelServiceOrderHandler;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrder;
use Logistics\Service\Application\Command\CreateServiceOrder\CreateServiceOrderHandler;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSite;
use Logistics\Service\Application\Command\MarkServiceOnSite\MarkServiceOnSiteHandler;
use Logistics\Service\Application\Command\RescheduleServiceOrder\RescheduleServiceOrder;
use Logistics\Service\Application\Command\RescheduleServiceOrder\RescheduleServiceOrderHandler;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrder;
use Logistics\Service\Application\Command\ResolveServiceOrder\ResolveServiceOrderHandler;
use Logistics\Service\Application\Contract\ServicePhotoStorage;
use Logistics\Service\Application\Query\GetServiceOrder\GetServiceOrder;
use Logistics\Service\Application\Query\GetServiceOrder\GetServiceOrderHandler;
use Logistics\Service\Application\Query\ListServiceOrders\ListServiceOrders;
use Logistics\Service\Application\Query\ListServiceOrders\ListServiceOrdersHandler;
use Logistics\Service\Domain\Contract\ServiceOrderRepository;
use Logistics\Service\Infrastructure\Persistence\Eloquent\Repository\EloquentServiceOrderRepository;
use Logistics\Service\Infrastructure\Storage\FilesystemServicePhotoStorage;
use Logistics\Shared\Application\HandlerRegistry;

/**
 * Registro del bounded context Service (servicio técnico amplio, OLA 5.1, R9/D5).
 *
 * Se registra explícitamente en bootstrap/providers.php (el package está en dont-discover) para que el
 * orden de registro lo controle siempre el proyecto. Bindea el repositorio, registra los pares
 * mensaje → handler en el bus CQRS compartido y carga sus migraciones.
 */
final class ServiceServiceProvider extends ServiceProvider
{
    /**
     * Pares mensaje → handler que este contexto aporta al bus CQRS compartido.
     *
     * @var array<class-string, class-string>
     */
    private const HANDLERS = [
        CreateServiceOrder::class => CreateServiceOrderHandler::class,
        AssignTechnician::class => AssignTechnicianHandler::class,
        MarkServiceOnSite::class => MarkServiceOnSiteHandler::class,
        ResolveServiceOrder::class => ResolveServiceOrderHandler::class,
        RescheduleServiceOrder::class => RescheduleServiceOrderHandler::class,
        CancelServiceOrder::class => CancelServiceOrderHandler::class,
        GetServiceOrder::class => GetServiceOrderHandler::class,
        ListServiceOrders::class => ListServiceOrdersHandler::class,
    ];

    public function register(): void
    {
        $this->app->bind(ServiceOrderRepository::class, EloquentServiceOrderRepository::class);

        // Almacenamiento de fotos de órdenes de servicio: disco configurable (por defecto `public`, que siempre
        // existe y da URL viewable en cualquier entorno) y reintentos para la red inestable del terreno.
        $this->app->singleton(ServicePhotoStorage::class, function ($app): FilesystemServicePhotoStorage {
            /** @var ConfigRepository $config */
            $config = $app->make(ConfigRepository::class);
            $disk = $config->get('logistics-service.photo_disk', 'public');
            $attempts = (int) $config->get('logistics-service.photo_upload_attempts', 3);

            return new FilesystemServicePhotoStorage(is_string($disk) && $disk !== '' ? $disk : 'public', $attempts);
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../../database/migrations');

        $registry = $this->app->make(HandlerRegistry::class);
        foreach (self::HANDLERS as $message => $handler) {
            $registry->register($message, $handler);
        }
    }
}
