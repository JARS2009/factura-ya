<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Administrador del panel central
    |--------------------------------------------------------------------------
    |
    | Credenciales que usa `php artisan db:seed` para crear el primer
    | administrador de la plataforma. En producción la contraseña es obligatoria.
    |
    */

    'admin' => [
        'email' => env('CENTRAL_ADMIN_EMAIL', 'admin@'.env('CENTRAL_DOMAIN', 'factura.johan')),
        'password' => env('CENTRAL_ADMIN_PASSWORD'),
    ],
];
