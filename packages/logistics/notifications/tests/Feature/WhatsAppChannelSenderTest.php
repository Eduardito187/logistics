<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Logistics\Notifications\Domain\Exception\NotificationsException;
use Logistics\Notifications\Domain\Model\Notification;
use Logistics\Notifications\Domain\ValueObject\CascadePolicy;
use Logistics\Notifications\Domain\ValueObject\Channel;
use Logistics\Notifications\Domain\ValueObject\MessageType;
use Logistics\Notifications\Domain\ValueObject\NotificationId;
use Logistics\Notifications\Domain\ValueObject\RenderedMessage;
use Logistics\Notifications\Infrastructure\Channel\WhatsAppChannelSender;

/**
 * Canal WhatsApp (OLA V / F8a) con proveedor pluggable elegido en runtime por config: Cloud API (Meta)
 * si hay `phone_number_id`; self-host (WAHA / whatsapp-web.js / API on-premise) si solo hay `url`.
 * Verifica el payload y el auth de cada modo, y el modo "no configurado".
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere el stack de Laravel booteado dentro de los containers.',
);

function whatsappNotification(?string $phone = '+59170000000'): Notification
{
    return Notification::queue(
        NotificationId::generate(),
        'shp-wa-1',
        MessageType::ConfirmLocation,
        CascadePolicy::of([Channel::Whatsapp]),
        null,
        $phone,
    );
}

it('envía por el Cloud API (Meta) con el Bearer y el payload oficial de texto', function (): void {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.fake']]], 200)]);

    $sender = new WhatsAppChannelSender([
        'base_url' => 'https://graph.facebook.com/v21.0',
        'token' => 'EAAG-cloud-token',
        'phone_number_id' => '123456789',
        'url' => null,
        'username' => null,
        'password' => null,
        'timeout' => 5,
    ]);

    $sender->send(whatsappNotification(), Channel::Whatsapp, RenderedMessage::of(null, 'Confirma tu ubicación.'));

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->url() === 'https://graph.facebook.com/v21.0/123456789/messages'
            && (string) $request->header('Authorization')[0] === 'Bearer EAAG-cloud-token'
            && $data['messaging_product'] === 'whatsapp'
            && $data['to'] === '+59170000000'
            && $data['type'] === 'text'
            && $data['text']['body'] === 'Confirma tu ubicación.';
    });
});

it('envía por un gateway self-host con Basic auth y payload genérico (to + message)', function (): void {
    Http::fake(['*' => Http::response('{"sent":true}', 200)]);

    $sender = new WhatsAppChannelSender([
        'base_url' => null,
        'token' => null,
        'phone_number_id' => null,
        'url' => 'http://waha.test/api/sendText',
        'username' => 'dismac',
        'password' => 'secret',
        'timeout' => 5,
    ]);

    $sender->send(whatsappNotification(), Channel::Whatsapp, RenderedMessage::of(null, 'Hola desde el gateway.'));

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->url() === 'http://waha.test/api/sendText'
            && $request->hasHeader('Authorization')
            && str_starts_with((string) $request->header('Authorization')[0], 'Basic ')
            && $data['to'] === '+59170000000'
            && $data['message'] === 'Hola desde el gateway.';
    });
});

it('prefiere el Cloud API cuando hay phone_number_id aunque también haya url self-host', function (): void {
    Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.fake']]], 200)]);

    $sender = new WhatsAppChannelSender([
        'base_url' => 'https://graph.facebook.com/v21.0',
        'token' => 'EAAG-cloud-token',
        'phone_number_id' => '999',
        'url' => 'http://waha.test/api/sendText',
        'username' => 'dismac',
        'password' => 'secret',
        'timeout' => 5,
    ]);

    $sender->send(whatsappNotification(), Channel::Whatsapp, RenderedMessage::of(null, 'hola'));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/999/messages');
});

it('lanza cuando el canal WhatsApp no está configurado (sin phone_number_id ni url)', function (): void {
    Http::fake();

    $sender = new WhatsAppChannelSender([
        'base_url' => 'https://graph.facebook.com/v21.0',
        'token' => null,
        'phone_number_id' => null,
        'url' => null,
        'username' => null,
        'password' => null,
        'timeout' => 5,
    ]);

    expect(fn () => $sender->send(whatsappNotification(), Channel::Whatsapp, RenderedMessage::of(null, 'hola')))
        ->toThrow(NotificationsException::class, 'no está configurado');

    Http::assertNothingSent();
});

it('lanza cuando el Cloud API no tiene token', function (): void {
    Http::fake();

    $sender = new WhatsAppChannelSender([
        'base_url' => 'https://graph.facebook.com/v21.0',
        'token' => null,
        'phone_number_id' => '123456789',
        'url' => null,
        'username' => null,
        'password' => null,
        'timeout' => 5,
    ]);

    expect(fn () => $sender->send(whatsappNotification(), Channel::Whatsapp, RenderedMessage::of(null, 'hola')))
        ->toThrow(NotificationsException::class, 'WHATSAPP_TOKEN');

    Http::assertNothingSent();
});

it('lanza cuando no hay teléfono del cliente', function (): void {
    Http::fake();

    $sender = new WhatsAppChannelSender([
        'base_url' => 'https://graph.facebook.com/v21.0',
        'token' => 'EAAG-cloud-token',
        'phone_number_id' => '123456789',
        'url' => null,
        'username' => null,
        'password' => null,
        'timeout' => 5,
    ]);

    expect(fn () => $sender->send(whatsappNotification(null), Channel::Whatsapp, RenderedMessage::of(null, 'hola')))
        ->toThrow(NotificationsException::class, 'teléfono');

    Http::assertNothingSent();
});
