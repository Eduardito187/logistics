<?php

declare(strict_types=1);

namespace Logistics\Notifications\Domain\ValueObject;

use Logistics\Notifications\Domain\Exception\NotificationsException;

/**
 * Destinatario de una notificación. El canal primario (push FCM) va por el topic del envío, sin datos
 * de contacto; email, SMS y Telegram son respaldos y necesitan, respectivamente, un email, un teléfono
 * (SMS) o un chat id de Telegram.
 *
 * La plataforma no guarda tokens de la app de clientes (ADR 006): el destinatario se identifica por el
 * envío, y los contactos de respaldo son opcionales.
 */
final readonly class Recipient
{
    private function __construct(
        public string $shipmentId,
        public ?string $email,
        public ?string $phone,
        public ?string $telegramChatId,
    ) {}

    public static function of(
        string $shipmentId,
        ?string $email = null,
        ?string $phone = null,
        ?string $telegramChatId = null,
    ): self {
        $trimmedShipment = trim($shipmentId);
        if ($trimmedShipment === '') {
            throw NotificationsException::because('el destinatario necesita un id de envío');
        }

        $trimmedEmail = $email !== null ? trim($email) : null;
        if ($trimmedEmail === '') {
            $trimmedEmail = null;
        }
        if ($trimmedEmail !== null && !str_contains($trimmedEmail, '@')) {
            throw NotificationsException::because('el email de respaldo no es válido');
        }

        $trimmedPhone = $phone !== null ? trim($phone) : null;
        if ($trimmedPhone === '') {
            $trimmedPhone = null;
        }

        $trimmedChatId = $telegramChatId !== null ? trim($telegramChatId) : null;
        if ($trimmedChatId === '') {
            $trimmedChatId = null;
        }

        return new self($trimmedShipment, $trimmedEmail, $trimmedPhone, $trimmedChatId);
    }

    /**
     * Topic del envío de este destinatario (canal primario push FCM). El valor (`shipment_<id>`) es el
     * nombre de topic al que se publica en Firebase Cloud Messaging.
     */
    public function fcmTopic(): FcmTopic
    {
        return FcmTopic::forShipment($this->shipmentId);
    }

    /**
     * Indica si el destinatario tiene contacto para el canal dado. El push (FCM) va por topic y no
     * requiere contacto; email, SMS, Telegram y WhatsApp sí (WhatsApp usa el teléfono del cliente).
     */
    public function canReceiveVia(Channel $channel): bool
    {
        return match ($channel) {
            Channel::Fcm => true,
            Channel::Email => $this->email !== null,
            Channel::Sms, Channel::Whatsapp => $this->phone !== null,
            Channel::Telegram => $this->telegramChatId !== null,
        };
    }
}
