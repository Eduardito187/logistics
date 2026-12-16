<?php

declare(strict_types=1);

/**
 * Smoke de comandos de salud/foto del cockpit: corren contra logistics_test sin romper (exit int), cubriendo
 * su lógica de lectura y reporte. No se tocan los que hacen DDL (particiones) ni escriben archivos.
 */
it('corre los comandos de salud y foto sin romper', function (string $command): void {
    expect($this->artisan($command)->run())->toBeInt();
})->with([
    'outbox:health' => 'outbox:health',
    'health:check' => 'health:check',
    'warehouse:health' => 'warehouse:health',
    'logistics:cockpit:refresh' => 'logistics:cockpit:refresh',
    'cockpit:metrics:snapshot' => 'cockpit:metrics:snapshot',
    'kpi:snapshot' => 'kpi:snapshot',
]);

it('la foto de métricas acepta una fecha explícita', function (): void {
    expect($this->artisan('cockpit:metrics:snapshot', ['--date' => '2026-12-16'])->run())->toBeInt()
        ->and($this->artisan('kpi:snapshot', ['--date' => '2026-12-16'])->run())->toBeInt();
});
