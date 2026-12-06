<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Channel;

use Illuminate\Support\Facades\Http;
use Logistics\Notifications\Domain\Contract\ChannelSender;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Notifications\Domain\ValueObject\RenderedMessage;

/**
 * Canal WhatsApp: un canal más de la mensajería del cliente (OLA V / F8a). No entra en la cascada por
 * defecto; es opcional y se activa por regla en el admin.
 *
 * El proveedor es **pluggable** y se elige en runtime según qué credenciales vengan en config, al
 * estilo del gateway SMS (`SmsChannelSender`):
 *   - **Cloud API (Meta/WhatsApp Business)**: si hay `phone_number_id` (y token), habla con la Graph API
 *     en `{base_url}/{phone_number_id}/messages` con Bearer token y el payload oficial
 *     (`messaging_product: whatsapp`, `type: text`). Default de `base_url`: la Graph API pública.
 *   - **Self-host** (WAHA / whatsapp-web.js / API Business on-premise): si NO hay `phone_number_id` pero
 *     sí `url`, hace POST a esa URL con un payload genérico (`to` + `message`) y Basic auth
 *     (usuario/clave) o Bearer token según lo que venga; sin auth si el gateway está en red cerrada.
 *
 * Corre en el relay del outbox (envío asíncrono, idempotente); necesita el teléfono del cliente del
 * envío. Sin credenciales queda "no configurado" y NO rompe el boot: solo lanza al intentar enviar
 * (como los demás canales), para que el relay reintente/escale.
 *
 * @param array{base_url: ?string, token: ?string, phone_number_id: ?string, url: ?string, username: ?string, password: ?string, timeout: int} $config
 */
final readonly class WhatsAppChannelSender implements ChannelSender
{
    /** Versión de la Graph API por defecto cuando se usa el Cloud API y no se configuró `base_url`. */
    private const DEFAULT_CLOUD_BASE_URL = 'https://graph.facebook.com/v21.0';

    /**
     * @param array{base_url: ?string, token: ?string, phone_number_id: ?string, url: ?string, username: ?string, password: ?string, timeout: int} $config
     */
    public function __construct(
        private array $config,
    ) {}

    public function send(Notification $notification, Channel $channel, RenderedMessage $message): void
    {
        $phone = $notification->phone();
        if ($phone === null) {
            throw NotificationsException::because('no hay teléfono del cliente para enviar por WhatsApp');
        }

        $phoneNumberId = $this->config['phone_number_id'] ?? null;
        if ($phoneNumberId !== null && trim($phoneNumberId) !== '') {
            $this->sendViaCloudApi(trim($phoneNumberId), $phone, $message);

            return;
        }

        $url = $this->config['url'] ?? null;
        if ($url !== null && trim($url) !== '') {
            $this->sendViaSelfHost(trim($url), $phone, $message);

            return;
        }

        throw NotificationsException::because('el canal WhatsApp no está configurado (falta WHATSAPP_PHONE_NUMBER_ID del Cloud API o WHATSAPP_GATEWAY_URL del self-host)');
    }

    /**
     * Envía por el Cloud API (Meta): POST a `{base_url}/{phone_number_id}/messages` con Bearer token y el
     * payload oficial de mensaje de texto.
     */
    private function sendViaCloudApi(string $phoneNumberId, string $phone, RenderedMessage $message): void
    {
        $token = $this->config['token'] ?? null;
        if ($token === null || trim($token) === '') {
            throw NotificationsException::because('el canal WhatsApp (Cloud API) no está configurado (falta WHATSAPP_TOKEN)');
        }

        $baseUrl = $this->config['base_url'] ?? null;
        $baseUrl = is_string($baseUrl) && trim($baseUrl) !== '' ? rtrim(trim($baseUrl), '/') : self::DEFAULT_CLOUD_BASE_URL;
        $endpoint = "{$baseUrl}/{$phoneNumberId}/messages";

        $response = Http::withToken($token)
            ->timeout($this->config['timeout'])
            // B-2: tope del handshake de conexión, separado del timeout total.
            ->connectTimeout(3)
            ->post($endpoint, [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'text',
                'text' => ['body' => $message->body],
            ]);

        if ($response->failed()) {
            throw NotificationsException::because(
                "el Cloud API de WhatsApp rechazó el envío a {$phone}: HTTP {$response->status()}",
            );
        }
    }

    /**
     * Envía por un gateway self-host: POST con payload genérico (`to` + `message`); Basic auth
     * (usuario/clave) tiene prioridad, si no Bearer token, si no sin auth (red cerrada).
     */
    private function sendViaSelfHost(string $url, string $phone, RenderedMessage $message): void
    {
        $username = $this->config['username'] ?? null;
        $password = $this->config['password'] ?? null;
        $token = $this->config['token'] ?? null;
        if ($username !== null && $username !== '') {
            $request = Http::withBasicAuth($username, (string) $password);
        } elseif ($token !== null && $token !== '') {
            $request = Http::withToken($token);
        } else {
            $request = Http::asJson();
        }

        $response = $request
            ->timeout($this->config['timeout'])
            // B-2: tope del handshake de conexión, separado del timeout total.
            ->connectTimeout(3)
            ->post($url, [
                'to' => $phone,
                'message' => $message->body,
            ]);

        if ($response->failed()) {
            throw NotificationsException::because(
                "el gateway de WhatsApp rechazó el envío a {$phone}: HTTP {$response->status()}",
            );
        }
    }
}
