<?php

namespace App\Truco;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Põe bots de níveis (e estilos) diferentes a jogar partidas completas entre
 * si, para medir se os níveis e os estilos estão bem afinados.
 */
final class BotArena
{
    public function __construct(private readonly int $samples = 120) {}

    /**
     * Joga uma partida: a equipa 0 (lugares 0 e 2) com $teamA, a equipa 1 com $teamB.
     *
     * @return int equipa vencedora
     */
    public function match(BotLevel $teamA, BotLevel $teamB, int $seed, BotStyle $styleA = BotStyle::Equilibrado, BotStyle $styleB = BotStyle::Equilibrado): int
    {
        $game = TrucoGame::start(seed: $seed, dealer: $seed % TrucoGame::SEATS);
        $bot = new Bot(new Randomizer(new Mt19937($seed)), $this->samples);

        $moves = 0;
        while ($game->status === 'playing') {
            $seat = $game->actingSeats()[0];
            $move = TrucoGame::team($seat) === 0
                ? $bot->decide($game, $seat, $teamA, $styleA)
                : $bot->decide($game, $seat, $teamB, $styleB);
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
    public function series(BotLevel $level, BotLevel $opponent, int $matches, int $firstSeed = 1, BotStyle $style = BotStyle::Equilibrado, BotStyle $opponentStyle = BotStyle::Equilibrado): int
    {
        $wins = 0;
        for ($i = 0; $i < $matches; $i++) {
            $seed = $firstSeed + $i;
            if ($i % 2 === 0) {
                $wins += $this->match($level, $opponent, $seed, $style, $opponentStyle) === 0 ? 1 : 0;
            } else {
                $wins += $this->match($opponent, $level, $seed, $opponentStyle, $style) === 1 ? 1 : 0;
            }
        }

        return $wins;
    }

    /**
     * Mede como um estilo joga: a equipa 0 com $style contra a equipa 1
     * equilibrada, do mesmo nível, trocando de lado a cada partida.
     *
     * @return array{wins:int, matches:int, hands:int, truco:int, bluff:int, answers:int, run:int, raise:int, eleven:int, elevenPlay:int}
     */
    public function profile(BotLevel $level, BotStyle $style, int $matches, int $firstSeed = 1): array
    {
        $stats = ['wins' => 0, 'matches' => $matches, 'hands' => 0, 'truco' => 0, 'bluff' => 0, 'answers' => 0, 'run' => 0, 'raise' => 0, 'eleven' => 0, 'elevenPlay' => 0];

        for ($i = 0; $i < $matches; $i++) {
            $seed = $firstSeed + $i;
            $styleTeam = $i % 2;
            $game = TrucoGame::start(seed: $seed, dealer: $seed % TrucoGame::SEATS);
            $bot = new Bot(new Randomizer(new Mt19937($seed)), $this->samples);

            $moves = 0;
            while ($game->status === 'playing') {
                $seat = $game->actingSeats()[0];
                $mine = TrucoGame::team($seat) === $styleTeam;
                $move = $bot->decide($game, $seat, $level, $mine ? $style : BotStyle::Equilibrado);

                if ($mine) {
                    $view = BotView::fromGame($game, $seat);
                    if ($view->can('eleven_play')) {
                        $stats['eleven']++;
                        $stats['elevenPlay'] += $move['action'] === 'eleven_play' ? 1 : 0;
                    } elseif ($view->can('accept')) {
                        $stats['answers']++;
                        $stats['run'] += $move['action'] === 'run' ? 1 : 0;
                        $stats['raise'] += $move['action'] === 'raise' ? 1 : 0;
                    } elseif ($move['action'] === 'truco') {
                        $stats['truco']++;
                        // Pedido com jogo fraco: conta como blefe.
                        $stats['bluff'] += $bot->handPower($view->myCards, $view->manilha) < 0.45 ? 1 : 0;
                    }
                }

                $hand = $game->handNumber;
                $game->apply($seat, $move['action'], $move['card'] ?? null);
                if ($game->handNumber !== $hand || $game->status !== 'playing') {
                    $stats['hands']++;
                }

                if (++$moves > 5000) {
                    throw new TrucoException('A partida não termina.');
                }
            }

            $stats['wins'] += $game->winnerTeam === $styleTeam ? 1 : 0;
        }

        return $stats;
    }
}
