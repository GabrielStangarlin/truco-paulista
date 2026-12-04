<?php

use App\Matchmaking\MatchmakingService;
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

// Fila automática: junta pessoas em mesas a cada 2 s (precisa de "php artisan schedule:work").
Schedule::call(fn () => app(MatchmakingService::class)->tick())
    ->everyTwoSeconds()
    ->name('fila-automatica')
    ->withoutOverlapping(1);
