<?php

declare(strict_types=1);

namespace Commerce\Payments\Domain\Contract;

/**
 * Puerto de verificación de firma del webhook entrante de la pasarela.
 *
 * El proveedor firma el cuerpo de su notificación con un secreto compartido; la plataforma verifica esa
 * firma antes de actuar sobre un pago (evita que un tercero despache capturas/fallos falsos). El dominio
 * solo conoce este contrato; la implementación (HMAC-SHA256 en tiempo constante) vive en Infrastructure.
 */
interface WebhookSignatureVerifier
{
    /**
     * ¿La firma presentada corresponde al cuerpo recibido, bajo el secreto configurado?
     *
     * Debe fallar de forma SEGURA (false) si no hay secreto configurado o la firma falta/está mal formada,
     * y comparar en tiempo constante para no filtrar información por diferencia de tiempos.
     *
     * @param string  $payload   cuerpo crudo (bytes) tal cual se recibió, sin re-serializar
     * @param ?string $signature firma presentada por el proveedor (p. ej. header `X-Payments-Signature`)
     */
    public function verify(string $payload, ?string $signature): bool;
}
