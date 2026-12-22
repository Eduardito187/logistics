<?php

declare(strict_types=1);

// Configuración del contexto Notificaciones al cliente (ADR 006). El push de la app de clientes va por
// Firebase Cloud Messaging (FCM), por topic del envío, vía la API HTTP v1 (decisión del dueño,
// 2026-10-16); Telegram, email y SMS (por gateway open-source) son los canales de respaldo. Los
// secretos (JSON del service account de FCM, token del bot de Telegram, credenciales del gateway SMS)
// van en .env / gestor de secretos, nunca en el repo ni en settings editables. Sin configuración, cada
// canal cae a su modo "no configurado" (loguea y falla con mensaje claro para que el relay
// reintente/escale), salvo email, que sale por el sendmail nativo del host.
return [
    // Locale por defecto de las plantillas cuando el envío no especifica uno.
    'default_locale' => env('NOTIFICATIONS_DEFAULT_LOCALE', 'es'),

    // Plantillas y render del contenido (I4).
    'templates' => [
        // Si está activo, los textos POR DEFECTO de los hitos en ruta (en camino / por llegar / demorado)
        // anexan la ETA predictiva (C3) cuando el envío la tiene, sin necesidad de crear una plantilla.
        // Apagado por defecto: sin plantilla, el texto del aviso queda idéntico al de hoy (transparente).
        // Para incluir la ETA en cualquier canal, lo recomendado sigue siendo una plantilla con `{{eta}}`.
        'append_eta_to_defaults' => (bool) env('NOTIFICATIONS_APPEND_ETA_DEFAULTS', false),
    ],

    // Contacto del SUPERVISOR de operaciones para los avisos internos (p. ej. incidente de camión en
    // ruta). El canal primario es el topic del envío anclado; estos son respaldos opcionales.
    'supervisor' => [
        'email' => env('NOTIFICATIONS_SUPERVISOR_EMAIL'),
        'phone' => env('NOTIFICATIONS_SUPERVISOR_PHONE'),
    ],

    // Clasificación de divergencias de stock (drift) en accionable vs informativa (B4). El reactor
    // registra SIEMPRE el drift para el panel; solo ALERTA cuando supera AMBOS umbrales, para no generar
    // ruido con divergencias despreciables. Defaults conservadores (min 1, ratio 0.0) = toda divergencia
    // es accionable (comportamiento histórico): el operador sube los umbrales para bajar el ruido.
    'drift' => [
        // Mínimo de SKUs divergentes para considerar el drift accionable (por debajo, es ruido).
        'actionable_min_discrepancies' => (int) env('NOTIFICATIONS_DRIFT_MIN_DISCREPANCIES', 1),

        // Proporción mínima divergentes/revisados (0..1) para alertar: filtra drifts grandes en absoluto
        // pero despreciables en proporción al barrido (p. ej. 2 de 50.000).
        'actionable_min_ratio' => (float) env('NOTIFICATIONS_DRIFT_MIN_RATIO', 0.0),
    ],

    // Canal push de la app de clientes sobre Firebase Cloud Messaging (FCM), por topic del envío
    // (shipment_<id>), vía la API HTTP v1. La plataforma publica al topic sin tokens de dispositivo. El
    // access token OAuth2 se obtiene del service account (FcmAccessToken) sin dependencias de Google.
    'fcm' => [
        // Id del proyecto de Firebase/GCP. Sin él (o sin credenciales), el canal no envía.
        'project_id' => env('FCM_PROJECT_ID'),

        // Ruta al JSON del service account (service-account.json). El FcmAccessToken lo lee con
        // file_get_contents + json_decode y arma/firma el JWT RS256 para el intercambio OAuth2.
        'credentials' => env('FCM_CREDENTIALS'),

        // Timeout por request en segundos (token y messages:send): nunca debe colgar un worker del relay.
        'timeout' => (int) env('FCM_TIMEOUT', 10),
    ],

    // Canal email transaccional. Sale por el mailer de Laravel (sendmail nativo del host).
    'email' => [
        'mailer' => env('NOTIFICATIONS_EMAIL_MAILER'),
        'from_address' => env('NOTIFICATIONS_EMAIL_FROM', 'no-reply@dismac.test'),
        'from_name' => env('NOTIFICATIONS_EMAIL_FROM_NAME', 'DisTrack'),
    ],

    // Canal Telegram sobre la Bot API (sendMessage/sendPhoto).
    'telegram' => [
        'endpoint' => env('TELEGRAM_ENDPOINT', 'https://api.telegram.org'),

        // Token del bot (de @BotFather). Sin él, el canal no envía.
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),

        'timeout' => (int) env('TELEGRAM_TIMEOUT', 5),
    ],

    // Canal SMS de respaldo crítico, con tope mensual (P1-NOT-05 / F0-FIRE-04). Habla por un gateway de
    // SMS open-source y self-host (android-sms-gateway / Jasmin / Kannel), NO un SaaS de pago.
    'sms' => [
        // URL del endpoint de envío del gateway open-source (HTTP). Sin ella, el canal no envía.
        'url' => env('SMS_GATEWAY_URL'),

        // Auth del gateway: Basic (android-sms-gateway usa usuario/clave) o Bearer token. Opcionales.
        'username' => env('SMS_GATEWAY_USERNAME'),
        'password' => env('SMS_GATEWAY_PASSWORD'),
        'token' => env('SMS_GATEWAY_TOKEN'),

        // Remitente/sender id, cuando el gateway lo respeta.
        'sender' => env('NOTIFICATIONS_SMS_SENDER', 'Dismac'),

        // Tope de SMS por mes: protege el presupuesto. 0 = SMS deshabilitado.
        'monthly_cap' => (int) env('NOTIFICATIONS_SMS_MONTHLY_CAP', 2000),

        'timeout' => (int) env('SMS_GATEWAY_TIMEOUT', 5),
    ],

    // Canal WhatsApp (OLA V / F8a): un canal más de la mensajería del cliente. No entra en la cascada por
    // defecto (es opcional; se activa por regla en el admin). El proveedor es pluggable y se elige en
    // runtime: Cloud API (Meta) si hay `phone_number_id`; self-host (WAHA / whatsapp-web.js / API Business
    // on-premise) si solo hay `url`. Todo con defaults nulos/vacíos: sin credenciales, el canal no envía
    // (lanza con mensaje claro; no rompe el boot ni un docker nuevo).
    'whatsapp' => [
        // --- Cloud API (Meta/WhatsApp Business) ---
        // Base de la Graph API (sin barra final). Default: la Graph API pública.
        'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com/v21.0'),

        // Id del número emisor del Cloud API. Si está presente, se usa el Cloud API. Sin él (y sin `url`),
        // el canal no envía.
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

        // Token de acceso: Bearer del Cloud API, o Bearer del gateway self-host si este lo exige.
        'token' => env('WHATSAPP_TOKEN'),

        // --- Self-host (WAHA / whatsapp-web.js / API Business on-premise) ---
        // URL del endpoint de envío del gateway self-host (HTTP). Se usa solo si NO hay `phone_number_id`.
        'url' => env('WHATSAPP_GATEWAY_URL'),

        // Auth del gateway self-host: Basic (usuario/clave) o el Bearer `token` de arriba. Opcionales.
        'username' => env('WHATSAPP_GATEWAY_USERNAME'),
        'password' => env('WHATSAPP_GATEWAY_PASSWORD'),

        // Timeout por request en segundos: nunca debe colgar un worker del relay.
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 5),
    ],

    // Señal de tiempo real de la pantalla de notificaciones de la app (`notifications.updated` por el canal
    // privado de cada usuario). Solo emite si hay transporte de sockets (BROADCAST_CONNECTION distinto de
    // null/log); con los valores por defecto funciona en cualquier entorno.
    'realtime' => [
        // Ventana anti-ráfaga en segundos: varios cambios seguidos se avisan una sola vez.
        'debounce_seconds' => (int) env('NOTIFICATIONS_REALTIME_DEBOUNCE', 3),

        // Roles (valores de user_roles.role, separados por coma) a los que se avisa cuando cambia el log
        // global. `*` = cualquier usuario con algún rol.
        'audience_roles' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('NOTIFICATIONS_REALTIME_ROLES', '*')),
        ))),

        // Tope duro de destinatarios por aviso del log.
        'max_recipients' => (int) env('NOTIFICATIONS_REALTIME_MAX_RECIPIENTS', 2000),
    ],

    // Contenido rico: collage de imágenes de producto para push (FCM) y Telegram, y listado
    // con imágenes para el email.
    'rich_content' => [
        // Disco de Laravel donde se guarda el PNG del collage (local en dev, s3 en producción).
        'collage_disk' => env('NOTIFICATIONS_COLLAGE_DISK', 'public'),

        // Carpeta dentro del disco.
        'collage_directory' => env('NOTIFICATIONS_COLLAGE_DIR', 'collages'),

        // Timeout por descarga de imagen de producto al armar el collage (segundos).
        'image_timeout' => (int) env('NOTIFICATIONS_IMAGE_TIMEOUT', 5),

        // Imagen placeholder cuando una línea del pedido no trae imagen (null = sin imagen).
        'placeholder_url' => env('NOTIFICATIONS_PRODUCT_PLACEHOLDER'),

        // Habilita el collage con GD en los push. Si GD no está cargado, cae a push sin imagen igual.
        'collage_enabled' => (bool) env('NOTIFICATIONS_COLLAGE_ENABLED', true),
    ],
];
