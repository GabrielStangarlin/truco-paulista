<?php

namespace App\Truco;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Põe bots de níveis diferentes a jogar partidas completas entre si,
 * para medir se os níveis estão bem afinados.
 */
final class BotArena
{
    public function __construct(private readonly int $samples = 120) {}

    /**
     * Joga uma partida: a equipa 0 (lugares 0 e 2) com $teamA, a equipa 1 com $teamB.
     *
     * @return int equipa vencedora
     */
    public function match(BotLevel $teamA, BotLevel $teamB, int $seed): int
    {
        $game = TrucoGame::start(seed: $seed, dealer: $seed % TrucoGame::SEATS);
        $bot = new Bot(new Randomizer(new Mt19937($seed)), $this->samples);

        $moves = 0;
        while ($game->status === 'playing') {
            $seat = $game->actingSeats()[0];
            $move = $bot->decide($game, $seat, TrucoGame::team($seat) === 0 ? $teamA : $teamB);
            $game->apply($seat, $move['action'], $move['card'] ?? null);

            if (++$moves > 5000) {
                throw new TrucoException('A partida não termina.');
            }
        }

        return $game->winnerTeam;
    }

    /**
     * Série de partidas, trocando de lado a cada partida para não haver vantagem.
     *
     * @return int partidas ganhas por $level
     */
    public function series(BotLevel $level, BotLevel $opponent, int $matches, int $firstSeed = 1): int
    {
        $wins = 0;
        for ($i = 0; $i < $matches; $i++) {
            $seed = $firstSeed + $i;
            if ($i % 2 === 0) {
                $wins += $this->match($level, $opponent, $seed) === 0 ? 1 : 0;
            } else {
                $wins += $this->match($opponent, $level, $seed) === 1 ? 1 : 0;
            }
        }

        return $wins;
    }
}
