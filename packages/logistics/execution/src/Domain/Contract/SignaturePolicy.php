<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Contract;

/**
 * Política global de firma en la prueba de entrega (POD).
 *
 * Cuando está habilitada, la app EXIGE al chofer recoger la firma del cliente (pad digital) para cerrar
 * la entrega; cuando está deshabilitada, la foto de la mercadería y la confirmación QR/texto son la
 * prueba suficiente. Es un switch global que aplica a TODOS los pedidos.
 */
interface SignaturePolicy
{
    public function signatureRequired(): bool;
}
