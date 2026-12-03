<?php

namespace App\Console\Commands;

use App\Truco\BotArena;
use App\Truco\BotLevel;
use App\Truco\BotStyle;
use Illuminate\Console\Command;

/** Simula partidas entre níveis de bots e mostra quem ganha mais. */
class SimulateBots extends Command
{
    protected $signature = 'truco:simular
        {--partidas=100 : Partidas por confronto}
        {--amostras=120 : Distribuições imaginadas pelo bot difícil em cada decisão}
        {--seed=1 : Primeira semente (para repetir os mesmos resultados)}
        {--estilos : Compara os estilos de jogo (blefador, conservador...) em vez dos níveis}
        {--nivel=medio : Nível dos bots ao comparar estilos (facil, medio, dificil)}';

    protected $description = 'Põe os bots a jogar entre si e mostra as taxas de vitória por nível ou por estilo';

    public function handle(): int
    {
        $matches = max(2, (int) $this->option('partidas'));
        $arena = new BotArena((int) $this->option('amostras'));
        $seed = (int) $this->option('seed');

        if ($this->option('estilos')) {
            return $this->styles($arena, $matches, $seed);
        }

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

    /** Cada estilo contra bots equilibrados do mesmo nível, com o que fez em jogo. */
    private function styles(BotArena $arena, int $matches, int $seed): int
    {
        $level = BotLevel::tryFrom((string) $this->option('nivel'));
        if ($level === null) {
            $this->error('Nível inválido. Usa: '.implode(', ', BotLevel::values()));

            return self::FAILURE;
        }

        $pct = fn (int $part, int $total) => $total === 0 ? '—' : round(100 * $part / $total).'%';

        $rows = [];
        foreach (BotStyle::cases() as $style) {
            $start = microtime(true);
            $s = $arena->profile($level, $style, $matches, $seed);
            $rows[] = [
                $style->label(),
                $pct($s['wins'], $s['matches']),
                round(100 * $s['truco'] / max($s['hands'], 1)).' por 100 mãos',
                $pct($s['bluff'], $s['truco']),
                $pct($s['run'], $s['answers']),
                $pct($s['raise'], $s['answers']),
                $pct($s['elevenPlay'], $s['eleven']),
                round(microtime(true) - $start, 1).' s',
            ];
        }

        $this->info("Estilos no nível {$level->label()}, cada um contra bots equilibrados ({$matches} partidas):");
        $this->table(['Estilo', 'Vitórias', 'Pede truco', 'Com mão fraca', 'Corre', 'Aumenta', 'Joga a de onze', 'Tempo'], $rows);
        $this->line('"Com mão fraca" é a parte dos pedidos de truco feitos com jogo fraco (blefe).');

        return self::SUCCESS;
    }
}
