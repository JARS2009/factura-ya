<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Consulta de DNI (RENIEC) y RUC (SUNAT).
    'apiperu' => [
        'url' => env('APIPERU_URL', 'https://apiperu.dev/api'),
        'token' => env('APIPERU_TOKEN'),
    ],

    // PSE Facturalo. El token de cuenta (user_sk_...) registra empresas y gestiona el Alta PSE.
    // Los tokens se guardan en el panel central (Configuración); el .env es solo el respaldo.
    'facturalo' => [
        'base_url' => env('FACTURALO_BASE_URL', 'https://api.facturalo.pe/api/v3'),
        'user_token' => env('FACTURALO_USER_TOKEN'),
    ],

    // Servicio de WhatsApp (un número para toda la plataforma). Su clave firma también los
    // mensajes que llegan al webhook. Se guarda en el panel central; el .env es el respaldo.
    'whatsapp' => [
        'url' => env('WHATSAPP_URL', 'http://whatsapp:3000'),
        'token' => env('WHATSAPP_TOKEN'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 90),
    ],

];
