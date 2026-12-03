<?php

declare(strict_types=1);

namespace Logistics\Notifications\Infrastructure\Dispatch;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Psr\Log\LoggerInterface;

/**
 * Reacción de NOTIFICACIONES ante el resumen de plazos de depósito transitorio aduanero por vencer /
 * vencidos (customs.deadlines_expiry_alerted) que llega por el outbox: avisa al SUPERVISOR de operaciones
 * con un correo consolidado del barrido (cuántos vencidos, cuántos por vencer y el detalle por registro).
 *
 * A diferencia de los avisos al cliente (anclados a un envío, con cascada de canales), esta es una
 * alerta interna de operaciones que no cuelga de ningún envío, así que sale directo por el mailer de
 * Laravel (sendmail nativo del host). Si no hay email de supervisor configurado, deja el aviso en el log y no
 * falla: el relay lo da por despachado.
 *
 * Idempotencia: el outbox reentrega at-least-once; un correo de resumen duplicado es de bajo impacto
 * (es un digest por barrido) y no se de-duplica acá. Si en el futuro se quiere evitarlo, anclar un registro
 * por reference_date antes de enviar.
 */
final readonly class CustomsDeadlineExpiryNotificationDispatcher implements MessageDispatcher
{
    public function __construct(
        private LoggerInterface $logger,
        private ?string $supervisorEmail,
        private string $fromAddress,
        private string $fromName,
        private ?string $mailer = null,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== 'customs.deadlines_expiry_alerted') {
            return;
        }

        $payload = $message->payload();

        $total = $this->asInt($payload['total_count'] ?? null);
        $expired = $this->asInt($payload['expired_count'] ?? null);
        $expiring = $this->asInt($payload['expiring_count'] ?? null);
        $referenceDate = is_string($payload['reference_date'] ?? null) ? $payload['reference_date'] : '';

        // Deja siempre rastro en el log de operaciones, haya o no email configurado.
        $this->logger->warning('Customs deadline expiry alert', [
            'reference_date' => $referenceDate,
            'total' => $total,
            'expired' => $expired,
            'expiring' => $expiring,
        ]);

        if ($this->supervisorEmail === null || trim($this->supervisorEmail) === '') {
            return;
        }

        $subject = sprintf('Customs deadlines expiring: %d (%d expired)', $total, $expired);
        $html = $this->renderHtml($referenceDate, $total, $expired, $expiring, $this->entryRows($payload));

        $mailer = $this->mailer !== null && $this->mailer !== '' ? Mail::mailer($this->mailer) : Mail::mailer();
        $email = $this->supervisorEmail;

        $mailer->html($html, function (Message $mail) use ($email, $subject): void {
            $mail->to($email)
                ->from($this->fromAddress, $this->fromName)
                ->subject($subject);
        });
    }

    /**
     * Extrae las filas de registros aduaneros del payload de forma defensiva (vienen del evento de customs).
     *
     * @param  array<string, mixed>                                                                              $payload
     * @return list<array{reference: string, bonded_node: string, dui: string, deadline: string, expired: bool}>
     */
    private function entryRows(array $payload): array
    {
        /** @var mixed $raw */
        $raw = $payload['entries'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $rows = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rows[] = [
                'reference' => is_string($item['reference'] ?? null) ? $item['reference'] : '',
                'bonded_node' => is_string($item['bonded_node'] ?? null) ? $item['bonded_node'] : '',
                'dui' => is_string($item['dui'] ?? null) ? $item['dui'] : '',
                'deadline' => is_string($item['deadline'] ?? null) ? $item['deadline'] : '',
                'expired' => (bool) ($item['expired'] ?? false),
            ];
        }

        return $rows;
    }

    /**
     * Arma el HTML del correo del digest sin depender de una vista (alerta interna simple).
     *
     * @param list<array{reference: string, bonded_node: string, dui: string, deadline: string, expired: bool}> $rows
     */
    private function renderHtml(string $referenceDate, int $total, int $expired, int $expiring, array $rows): string
    {
        $items = '';
        foreach ($rows as $row) {
            $status = $row['expired'] ? 'EXPIRED' : 'expiring';
            $items .= sprintf(
                '<li>[%s] %s — %s — %s (deadline %s)</li>',
                htmlspecialchars($status, ENT_QUOTES),
                htmlspecialchars($row['reference'], ENT_QUOTES),
                htmlspecialchars($row['bonded_node'], ENT_QUOTES),
                htmlspecialchars($row['dui'], ENT_QUOTES),
                htmlspecialchars($row['deadline'], ENT_QUOTES),
            );
        }

        return sprintf(
            '<p>Customs bonded deadline scan for %s found %d entry(ies) in the alert window '
            .'(%d expired, %d upcoming).</p><ul>%s</ul>',
            htmlspecialchars($referenceDate, ENT_QUOTES),
            $total,
            $expired,
            $expiring,
            $items,
        );
    }

    private function asInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : 0;
    }
}
