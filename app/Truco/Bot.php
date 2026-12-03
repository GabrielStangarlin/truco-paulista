<?php

namespace App\Truco;

use Random\Randomizer;

/**
 * Bot simples e previsível para preencher lugares vazios.
 *
 * Joga como um jogador normal: só vê as próprias cartas (e as do parceiro na
 * mão de onze, como manda a regra) e usa as mesmas ações que um humano.
 */
final class Bot
{
    public function __construct(private readonly Randomizer $random = new Randomizer) {}

    /**
     * Decide a próxima ação do bot sentado em $seat.
     *
     * @return array{action:string, card?:string}|null
     */
    public function decide(TrucoGame $game, int $seat): ?array
    {
        $actions = $game->availableActions($seat);
        if ($actions === []) {
            return null;
        }

        $hand = $game->hand;
        $manilha = $hand['manilha'];
        $myCards = $hand['hands'][$seat];
        $strength = $this->handPower($myCards, $manilha);

        if (in_array('eleven_play', $actions, true)) {
            $partner = ($seat + 2) % TrucoGame::SEATS;
            $teamPower = max($strength, $this->handPower($hand['hands'][$partner], $manilha));

            return ['action' => $teamPower >= 0.55 ? 'eleven_play' : 'eleven_run'];
        }

        if (in_array('accept', $actions, true)) {
            return ['action' => $this->answerRaise($game, $seat, $strength)];
        }

        if (in_array('truco', $actions, true) && $this->shouldAskTruco($game, $seat, $strength)) {
            return ['action' => 'truco'];
        }

        return $this->chooseCard($game, $seat, in_array('cover', $actions, true));
    }

    /** Força média das cartas na mão, de 0 (só 4) a 1 (só manilhas). */
    public function handPower(array $cards, string $manilha): float
    {
        if ($cards === []) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($cards as $code) {
            $s = Card::fromCode($code)->strength($manilha);
            $total += $s >= 100 ? 0.85 + ($s - 100) * 0.05 : $s / 12;
        }

        return $total / count($cards);
    }

    private function roundsBalance(TrucoGame $game, int $seat): int
    {
        $team = TrucoGame::team($seat);
        $balance = 0;
        foreach ($game->hand['rounds'] as $round) {
            if ($round['winnerTeam'] === $team) {
                $balance++;
            } elseif ($round['winnerTeam'] !== null) {
                $balance--;
            }
        }

        return $balance;
    }

    private function answerRaise(TrucoGame $game, int $seat, float $strength): string
    {
        $confidence = $strength + 0.2 * $this->roundsBalance($game, $seat);
        $to = $game->hand['pending']['to'];

        // Quanto mais alto o pedido, mais confiança é precisa.
        $needed = 0.45 + ($to - 3) * 0.02;

        if ($confidence >= 0.8 && $to < TrucoGame::TARGET && $this->random->getInt(1, 100) <= 40) {
            return 'raise';
        }

        return $confidence >= $needed ? 'accept' : 'run';
    }

    private function shouldAskTruco(TrucoGame $game, int $seat, float $strength): bool
    {
        $confidence = $strength + 0.2 * $this->roundsBalance($game, $seat);

        // Um pouco de blefe de vez em quando.
        if ($this->random->getInt(1, 100) <= 5) {
            return true;
        }

        return $confidence >= 0.75 && $this->random->getInt(1, 100) <= 60;
    }

    /**
     * Escolhe a carta. Quando já não dá para ganhar a vaza, joga a mais
     * fraca coberta (se puder) para não mostrar o jogo aos adversários.
     *
     * @return array{action:string, card:string}
     */
    private function chooseCard(TrucoGame $game, int $seat, bool $canCover): array
    {
        $manilha = $game->hand['manilha'];
        $cards = $game->hand['hands'][$seat];
        usort($cards, fn ($a, $b) => Card::fromCode($a)->strength($manilha) <=> Card::fromCode($b)->strength($manilha));

        $weakest = $cards[0];
        $strongest = $cards[count($cards) - 1];
        $table = $game->hand['table'];

        if ($table === []) {
            // A abrir a vaza: na primeira, puxa com força média; depois joga a mais forte para fechar.
            $card = $game->hand['rounds'] === [] ? $cards[intdiv(count($cards), 2)] : $strongest;

            return ['action' => 'play', 'card' => $card];
        }

        $best = null;
        foreach ($table as $play) {
            $s = TrucoGame::playStrength($play, $manilha);
            if ($best === null || $s > $best['strength']) {
                $best = ['strength' => $s, 'seat' => $play['seat']];
            }
        }

        // O parceiro já está a ganhar: guarda as cartas boas.
        if (TrucoGame::team($best['seat']) === TrucoGame::team($seat)) {
            return ['action' => 'play', 'card' => $weakest];
        }

        foreach ($cards as $card) {
            if (Card::fromCode($card)->strength($manilha) > $best['strength']) {
                return ['action' => 'play', 'card' => $card]; // a carta mais fraca que ainda ganha
            }
        }

        // Não ganha: descarta a mais fraca, coberta quando a regra deixa.
        return ['action' => $canCover ? 'cover' : 'play', 'card' => $weakest];
    }
}
