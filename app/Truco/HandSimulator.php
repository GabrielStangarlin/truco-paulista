<?php

namespace App\Truco;

use Random\Randomizer;

/**
 * Estima a probabilidade de a equipa de um bot ganhar a mão em curso.
 *
 * Funciona como um jogador experiente que "faz contas de cabeça": parte do
 * que vê (BotView), imagina muitas distribuições possíveis das cartas que
 * não conhece e joga o resto da mão em cada uma com uma estratégia simples.
 * A percentagem de mãos ganhas é a estimativa.
 */
final class HandSimulator
{
    /** @var array<string,int> força de cada carta nesta mão */
    private array $strengths = [];

    public function __construct(private readonly Randomizer $random) {}

    /**
     * Distribuições possíveis das cartas escondidas, coerentes com o que o bot sabe.
     * Cada amostra dá as forças das cartas de cada lugar, da mais fraca para a mais forte.
     *
     * @return list<array<int, list<int>>>
     */
    public function sampleDeals(BotView $view, int $samples): array
    {
        $this->strengths = [];
        foreach (Card::fullDeck() as $code) {
            $this->strengths[$code] = Card::fromCode($code)->strength($view->manilha);
        }

        $pool = array_values(array_diff(array_keys($this->strengths), $view->knownCards()));
        $partner = $view->partner();

        $deals = [];
        for ($i = 0; $i < $samples; $i++) {
            $shuffled = $this->random->shuffleArray($pool);
            $offset = 0;
            $hands = [];
            for ($seat = 0; $seat < TrucoGame::SEATS; $seat++) {
                if ($seat === $view->seat) {
                    $cards = $view->myCards;
                } elseif ($seat === $partner && $view->partnerCards !== null) {
                    $cards = $view->partnerCards;
                } else {
                    $cards = array_slice($shuffled, $offset, $view->cardCounts[$seat]);
                    $offset += $view->cardCounts[$seat];
                }
                $hands[$seat] = $this->sorted($cards);
            }
            $deals[] = $hands;
        }

        return $deals;
    }

    /**
     * Percentagem de mãos ganhas (empate conta meia) nas distribuições dadas.
     * $firstCard obriga o bot a começar por essa carta (aberta ou coberta).
     */
    public function winRate(BotView $view, array $deals, ?string $firstCard = null, bool $covered = false): float
    {
        if ($deals === []) {
            return 0.5;
        }

        $results = array_column($view->rounds, 'winnerTeam');
        $table = [];
        foreach ($view->table as $play) {
            $table[] = [$play['seat'], $play['covered'] ? TrucoGame::COVERED_STRENGTH : $this->strengths[$play['card']]];
        }

        $forced = null;
        if ($firstCard !== null) {
            $forced = [$this->strengths[$firstCard], $covered];
        }

        $team = $view->team();
        $points = 0.0;
        foreach ($deals as $hands) {
            $winner = $this->playout($hands, $results, $table, $view->turn, $view->seat, $forced);
            $points += $winner === null ? 0.5 : ($winner === $team ? 1.0 : 0.0);
        }

        return $points / count($deals);
    }

    /** Joga o resto da mão numa distribuição e devolve a equipa vencedora (null se ninguém pontua). */
    private function playout(array $hands, array $results, array $table, int $turn, int $me, ?array $forced): ?int
    {
        while (true) {
            if (count($table) === TrucoGame::SEATS) {
                $best = max(array_column($table, 1));
                $leader = null;
                $teams = [];
                foreach ($table as [$seat, $s]) {
                    if ($s === $best) {
                        $leader ??= $seat;
                        $teams[TrucoGame::team($seat)] = true;
                    }
                }
                $results[] = count($teams) === 1 ? TrucoGame::team($leader) : null;

                $winner = TrucoGame::handWinnerFromRounds($results);
                if ($winner !== false) {
                    return $winner;
                }
                $table = [];
                $turn = $leader;
            }

            $hand = $hands[$turn];
            if ($hand === []) {
                $winner = TrucoGame::handWinnerFromRounds(array_pad($results, 3, null));

                return $winner === false ? null : $winner;
            }

            if ($forced !== null && $turn === $me) {
                [$strength, $covered] = $forced;
                $index = array_search($strength, $hand, true);
                $played = $covered ? TrucoGame::COVERED_STRENGTH : $strength;
                $forced = null;
            } else {
                $index = self::policy($hand, $table, $turn, count($results));
                $played = $hand[$index];
            }

            array_splice($hand, $index, 1);
            $hands[$turn] = $hand;
            $table[] = [$turn, $played];
            $turn = TrucoGame::next($turn);
        }
    }

    /**
     * Estratégia simples usada na simulação para todos os jogadores.
     *
     * @param  list<int>  $hand  forças ordenadas da mais fraca para a mais forte
     */
    public static function policy(array $hand, array $table, int $seat, int $roundIndex): int
    {
        $last = count($hand) - 1;

        if ($table === []) {
            return $roundIndex === 0 && count($hand) === 3 ? 1 : $last;
        }

        $best = null;
        $bestSeat = null;
        foreach ($table as [$s, $strength]) {
            if ($best === null || $strength > $best) {
                $best = $strength;
                $bestSeat = $s;
            }
        }

        if (TrucoGame::team($bestSeat) === TrucoGame::team($seat)) {
            return 0; // o parceiro está a ganhar: guarda as boas
        }

        foreach ($hand as $i => $strength) {
            if ($strength > $best) {
                return $i; // a mais fraca que ganha
            }
        }

        return 0;
    }

    /** @return list<int> */
    private function sorted(array $cards): array
    {
        $values = array_map(fn ($c) => $this->strengths[$c], $cards);
        sort($values);

        return $values;
    }
}
