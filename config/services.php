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

    // Google Business Profile (avaliações). As credenciais OAuth são de cada empresa (Painel MarkCel).
    'google' => [
        'oauth' => env('GOOGLE_OAUTH_URL', 'https://accounts.google.com/o/oauth2/v2/auth'),
        'token' => env('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
        'usuario' => env('GOOGLE_USERINFO_URL', 'https://www.googleapis.com/oauth2/v2/userinfo'),
        'contas' => env('GOOGLE_CONTAS_URL', 'https://mybusinessaccountmanagement.googleapis.com/v1'),
        'locais' => env('GOOGLE_LOCAIS_URL', 'https://mybusinessbusinessinformation.googleapis.com/v1'),
        'avaliacoes' => env('GOOGLE_AVALIACOES_URL', 'https://mybusiness.googleapis.com/v4'),
    ],

    // A API de provisionamento dos sistemas (Etapa 2): o tempo de cada chamada e a espera da
    // criação assíncrona (o Encorpus prepara a clínica em segundo plano).
    'ecossistema' => [
        'timeout' => (int) env('ECOSSISTEMA_TIMEOUT', 15),
        'espera_da_criacao' => (int) env('ECOSSISTEMA_ESPERA_DA_CRIACAO', 180),
        'intervalo_da_espera' => (int) env('ECOSSISTEMA_INTERVALO_DA_ESPERA', 3),
        // Converter e desconverter em demonstração: até quanto esperar a base ou o zerar no sistema
        // (abaixo do tempo da fila, 900 s; passou, "Tentar de novo" volta a esperar a mesma tarefa).
        'espera_da_tarefa' => (int) env('ECOSSISTEMA_ESPERA_DA_TAREFA', 840),
        // Só para desenvolvimento: "nome=endereço,..." atende um nome por outro endereço, mantendo o
        // cabeçalho Host (o curl manda todo *.localhost para o próprio contêiner).
        'redirecionar_nomes' => (string) env('ECOSSISTEMA_REDIRECIONAR_NOMES', ''),
        // O código do Conectus em Sistemas: onde ficam os dados de Suporte e Enfeites e o painel
        // do Conectus (as telas que eram do Painel MarkCel).
        'conectus' => (string) env('ECOSSISTEMA_CODIGO_DO_CONECTUS', 'conectus'),
    ],

];
