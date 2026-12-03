<?php

declare(strict_types=1);

use Logistics\Customs\Domain\Event\CustomsDeadlinesExpiryAlerted;

function customsAlertEvent(string $date): CustomsDeadlinesExpiryAlerted
{
    return new CustomsDeadlinesExpiryAlerted(
        'customs-deadline-expiry-'.$date,
        $date,
        15,
        1,
        1,
        [
            ['reference' => 'BOND-000001', 'bonded_node' => 'node-1', 'dui' => 'DUI-1', 'deadline' => '2026-11-20', 'expired' => true, 'threshold' => 'expired'],
        ],
    );
}

it('tiene el eventName del contrato', function (): void {
    expect(customsAlertEvent('2026-12-01')->eventName())->toBe('customs.deadlines_expiry_alerted');
});

it('arma el payload con total_count derivado', function (): void {
    $payload = customsAlertEvent('2026-12-01')->payload();

    expect($payload['reference_date'])->toBe('2026-12-01')
        ->and($payload['threshold_days'])->toBe(15)
        ->and($payload['expired_count'])->toBe(1)
        ->and($payload['expiring_count'])->toBe(1)
        ->and($payload['total_count'])->toBe(2)
        ->and($payload['entries'])->toHaveCount(1);
});

it('es idempotente por día: el mismo día da el mismo eventId, otro día uno distinto', function (): void {
    $a = customsAlertEvent('2026-12-01')->eventId()->value;
    $b = customsAlertEvent('2026-12-01')->eventId()->value;
    $c = customsAlertEvent('2026-12-02')->eventId()->value;

    expect($a)->toBe($b)
        ->and($a)->not->toBe($c);
});
