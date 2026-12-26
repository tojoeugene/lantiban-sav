<?php

use App\Console\Heartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tâches planifiées (Q82), exécutées dans le processus de `schedule:run` :
// `Schedule::command` enverrait leur sortie, donc leurs journaux, dans
// `/dev/null`. Sans `withoutOverlapping` : son verrou survivrait à un scheduler
// tué.
Schedule::call(function (): void {
    Heartbeat::beat(Heartbeat::SCHEDULER);
})->everyMinute()->name('sav:scheduler-heartbeat');

Schedule::call(function (): void {
    Artisan::call('sav:requeue-lost-work');
})->everyFiveMinutes()->name('sav:requeue-lost-work');

// Sauvegarde à 02:00 à Madagascar (Q81). Inscrite en dernier : elle dure, et les
// tâches d'avant sont alors déjà passées. Un passage manqué n'est pas rattrapé.
Schedule::call(function (): void {
    Artisan::call('sav:backup');
})->dailyAt('02:00')->timezone('Indian/Antananarivo')->name('sav:backup');
