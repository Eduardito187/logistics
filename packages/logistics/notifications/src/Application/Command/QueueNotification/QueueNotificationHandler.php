<?php

declare(strict_types=1);

namespace Logistics\Notifications\Application\Command\QueueNotification;

use Logistics\Notifications\Application\Contract\NotificationFeedSignal;
use Logistics\Notifications\Application\Contract\NotificationRulesProvider;
use Logistics\Notifications\Application\Service\ChannelPreferences;
use Logistics\Notifications\Domain\Contract\NotificationRepository;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Domain\ValueObject\Recipient;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Encola una notificación: resuelve la política de cascada desde las reglas del tipo de mensaje, arma
 * el agregado, lo persiste y libera los eventos de dominio.
 *
 * Deja el id de la última notificación encolada en lastNotificationId().
 *
 * @implements CommandHandler<QueueNotification>
 */
final class QueueNotificationHandler implements CommandHandler
{
    private ?NotificationId $lastNotificationId = null;

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly NotificationRulesProvider $rules,
        private readonly RecordDomainEvents $recordEvents,
        private readonly NotificationFeedSignal $feedSignal,
        private readonly ChannelPreferences $preferences,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof QueueNotification) {
            throw NotificationsException::because('QueueNotificationHandler solo maneja QueueNotification');
        }

        $messageType = MessageType::fromLoose($command->messageType);

        // Valida los contactos de respaldo al encolar (el canal primario va por topic FCM del envío).
        $recipient = Recipient::of($command->shipmentId, $command->email, $command->phone, $command->telegramChatId);

        // Política del tipo de mensaje, podada por las preferencias de canal del cliente (I4). Sin
        // customerKey o sin preferencias, queda igual que la resuelta por las reglas (transparente).
        $policy = $this->preferences->apply(
            $this->rules->policyFor($messageType),
            $command->customerKey,
        );

        $notification = Notification::queue(
            $this->notifications->nextIdentity(),
            $recipient->shipmentId,
            $messageType,
            $policy,
            $recipient->email,
            $recipient->phone,
            $recipient->telegramChatId,
        );

        $this->notifications->save($notification);
        $this->lastNotificationId = $notification->id();

        $this->recordEvents->record($notification->releaseEvents(), 'notifications.notification');

        // Señal de tiempo real: hay una notificación nueva en el log (se emite tras el commit, por la cola).
        $this->feedSignal->feedChanged();
    }

    /**
     * Id de la notificación encolada tras el último handle().
     */
    public function lastNotificationId(): NotificationId
    {
        if ($this->lastNotificationId === null) {
            throw NotificationsException::because('todavía no se encoló ninguna notificación en este handler');
        }

        return $this->lastNotificationId;
    }
}
