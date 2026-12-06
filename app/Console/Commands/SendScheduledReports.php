<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Cockpit\ReportBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Envío PROGRAMABLE y configurable de reportes por correo (OLA V / F9). Generaliza el patrón de
 * {@see SendOpsDigest}: en vez de un digest fijo, lee de `settings` (clave `reports.schedule`) QUÉ reportes
 * mandar, A QUIÉNES y con QUÉ filtros, los compone con {@see ReportBuilder} y los envía con `Mail::html`.
 *
 * Forma esperada del valor de `reports.schedule` (versionado por el package settings):
 *   {
 *     "enabled": true,
 *     "reports": [
 *       {
 *         "dataset": "effectiveness",            // clave de ReportBuilder::datasets()
 *         "recipients": ["ops@dismac.test"],     // vacío → admins/supervisores (como el digest)
 *         "subject": "Efectividad semanal",      // opcional
 *         "filters": {"from": null, "to": null, "node_id": null, "status": null, "service_level": null}
 *       }
 *     ]
 *   }
 *
 * Idempotente y tolerante: sin config o con config apagada, no manda nada; un envío que falla no corta a los
 * demás. En dev MAIL_MAILER=log el correo queda escrito en storage/logs (verificable).
 *
 * Uso: php artisan reports:send-scheduled
 */
final class SendScheduledReports extends Command
{
    protected $signature = 'reports:send-scheduled';

    protected $description = 'Compose and email the reports configured in settings (reports.schedule) with their filters';

    public function handle(QueryBus $queries, ReportBuilder $builder): int
    {
        $config = $this->config($queries);
        if ($config === null || ($config['enabled'] ?? false) !== true) {
            $this->info('Scheduled reports: disabled or not configured; nothing sent.');

            return self::SUCCESS;
        }

        $reports = is_array($config['reports'] ?? null) ? $config['reports'] : [];
        $labels = $builder->datasets();

        $sent = 0;
        foreach ($reports as $report) {
            if (!is_array($report)) {
                continue;
            }

            $dataset = is_string($report['dataset'] ?? null) ? $report['dataset'] : '';
            if (!array_key_exists($dataset, $labels)) {
                $this->warn("Scheduled reports: unknown dataset '{$dataset}' skipped.");

                continue;
            }

            $recipients = $this->recipients($report['recipients'] ?? null);
            if ($recipients === []) {
                $this->warn("Scheduled reports: no recipients for '{$dataset}'; skipped.");

                continue;
            }

            $filters = is_array($report['filters'] ?? null) ? $report['filters'] : [];
            $csv = $builder->csv($dataset, $filters);
            $subject = is_string($report['subject'] ?? null) && trim($report['subject']) !== ''
                ? trim($report['subject'])
                : sprintf('DisTrack · %s (%s)', $labels[$dataset], now()->isoFormat('DD MMM YYYY'));

            $html = $this->composeHtml($labels[$dataset], $csv['headers'], $csv['rows']);

            try {
                Mail::html($html, static function ($message) use ($recipients, $subject): void {
                    $message->to($recipients)->subject($subject);
                });
                $sent++;
            } catch (Throwable $e) {
                $this->error("Scheduled reports: delivery failed for '{$dataset}': ".$e->getMessage());
            }
        }

        $this->info("Scheduled reports: {$sent} report(s) sent.");

        return self::SUCCESS;
    }

    /**
     * Lee la configuración de `reports.schedule` del package settings. Tolerante: null si no hay o falla.
     *
     * @return array<string, mixed>|null
     */
    private function config(QueryBus $queries): ?array
    {
        try {
            $value = $queries->ask(new GetSettingQuery('reports.schedule'));

            return is_array($value) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Resuelve los destinatarios: la lista configurada (correos válidos); si viene vacía, cae a los correos
     * de administradores/supervisores (igual que el digest).
     *
     * @return list<string>
     */
    private function recipients(mixed $configured): array
    {
        if (is_array($configured)) {
            $emails = array_values(array_filter(array_map(
                static fn ($e): string => is_string($e) ? trim($e) : '',
                $configured,
            ), static fn (string $e): bool => $e !== ''));

            if ($emails !== []) {
                return $emails;
            }
        }

        return $this->officeRecipients();
    }

    /**
     * Correos de usuarios de oficina (admin/supervisor). Tolerante: lista vacía si falla.
     *
     * @return list<string>
     */
    private function officeRecipients(): array
    {
        try {
            return array_values(DB::table('users')
                ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                ->whereIn('user_roles.role', ['admin', 'supervisor'])
                ->whereNotNull('users.email')
                ->distinct()
                ->pluck('users.email')
                ->map(static fn ($e): string => (string) $e)
                ->filter(static fn (string $e): bool => $e !== '')
                ->all());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * HTML del reporte: una tabla simple con las cabeceras y filas del dataset.
     *
     * @param list<string>           $headers
     * @param list<list<string|int>> $rows
     */
    private function composeHtml(string $title, array $headers, array $rows): string
    {
        $head = '';
        foreach ($headers as $h) {
            $head .= '<th style="text-align:left;padding:4px 12px 4px 0;border-bottom:1px solid #ccc">'.htmlspecialchars((string) $h).'</th>';
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($row as $cell) {
                $body .= '<td style="padding:4px 12px 4px 0">'.htmlspecialchars((string) $cell).'</td>';
            }
            $body .= '</tr>';
        }

        if ($body === '') {
            $body = '<tr><td style="padding:8px 0;color:#999">Sin datos para los filtros seleccionados.</td></tr>';
        }

        return '<div style="font-family:Arial,sans-serif;color:#141414">'
            .'<h2 style="margin:0 0 4px">DisTrack · '.htmlspecialchars($title).'</h2>'
            .'<p style="margin:0 0 16px;color:#666">Generado '.now()->isoFormat('DD MMM YYYY HH:mm').'</p>'
            .'<table style="border-collapse:collapse"><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>'
            .'<p style="margin:16px 0 0;color:#999;font-size:12px">Generado automáticamente por DisTrack OS.</p>'
            .'</div>';
    }
}
