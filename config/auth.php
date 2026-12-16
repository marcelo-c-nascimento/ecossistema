<?php

use App\Models\Usuario;

return [
    /*
    | Só a equipe da MarkCel entra no Ecossistema: um guard só (web), com os usuários da
    | tabela usuarios. Verificação em duas etapas obrigatória (App\Http\Middleware\ExigirDoisFatores).
    */
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'usuarios'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'usuarios',
        ],
    ],

    'providers' => [
        'usuarios' => [
            'driver' => 'eloquent',
            'model' => Usuario::class,
        ],
    ],

    'passwords' => [
        'usuarios' => [
            'provider' => 'usuarios',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            // O convite de um usuário novo usa o mesmo link: vale por 3 dias.
            'expire' => 60 * 24 * 3,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),
];
