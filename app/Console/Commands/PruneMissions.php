<?php

namespace App\Console\Commands;

use App\Progression\ProgressionService;
use Illuminate\Console\Command;

/** Apaga as missões diárias antigas (corre todos os dias pela tarefa agendada). */
class PruneMissions extends Command
{
    protected $signature = 'truco:limpar-missoes';

    protected $description = 'Apaga missões diárias com mais dias do que o configurado';

    public function handle(ProgressionService $progression): int
    {
        $this->info('Missões apagadas: '.$progression->pruneMissions());

        return self::SUCCESS;
    }
}
