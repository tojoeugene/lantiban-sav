<?php

/*
 * Réglages métier de Lantiban SAV (socle d'architecture, conventions
 * « Configuration »). Les dates sont stockées en UTC (APP_TIMEZONE) et
 * affichées dans ce fuseau (INV-5).
 */

return [

    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Indian/Antananarivo'),

];
