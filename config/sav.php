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

];
