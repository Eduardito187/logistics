<?php

declare(strict_types=1);

return [
    // Pasarela de pago activa (clave de self::GATEWAYS del PaymentsServiceProvider). Default: stub, que
    // autoriza siempre — coherente con "100% open-source, sin servicios de pago" (ADR 013/014/015). En
    // producción se fija por env PAYMENTS_GATEWAY (p. ej. qr_bcb). `sandbox` es el simulador determinista
    // para probar el checkout de punta a punta antes de tener el proveedor real (NO es productivo).
    'gateway' => env('PAYMENTS_GATEWAY', 'stub'),

    // Webhook de confirmación de la pasarela (puerta integrations). El proveedor firma el cuerpo con este
    // secreto compartido y la plataforma lo verifica por HMAC-SHA256 antes de actuar sobre un pago. SIN
    // secreto el webhook queda CERRADO (falla segura): fijarlo por env PAYMENTS_WEBHOOK_SECRET en los
    // entornos donde el webhook deba funcionar.
    'webhook' => [
        'secret' => (string) env('PAYMENTS_WEBHOOK_SECRET', ''),
    ],

    // Parámetros del simulador SANDBOX (solo aplican con PAYMENTS_GATEWAY=sandbox). Determinista y
    // configurable; nunca llama a un servicio externo.
    'sandbox' => [
        // Desenlace de los métodos SÍNCRONOS (tarjeta/efectivo) cuando no hay centinela: 'authorize' | 'decline'.
        'default_outcome' => env('PAYMENTS_SANDBOX_OUTCOME', 'authorize'),
        // Monto EXACTO en centavos que fuerza un rechazo determinista (para demos/tests); vacío = sin centinela.
        'decline_amount_cents' => env('PAYMENTS_SANDBOX_DECLINE_AMOUNT_CENTS'),
        // Base de la URL de checkout sintética que el sandbox devuelve en sus instrucciones.
        'checkout_base_url' => env('PAYMENTS_SANDBOX_CHECKOUT_URL', 'https://sandbox.payments.local/checkout'),
    ],
];
