<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Support\Cockpit\ReportBuilder;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Reportes de operaciones (Fase 5 — reportes y exportación; OLA V / F9 — reportes PARAMETRIZABLES): descarga
 * de la analítica con FILTROS (rango de fechas, nodo destino, estado, nivel de servicio) a CSV o a una vista
 * imprimible (print-to-PDF del navegador), más la vista previa del resumen diario que se envía por correo.
 *
 * Página cockpit de oficina; reusa {@see ReportBuilder} (una sola fuente de verdad con la Analítica). SOLO
 * lectura; sin UUID visible (el nodo se elige por nombre; el envío se muestra por su referencia legible).
 */
final class Reports extends Page
{
    use OfficeOnly;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.reports';

    /** Filtro: fecha desde (Y-m-d). */
    public string $from = '';

    /** Filtro: fecha hasta (Y-m-d). */
    public string $to = '';

    /** Filtro: nodo destino (UUID interno; el usuario lo elige por nombre). */
    public ?string $nodeId = null;

    /** Filtro: estado del envío. */
    public ?string $status = null;

    /** Filtro: nivel de servicio. */
    public ?string $serviceLevel = null;

    /** Inicializa el rango por defecto: últimos 14 días. */
    public function mount(): void
    {
        $this->to = Carbon::today()->toDateString();
        $this->from = Carbon::today()->subDays(13)->toDateString();
    }

