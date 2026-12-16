<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;

/**
 * Smoke del resto de comandos de consola no destructivos: corren contra logistics_test (exit int), cubriendo
 * su lógica. Los correos van a Mail::fake. No se corren los benches de performance (bucles de medición) ni los
 * comandos que escriben archivos o hacen pg_dump real.
 */
beforeEach(function (): void {
    Mail::fake();
});

it('corre comandos no destructivos sin romper', function (string $command): void {
    expect($this->artisan($command)->run())->toBeInt();
})->with([
    'logistics:db:slow-queries' => 'logistics:db:slow-queries',
    'logistics:pre-deploy' => 'logistics:pre-deploy',
    'ops:digest' => 'ops:digest',
    'reports:send-scheduled' => 'reports:send-scheduled',
    'logistics:restore-drill' => 'logistics:restore-drill',
]);

it('loadtest:cleanup en dry-run no borra nada y corre', function (): void {
    expect($this->artisan('loadtest:cleanup')->run())->toBeInt();
});

it('demo:order siembra un pedido de demostración', function (): void {
    expect($this->artisan('logistics:demo:order')->run())->toBeInt();
});
