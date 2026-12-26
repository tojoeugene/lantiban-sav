<?php

/*
 * Réglages métier de Lantiban SAV (socle d'architecture, conventions
 * « Configuration »). Les dates sont stockées en UTC (APP_TIMEZONE) et
 * affichées dans ce fuseau (INV-5).
 */

return [

    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Indian/Antananarivo'),

    /*
     * Adresse publique de base des webhooks Telegram (Q37) : le webhook de
     * chaque bot est `{base}/webhooks/telegram/{id du bot}`. Vide : APP_URL.
     * Le secret du webhook est propre à chaque bot, en base, jamais ici.
     */
    'telegram' => [
        'webhook_base_url' => env('TELEGRAM_WEBHOOK_BASE_URL') ?: env('APP_URL'),
    ],

    /*
     * Fichiers reçus (Q47) : limite de taille en Mo (1 Mo = 1 048 576 octets).
     * Le dossier de stockage se règle dans le disque « attachments » (config/filesystems.php).
     */
    'attachments' => [
        'max_size_mb' => max(1, (int) env('ATTACHMENT_MAX_SIZE_MB', 20)),
    ],

    /*
     * Sauvegarde chiffrée par restic (Q81) : destination et clé de chiffrement,
     * plus les identifiants d'un stockage S3. Vides par défaut ; en production,
     * seul le service `scheduler` les reçoit.
     */
    'backup' => [
        'repository' => (string) env('RESTIC_REPOSITORY', ''),
        'password' => (string) env('RESTIC_PASSWORD', ''),
        's3_access_key_id' => (string) env('AWS_ACCESS_KEY_ID', ''),
        's3_secret_access_key' => (string) env('AWS_SECRET_ACCESS_KEY', ''),
    ],

    /*
     * Préfixe des numéros de ticket (Q13, R28) : « SAV-000124 ». Vide : SAV.
     * Changer le préfixe ne renumérote aucun ticket (Q55 §4). 1 à 16 majuscules
     * ou chiffres (la colonne ticket_number tient 32 caractères) ; tout autre
     * réglage retombe sur SAV.
     */
    'ticket_number_prefix' => preg_match('/^[A-Z0-9]{1,16}$/', trim((string) env('TICKET_NUMBER_PREFIX', ''))) === 1
        ? trim((string) env('TICKET_NUMBER_PREFIX', ''))
        : 'SAV',

];
