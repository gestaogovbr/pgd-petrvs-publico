<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Google OAuth Configuration
    |--------------------------------------------------------------------------
    |
    | GOOGLE_CLIENT_ID é obrigatório no .env quando o login Google está
    | habilitado (PETRVS_LOGIN_GSUIT). O back-end rejeita ID tokens cuja
    | audiência (aud) seja diferente deste valor. Se estiver vazio, o login
    | Google é recusado. Em CI e testes, pode permanecer vazio.
    |
    */
    'client_id' => env('GOOGLE_CLIENT_ID', ''),
];