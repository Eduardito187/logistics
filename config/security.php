<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Seguridad y privacidad (Track J del roadmap 2026)
|--------------------------------------------------------------------------
|
| Configuración del barrido ESTÁTICO de fugas de PII en las respuestas públicas
| (J1). El comando `logistics:security:pii-scan` LEE `openapi/v1.yaml` y, para los
| schemas públicos/anónimos (el seguimiento público, que abre cualquiera con el
| enlace y sin autenticarse), verifica que sus propiedades estén en una ALLOWLIST.
| No modifica el contrato: solo lo lee.
|
| El enfoque es allowlist + heurística, pensado para CI y SIN falsos positivos
| ruidosos: una propiedad allowlisteada nunca alarma; una propiedad NUEVA (fuera
| de la allowlist) alarma (exit != 0) SOLO si su nombre parece PII según los
| patrones de abajo; si no parece PII, queda como aviso informativo (exit 0) para
| recordar actualizar la allowlist. Así el contrato puede crecer sin romper CI,
| pero una fuga real de PII (email, teléfono, nombre, dirección, documento, o la
| lat/lng exacta del cliente) frena el pipeline.
|
| Envs (ver .env.example):
|   PII_SCAN_OPENAPI_PATH   ruta al contrato OpenAPI a auditar (default openapi/v1.yaml)
|
*/

return [

    'pii_scan' => [
        // Contrato OpenAPI a auditar. Default: el del repo. Se puede apuntar a otro para pruebas.
        'openapi_path' => env('PII_SCAN_OPENAPI_PATH', base_path('openapi/v1.yaml')),

        // Schemas públicos/anónimos cuya superficie se audita (components.schemas.<nombre>). Empezamos por
        // el seguimiento público; sumar aquí cualquier schema que se sirva a un cliente no autenticado.
        'public_schemas' => [
            'PublicTracking',
            'PublicTrackingEtaWindow',
        ],

        // Propiedades permitidas por schema. TODO lo que esté acá es seguro por decisión explícita; lo que
        // NO esté y parezca PII (ver `pii_patterns`) hace fallar el barrido. Mantener en sync con el contrato
        // es parte de revisar un cambio en un schema público: si agregás un campo público, agregalo acá.
        'allowlist' => [
            'PublicTracking' => [
                'status',
                'remaining_stops',
                'route_position',
                'eta',
                // Posición del CAMIÓN (no del cliente): la lat/lng de last_position es la del vehículo en
                // ruta, dato operativo público del seguimiento, no PII del destinatario.
                'last_position',
                'position_is_live',
                'stops_message',
                'at_store_at',
                'ready_for_pickup',
                'status_label',
                'eta_window',
                'eta_source',
            ],
            'PublicTrackingEtaWindow' => [
                'from',
                'to',
            ],
        ],

        // Patrones (regex, case-insensitive, sin delimitadores) de nombres de propiedad que señalan PII. Si
        // una propiedad FUERA de la allowlist coincide con alguno, el barrido falla. Cubren los campos que el
        // tracking público jamás debe exponer del cliente: identidad, contacto, domicilio, documento y la
        // geolocalización exacta del destinatario.
        'pii_patterns' => [
            'email',
            'phone',
            'mobile',
            'whatsapp',
            'customer_?name',
            'recipient_?name',
            'full_?name',
            'first_?name',
            'last_?name',
            'address',
            'street',
            'document',
            '\bnit\b',
            '\bci\b',
            '\bdni\b',
            'tax_?id',
            // Coordenadas sueltas del cliente: una lat/lng al nivel de la raíz del schema público (la del
            // camión viaja anidada en last_position, que está allowlisteada). También variantes del cliente.
            'customer_?(lat|lng|lon)',
            'destination_?(lat|lng|lon)',
            '^lat$',
            '^lng$',
            '^lon$',
            '^latitude$',
            '^longitude$',
        ],
    ],

];
