<?php

declare(strict_types=1);

use App\Auth\PasswordOtp\PasswordOtpMail;
use App\Auth\PasswordOtp\PasswordOtpService;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Reseteo de contraseña por OTP de 6 dígitos (flujo app): emisión silenciosa + rate-limit, verificación con
 * intentos limitados, y reset que consume el código. Contra logistics_test.
 */
const OTP_EMAIL = 'otp-user@dismac.test';

function otpService(): PasswordOtpService
{
    return new PasswordOtpService;
}

/** Inserta un OTP con un código conocido (hash) para poder verificarlo de forma determinista. */
function seedOtp(string $code = '123456', int $attempts = 0, int $expiresInMinutes = 10): void
{
    DB::table('password_reset_otps')->insert([
        'email' => OTP_EMAIL,
        'code_hash' => Hash::make($code),
        'expires_at' => Carbon::now()->addMinutes($expiresInMinutes),
        'attempts' => $attempts,
        'created_at' => Carbon::now(),
    ]);
}

it('issue no hace nada ni revela nada si el email no existe', function (): void {
    Mail::fake();

    otpService()->issue('desconocido@dismac.test');

    expect(DB::table('password_reset_otps')->count())->toBe(0);
    Mail::assertNothingOutgoing();
});

it('issue emite y envía el OTP cuando el usuario existe', function (): void {
    Mail::fake();
    User::factory()->create(['email' => OTP_EMAIL]);

    otpService()->issue(OTP_EMAIL);

    expect(DB::table('password_reset_otps')->where('email', OTP_EMAIL)->count())->toBe(1);
    Mail::assertQueued(PasswordOtpMail::class);
});

it('issue aplica rate-limit: una segunda emisión muy seguida no reenvía', function (): void {
    Mail::fake();
    User::factory()->create(['email' => OTP_EMAIL]);

    otpService()->issue(OTP_EMAIL);
    otpService()->issue(OTP_EMAIL); // throttled

    expect(DB::table('password_reset_otps')->where('email', OTP_EMAIL)->count())->toBe(1);
    Mail::assertQueued(PasswordOtpMail::class, 1);
});

it('verify acepta el código correcto y rechaza el incorrecto (sumando intentos)', function (): void {
    seedOtp('123456');

    expect(otpService()->verify(OTP_EMAIL, '999999'))->toBeFalse()
        ->and((int) DB::table('password_reset_otps')->where('email', OTP_EMAIL)->value('attempts'))->toBe(1)
        ->and(otpService()->verify(OTP_EMAIL, '123456'))->toBeTrue();
});

it('verify es false si no hay OTP vigente', function (): void {
    expect(otpService()->verify(OTP_EMAIL, '123456'))->toBeFalse();
});

it('verify invalida el código al llegar al máximo de intentos', function (): void {
    seedOtp('123456', attempts: 5);

    expect(otpService()->verify(OTP_EMAIL, '123456'))->toBeFalse()
        ->and(DB::table('password_reset_otps')->where('email', OTP_EMAIL)->count())->toBe(0);
});

it('verify ignora un OTP expirado', function (): void {
    seedOtp('123456', expiresInMinutes: -1);

    expect(otpService()->verify(OTP_EMAIL, '123456'))->toBeFalse();
});

it('verify invalida el código cuando un intento fallido alcanza el máximo', function (): void {
    seedOtp('123456', attempts: 4);

    expect(otpService()->verify(OTP_EMAIL, '000000'))->toBeFalse()
        ->and(DB::table('password_reset_otps')->where('email', OTP_EMAIL)->count())->toBe(0);
});

it('reset falla si el OTP es válido pero el usuario ya no existe', function (): void {
    // OTP vigente sin usuario asociado (el usuario fue borrado tras emitirlo): verify pasa, reset corta.
    seedOtp('123456');

    expect(otpService()->reset(OTP_EMAIL, '123456', 'x'))->toBeFalse();
});

it('reset fija la nueva contraseña con un código válido y consume el OTP', function (): void {
    User::factory()->create(['email' => OTP_EMAIL]);
    seedOtp('123456');

    expect(otpService()->reset(OTP_EMAIL, '123456', 'nueva-clave-123'))->toBeTrue();

    $user = User::query()->where('email', OTP_EMAIL)->first();
    expect(Hash::check('nueva-clave-123', (string) $user->password))->toBeTrue()
        ->and(DB::table('password_reset_otps')->where('email', OTP_EMAIL)->count())->toBe(0)
        // Ya consumido: un segundo reset falla.
        ->and(otpService()->reset(OTP_EMAIL, '123456', 'otra'))->toBeFalse();
});

it('reset falla con un código inválido', function (): void {
    User::factory()->create(['email' => OTP_EMAIL]);
    seedOtp('123456');

    expect(otpService()->reset(OTP_EMAIL, '000000', 'x'))->toBeFalse();
});

it('el correo del OTP lleva el código, el asunto y la cola de alta prioridad', function (): void {
    $mail = new PasswordOtpMail('654321', 15);

    expect($mail->queue)->toBe('mail-otp')
        ->and($mail->envelope()->subject)->toContain('restablecer')
        ->and($mail->content()->view)->toBe('emails.password-otp')
        ->and($mail->content()->with['code'])->toBe('654321')
        ->and($mail->content()->with['expiresInMinutes'])->toBe(15);
});
