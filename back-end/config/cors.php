<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => [
        'api/*',
        'web/*',
        'config/*',
        'environment-config',
        'logout',
        'sanctum/csrf-cookie'
    ],

    'allowed_methods' => ['*'],

    /*
    | Com supports_credentials = true, nunca use '*': a origem seria refletida
    | e qualquer site poderia fazer requisições autenticadas. Liste as origens
    | (separadas por vírgula) em CORS_ALLOWED_ORIGINS; se vazio, vale a
    | origem de APP_URL e, com APP_ENV=local, também http://localhost e
    | http://localhost:4200. Padrões regex (ex.: extensões) em
    | CORS_ALLOWED_ORIGINS_PATTERNS.
    */
    'allowed_origins' => \App\Support\Security\CorsOrigins::origins(env('CORS_ALLOWED_ORIGINS'), env('APP_URL'), env('APP_ENV')),

    'allowed_origins_patterns' => \App\Support\Security\CorsOrigins::patterns(env('CORS_ALLOWED_ORIGINS_PATTERNS')),

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
