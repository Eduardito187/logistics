<?php

declare(strict_types=1);

use App\Auth\TwoFactor\TotpService;

/**
 * TOTP RFC 6238 (PHP puro). Se cubren el generador/URI y los bordes de verify: código mal formado y
 * secretos inválidos/vacíos (Base32 con caracteres fuera del alfabeto o solo padding).
 */
function totp(): TotpService
{
    return new TotpService;
}

it('genera un secreto en Base32 (alfabeto RFC 4648)', function (): void {
    $secret = totp()->generateSecret();

    expect($secret)->toMatch('/^[A-Z2-7]+$/')
        ->and(strlen($secret))->toBeGreaterThan(0);
});

it('arma el otpauth URI con el secreto y el emisor', function (): void {
    $uri = totp()->otpauthUri('JBSWY3DPEHPK3PXP', 'user@dismac.test', 'DisTrack');

    expect($uri)->toStartWith('otpauth://totp/')
        ->and($uri)->toContain('secret=JBSWY3DPEHPK3PXP')
        ->and($uri)->toContain('issuer=DisTrack');
});

it('rechaza un código que no es de 6 dígitos', function (): void {
    expect(totp()->verify('JBSWY3DPEHPK3PXP', '123'))->toBeFalse()
        ->and(totp()->verify('JBSWY3DPEHPK3PXP', 'abcdef'))->toBeFalse();
});

it('rechaza un secreto con caracteres fuera del alfabeto Base32', function (): void {
    // '1' y '0' no están en el alfabeto Base32 → base32Decode devuelve '' → verify false.
    expect(totp()->verify('10101010', '123456'))->toBeFalse();
});

it('rechaza un secreto vacío o de solo padding', function (): void {
    expect(totp()->verify('', '123456'))->toBeFalse()
        ->and(totp()->verify('====', '123456'))->toBeFalse()
        ->and(totp()->verify('   ', '123456'))->toBeFalse();
});

it('verifica de ida y vuelta un código válido generado del mismo secreto', function (): void {
    // Round-trip con el secreto de test RFC 3548 'JBSWY3DPEHPK3PXP': derivamos el código del período
    // actual replicando el HOTP estándar y confirmamos que verify() lo acepta (camino matches=true).
    $service = totp();
    $secret = $service->generateSecret();

    // Reconstruye el código vigente igual que el servicio (mismo algoritmo) para no depender del reloj exacto.
    $key = (function (string $s): string {
        $s = rtrim(strtoupper($s), '=');
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $bits .= str_pad(decbin((int) strpos($alphabet, $s[$i])), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    })($secret);

    $counter = intdiv(time(), 30);
    $bin = pack('N*', 0, $counter);
    $hash = hash_hmac('sha1', $bin, $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
    $binary = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16) | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);
    $code = str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);

    expect($service->verify($secret, $code))->toBeTrue();
});
