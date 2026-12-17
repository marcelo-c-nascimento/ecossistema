<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup
    |--------------------------------------------------------------------------
    |
    | O backup do banco e de storage/app (ecossistema:backup), o mesmo esquema do Conectus: restic no
    | Backblaze B2. Sem RESTIC_REPOSITORY, não é agendado. RESTIC_PASSWORD e as chaves do Backblaze
    | (AWS_ACCESS_KEY_ID e AWS_SECRET_ACCESS_KEY) o restic lê direto do ambiente do contêiner. Às 4h
    | no fuso do backup, depois do Encorpus e do Conectus (o mesmo servidor).
    |
    */
    'backup' => [
        'repositorio' => env('RESTIC_REPOSITORY'),
        'horario' => env('ECOSSISTEMA_BACKUP_AS', '04:00'),
        'fuso' => env('ECOSSISTEMA_FUSO_DO_BACKUP', 'America/Sao_Paulo'),
        'diarios' => (int) env('ECOSSISTEMA_BACKUP_DIARIOS', 14),
        'semanais' => (int) env('ECOSSISTEMA_BACKUP_SEMANAIS', 8),
        'mensais' => (int) env('ECOSSISTEMA_BACKUP_MENSAIS', 12),
        // O Início avisa "atrasado" quando o último backup que deu certo (do Ecossistema ou do
        // Conectus, ambos diários) passou deste tanto de horas.
        'atraso_em_horas' => (int) env('ECOSSISTEMA_BACKUP_ATRASO_EM_HORAS', 26),
    ],

];
