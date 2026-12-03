<?php

namespace App\Console\Commands;

use App\Truco\BotArena;
use App\Truco\BotLevel;
use Illuminate\Console\Command;

/** Simula partidas entre níveis de bots e mostra quem ganha mais. */
class SimulateBots extends Command
{
    protected $signature = 'truco:simular
        {--partidas=100 : Partidas por confronto}
        {--amostras=120 : Distribuições imaginadas pelo bot difícil em cada decisão}
        {--seed=1 : Primeira semente (para repetir os mesmos resultados)}';

    protected $description = 'Põe os bots fácil, médio e difícil a jogar entre si e mostra as taxas de vitória';

    public function handle(): int
    {
        $matches = max(2, (int) $this->option('partidas'));
        $arena = new BotArena((int) $this->option('amostras'));
        $seed = (int) $this->option('seed');

        $pairs = [
            [BotLevel::Medio, BotLevel::Facil],
            [BotLevel::Dificil, BotLevel::Facil],
            [BotLevel::Dificil, BotLevel::Medio],
        ];

        $rows = [];
        foreach ($pairs as [$level, $opponent]) {
            $start = microtime(true);
            $wins = $arena->series($level, $opponent, $matches, $seed);
            $rows[] = [
                "{$level->label()} contra {$opponent->label()}",
                $matches,
                $wins.' ('.round(100 * $wins / $matches).'%)',
                round(microtime(true) - $start, 1).' s',
            ];
        }

        $this->table(['Confronto', 'Partidas', 'Vitórias do primeiro', 'Tempo'], $rows);
        $this->line('Cada equipa joga metade das partidas de cada lado da mesa.');

        return self::SUCCESS;
    }
}
