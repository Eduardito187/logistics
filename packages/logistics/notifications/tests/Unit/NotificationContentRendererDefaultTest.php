<?php

declare(strict_types=1);

use Logistics\Notifications\Domain\Contract\MessageTemplateRepository;
use Logistics\Notifications\Domain\Contract\NotificationVariableProvider;
use Logistics\Notifications\Domain\Model\MessageTemplate;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\CascadePolicy;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Notifications\Domain\ValueObject\MessageTemplateId;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Infrastructure\Channel\NotificationContentRenderer;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Texto por defecto del renderizador (sin plantilla cargada) para el tipo de coordinación de llegada
 * (OLA 2 — 2.2). Unit puro: dobles en memoria, sin DB ni contenedor.
 */

/**
 * Repositorio de plantillas que nunca encuentra una (fuerza el camino de defaultFor).
 */
function rendererNoTemplates(): MessageTemplateRepository
{
    return new class implements MessageTemplateRepository
    {
        public function nextIdentity(): MessageTemplateId
        {
            return MessageTemplateId::generate();
        }

        public function save(MessageTemplate $template): void {}

        public function findById(MessageTemplateId $id): ?MessageTemplate
        {
            return null;
        }

        public function findFor(MessageType $messageType, Channel $channel, string $locale): ?MessageTemplate
        {
            return null;
        }

        public function all(): array
        {
            return [];
        }
    };
}

/**
 * Proveedor de variables vacío (defaultFor no interpola, así que no hace falta resolver nada).
 */
function rendererNoVariables(): NotificationVariableProvider
{
    return new class implements NotificationVariableProvider
    {
        public function variablesFor(string $shipmentId, MessageType $messageType): array
        {
            return [];
        }
    };
}

it('falls back to the Spanish coordination default when no template is loaded', function (): void {
    $renderer = new NotificationContentRenderer(rendererNoTemplates(), rendererNoVariables(), 'es');

    $notification = Notification::queue(
        NotificationId::generate(),
        Uuid::generate()->value,
        MessageType::ArrivedAtCityCoordination,
        CascadePolicy::of([Channel::Email]),
        'cliente@dismac.test',
        null,
        null,
    );

    $rendered = $renderer->render($notification, Channel::Email);

    expect($rendered->subject)->toBe('Tu pedido llegó a tu ciudad')
        ->and($rendered->body)->toContain('coordinar la entrega')
        // El texto por defecto es estático: no deja marcadores sin resolver.
        ->and($rendered->body)->not->toContain('{{');
});
