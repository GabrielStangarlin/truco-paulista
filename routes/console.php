<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Progressão: apaga as missões diárias antigas, de madrugada em Lisboa.
// Precisa do serviço "scheduler" (php artisan schedule:work) a correr em produção.
Schedule::command('truco:limpar-missoes')
    ->dailyAt('04:30')
    ->timezone(config('truco_progressao.timezone'))
    ->withoutOverlapping();
