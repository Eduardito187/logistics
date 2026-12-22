<?php

declare(strict_types=1);

namespace Commerce\Payments\Infrastructure\Webhook;

use Commerce\Payments\Domain\Contract\WebhookSignatureVerifier;

/**
 * Verificador de firma del webhook por HMAC-SHA256 en tiempo constante.
 *
 * La firma esperada es `hash_hmac('sha256', <cuerpo crudo>, <secreto>)` en hex, y se compara con la
 * presentada usando `hash_equals` (comparación en tiempo constante: nunca `==`/`===` sobre el string, que
 * filtraría por diferencia de tiempos; nunca md5/sha1). Acepta además el prefijo `sha256=` que usan
 * varios proveedores. El secreto llega por el constructor (resuelto de config en el provider): nada de
 * `config()`/`env()` dentro de la clase (octane-safe).
 *
 * FALLA SEGURA (devuelve false) si no hay secreto configurado o la firma falta/está mal formada: así, en
 * un entorno sin secreto, el webhook queda cerrado en vez de abierto.
 */
final readonly class HmacWebhookSignatureVerifier implements WebhookSignatureVerifier
{
    public function __construct(
        private string $secret,
    ) {}

    public function verify(string $payload, ?string $signature): bool
    {
        if ($this->secret === '' || $signature === null) {
            return false;
        }

        $presented = trim($signature);
        if (str_starts_with($presented, 'sha256=')) {
            $presented = substr($presented, 7);
        }
        // Una firma hex de SHA-256 son 64 caracteres; descartamos cualquier otra forma antes de comparar.
        if (!preg_match('/^[0-9a-f]{64}$/i', $presented)) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $this->secret);

        return hash_equals($expected, strtolower($presented));
    }
}