    // Fuera del menú: su hogar es el hub «Numbers» (NumbersHub), que lo ofrece como tarjeta. No es un
    // ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
    }

    public static function getNavigationLabel(): string
    {
        return 'Reportes';
    }

    public function getTitle(): string
    {
        return 'Reportes';
    }

    public function getHeading(): string
    {
        return '';
    }

    /**
     * Datasets exportables (clave → etiqueta legible) para los botones de descarga.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function datasets(): array
    {
        return app(ReportBuilder::class)->datasets();
    }

    /**
     * Estados seleccionables en el filtro (clave → etiqueta).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return app(ReportBuilder::class)->statusOptions();
    }

    /**
     * Niveles de servicio seleccionables (contrato PIN: standard | express | same_day).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function serviceLevelOptions(): array
    {
        return [
            'standard' => 'Estándar',
            'express' => 'Express',
            'same_day' => 'Mismo día',
        ];
    }

    /**
     * Nodos destino seleccionables (nombre legible), sin UUID visible. Tolerante: vacío si no hay red.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function nodeOptions(): array
    {
        try {
            /** @var array<string, string> $names */
            $names = DB::table('network_nodes')->orderBy('name')->pluck('name', 'id')->all();

            return $names;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resumen diario (vista previa de lo que va en el digest por correo).
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        return app(ReportBuilder::class)->dailySummary();
    }

    /**
     * Specs normalizados de `dismac-charts` para la vista previa del resumen (VZ-002): barras de la
     * distribución por estado y gauge de efectividad. Es la MISMA ventana fija del digest (14 días), no los
     * filtros de descarga. Clave = id del contenedor en el Blade. NUNCA expone UUIDs.
     *
     * @return array<string, array<string, mixed>>
     */
    public function chartSpecs(): array
    {
        $summary = $this->summary();

        /** @var list<array{label: string, count: int, tone?: string}> $status */
        $status = $summary['status'] ?? [];

        $specs = [];

        if ($status !== []) {
            $specs['rep-status'] = [
                'type' => 'bar',
                'title' => 'Distribución por estado',
                'subtitle' => 'Últimos '.(int) ($summary['window_days'] ?? 14).' días',
                'ariaLabel' => 'Cantidad de envíos por estado en la ventana del resumen',
                'categories' => array_map(static fn (array $r): string => (string) $r['label'], $status),
                'series' => [
                    ['name' => 'Envíos', 'data' => array_map(static fn (array $r): int => (int) $r['count'], $status)],
                ],
            ];
        }

        $pct = $summary['effectiveness_pct'] ?? null;
        if (is_numeric($pct)) {
            $specs['rep-effectiveness'] = [
                'type' => 'gauge',
                'title' => 'Efectividad de entrega',
                'ariaLabel' => 'Porcentaje de entregas cerradas que llegaron bien',
                'value' => (int) $pct,
                'min' => 0,
                'max' => 100,
                'unit' => '%',
                'thresholds' => [
                    ['to' => 75, 'tone' => 'critical'],
                    ['to' => 90, 'tone' => 'warning'],
                    ['to' => 100, 'tone' => 'good'],
                ],
            ];
        }

        return $specs;
    }

    /**
     * Descarga un dataset como CSV real (streamed), honrando los filtros actuales. Cabeceras en español;
     * nunca UUID. Dataset desconocido devuelve un CSV vacío con cabecera.
     */
    public function exportCsv(string $dataset): StreamedResponse
    {
        $csv = app(ReportBuilder::class)->csv($dataset, $this->filters());

        return response()->streamDownload(function () use ($csv): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // BOM UTF-8 para que Excel abra bien los acentos.
            fwrite($out, "\xEF\xBB\xBF");
            if ($csv['headers'] !== []) {
                fputcsv($out, $csv['headers']);
            }
            foreach ($csv['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $csv['filename'], ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Abre una VISTA IMPRIMIBLE (HTML) del dataset con los filtros actuales. Es el formato "PDF" sin agregar
     * dependencias: el documento se auto-imprime y el navegador ofrece "Guardar como PDF". XLSX/PDF nativos
     * quedan como follow-up (requieren `composer require`, fuera de alcance).
     */
    public function exportPrintable(string $dataset): StreamedResponse
    {
        $builder = app(ReportBuilder::class);
        $csv = $builder->csv($dataset, $this->filters());
        $title = $builder->datasets()[$dataset] ?? 'Reporte';
        $html = $this->printableHtml($title, $csv['headers'], $csv['rows']);

        // inline: se abre en el navegador para imprimir (no se descarga como adjunto).
        return response()->streamDownload(
            static function () use ($html): void {
                echo $html;
            },
            str_replace('.csv', '.html', $csv['filename']),
            ['Content-Type' => 'text/html; charset=UTF-8'],
            'inline',
        );
    }

    /**
     * Filtros normalizados a partir del estado del formulario.
     *
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'node_id' => $this->nodeId,
            'status' => $this->status,
            'service_level' => $this->serviceLevel,
        ];
    }

    /**
     * Documento HTML imprimible (CERO CDN, estilos en línea) con la tabla del reporte y `window.print()`.
     *
     * @param list<string>           $headers
     * @param list<list<string|int>> $rows
     */
    private function printableHtml(string $title, array $headers, array $rows): string
    {
        $head = '';
        foreach ($headers as $h) {
            $head .= '<th>'.htmlspecialchars((string) $h).'</th>';
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($row as $cell) {
                $body .= '<td>'.htmlspecialchars((string) $cell).'</td>';
            }
            $body .= '</tr>';
        }

        $stamp = Carbon::now()->isoFormat('DD MMM YYYY HH:mm');
        $range = htmlspecialchars($this->from.' → '.$this->to);
        $safeTitle = htmlspecialchars($title);

        return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
            .'<title>'.$safeTitle.' · DisTrack</title>'
            .'<style>'
            .'body{font-family:Arial,Helvetica,sans-serif;color:#141414;margin:28px}'
            .'h1{font-size:18px;margin:0 0 2px}.meta{color:#666;font-size:12px;margin:0 0 16px}'
            .'table{border-collapse:collapse;width:100%}'
            .'th,td{border:1px solid #ccc;padding:6px 10px;font-size:12px;text-align:left}'
            .'th{background:#f3f3f3;text-transform:uppercase;letter-spacing:.03em;font-size:11px}'
            .'@media print{button{display:none}}'
            .'button{margin-bottom:16px;padding:8px 14px;border:0;border-radius:8px;background:#e30613;color:#fff;cursor:pointer}'
            .'</style></head><body>'
            .'<button onclick="window.print()">Imprimir / Guardar como PDF</button>'
            .'<h1>'.$safeTitle.'</h1>'
            .'<p class="meta">DisTrack · rango '.$range.' · generado '.htmlspecialchars($stamp).'</p>'
            .'<table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>'
            .'<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},250)})</script>'
            .'</body></html>';
    }
}
