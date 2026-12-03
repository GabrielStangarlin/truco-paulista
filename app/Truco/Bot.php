<?php

namespace App\Truco;

use Random\Randomizer;

/**
 * Bots para preencher lugares vazios, em três níveis.
 *
 * Jogam como um jogador normal: decidem só a partir da BotView (as próprias
 * cartas, as do parceiro na mão de onze, a vira e o que está aberto na mesa)
 * e usam as mesmas ações que um humano.
 *
 * - Fácil: joga "à bruta". Gasta as cartas fortes, ignora o parceiro, aceita
 *   quase todos os truco e às vezes joga uma carta ao calhas.
 * - Médio: regras de bom senso. Guarda as cartas boas quando o parceiro já
 *   ganha a vaza, cobre cartas perdidas e pede truco com mão forte.
 * - Difícil: faz contas. Imagina muitas distribuições possíveis das cartas
 *   que não vê (HandSimulator) e escolhe a carta e a resposta ao truco com
 *   melhor hipótese, tendo em conta o placar. Faz bluff com conta e medida.
 *
 * Além do nível, cada bot tem um estilo (BotStyle): blefador, conservador,
 * analista, etc. O estilo mexe nos limiares para pedir, aceitar e blefar.
 */
final class Bot
{
    private readonly HandSimulator $simulator;

    /**
     * @param  int  $samples  distribuições imaginadas pelo bot difícil em cada decisão
     */
    public function __construct(
        private readonly Randomizer $random = new Randomizer,
        private readonly int $samples = 120,
    ) {
        $this->simulator = new HandSimulator($this->random);
    }

    /**
     * Decide a próxima ação do bot sentado em $seat.
     *
     * @return array{action:string, card?:string}|null
     */
    public function decide(TrucoGame $game, int $seat, BotLevel $level = BotLevel::Medio, BotStyle $style = BotStyle::Equilibrado): ?array
    {
        if ($game->availableActions($seat) === []) {
            return null;
        }

        $view = BotView::fromGame($game, $seat);

        return match ($level) {
            BotLevel::Facil => $this->easy($view, $style),
            BotLevel::Medio => $this->medium($view, $style),
            BotLevel::Dificil => $this->hard($view, $style),
        };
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

    private function chance(int|float $percent): bool
    {
        return $this->random->getInt(1, 100) <= round($percent);
    }

    // ------------------------------------------------------------------
    // Fácil
    // ------------------------------------------------------------------

    private function easy(BotView $v, BotStyle $s): array
    {
        $power = $this->handPower($v->myCards, $v->manilha);
        $jitter = $s->jitter($this->random);

        if ($v->can('eleven_play')) {
            return ['action' => $power >= 0.5 + $s->elevenShift() + $jitter ? 'eleven_play' : 'eleven_run'];
        }

        if ($v->can('accept')) {
            $confidence = $power + 0.15 * $v->roundsBalance();
            if ($v->can('raise') && $confidence >= 0.85 + $s->raiseShift() + $jitter && $this->chance(25)) {
                return ['action' => 'raise'];
            }

            return ['action' => $confidence >= 0.3 + $s->acceptShift() + $jitter ? 'accept' : 'run'];
        }

        if ($v->can('truco') && ($this->chance(3 * $s->bluff()) || ($power >= 0.62 + $s->trucoShift() + $jitter && $this->chance(50)))) {
            return ['action' => 'truco'];
        }

        $cards = $this->sortedCards($v);

        // De vez em quando joga uma carta qualquer.
        if ($this->chance(25 * $s->careless())) {
            return ['action' => 'play', 'card' => $cards[$this->random->getInt(0, count($cards) - 1)]];
        }

        $strongest = $cards[count($cards) - 1];
        $best = $this->bestOnTable($v);

        // Abre sempre com a mais forte e, se dá para ganhar, ganha com a mais forte (mesmo que o parceiro já ganhe).
        if ($best === null || $v->strength($strongest) > $best['strength']) {
            return ['action' => 'play', 'card' => $strongest];
        }

        return ['action' => 'play', 'card' => $cards[0]];
    }

    // ------------------------------------------------------------------
    // Médio
    // ------------------------------------------------------------------

    private function medium(BotView $v, BotStyle $s): array
    {
        $power = $this->handPower($v->myCards, $v->manilha);
        $confidence = $power + 0.2 * $v->roundsBalance();
        $jitter = $s->jitter($this->random);

        if ($v->can('eleven_play')) {
            $teamPower = max($power, $this->handPower($v->partnerCards ?? [], $v->manilha));

            return ['action' => $teamPower >= 0.55 + $s->elevenShift() + $jitter ? 'eleven_play' : 'eleven_run'];
        }

        if ($v->can('accept')) {
            $raise = $v->can('raise') && $confidence >= 0.8 + $s->raiseShift() + $jitter && $this->chance(40);
            if ($raise) {
                return ['action' => 'raise'];
            }
            // Correr daria a partida aos adversários: mais vale tentar.
            if ($v->theirScore() + $v->value >= TrucoGame::TARGET) {
                return ['action' => 'accept'];
            }
            // Quanto mais alto o pedido, mais confiança é precisa.
            $needed = 0.45 + ($v->pending['to'] - 3) * 0.02 + $s->acceptShift() + $jitter;

            return ['action' => $confidence >= $needed ? 'accept' : 'run'];
        }

        if ($v->can('truco')) {
            $risky = $v->theirScore() + $this->nextValue($v->value) >= TrucoGame::TARGET;
            if ((! $risky && $this->chance(6 * $s->bluff())) || ($confidence >= 0.72 + $s->trucoShift() + $jitter && $this->chance(60))) {
                return ['action' => 'truco'];
            }
        }

        return $this->sensibleCard($v);
    }

    /**
     * Escolha de carta com bom senso: ganha com a carta mais fraca que chega,
     * guarda as boas quando o parceiro já ganha e cobre as cartas perdidas.
     *
     * @return array{action:string, card:string}
     */
    private function sensibleCard(BotView $v): array
    {
        $cards = $this->sortedCards($v);
        $weakest = $cards[0];
        $strongest = $cards[count($cards) - 1];
        $best = $this->bestOnTable($v);

        if ($best === null) {
            // A abrir a vaza: na primeira, puxa com força média e guarda a melhor; depois joga a mais forte para fechar.
            $card = $v->rounds === [] ? $cards[intdiv(count($cards), 2)] : $strongest;

            return ['action' => 'play', 'card' => $card];
        }

        // O parceiro já está a ganhar: guarda as cartas boas.
        if (TrucoGame::team($best['seat']) === $v->team()) {
            return ['action' => $v->can('cover') ? 'cover' : 'play', 'card' => $weakest];
        }

        foreach ($cards as $card) {
            if ($v->strength($card) > $best['strength']) {
                return ['action' => 'play', 'card' => $card]; // a carta mais fraca que ainda ganha
            }
        }

        // Não ganha: descarta a mais fraca, coberta quando a regra deixa.
        return ['action' => $v->can('cover') ? 'cover' : 'play', 'card' => $weakest];
    }

    // ------------------------------------------------------------------
    // Difícil
    // ------------------------------------------------------------------

    private function hard(BotView $v, BotStyle $s): array
    {
        $deals = $this->simulator->sampleDeals($v, $this->samples);
        $jitter = $s->jitter($this->random);

        if ($v->can('eleven_play')) {
            return ['action' => $this->hardEleven($v, $deals, $s->elevenShift() + $jitter)];
        }

        if ($v->can('accept')) {
            return ['action' => $this->hardAnswer($v, $deals, $s, $jitter)];
        }

        [$move, $chance] = $this->hardCard($v, $deals);

        if ($v->can('truco') && $this->hardAsksTruco($v, $chance, $s, $jitter)) {
            return ['action' => 'truco'];
        }

        return $move;
    }

    /**
     * Mão de onze: joga se a hipótese de ganhar compensa o risco.
     * Perder custa 3 pontos e correr custa 1; se os adversários já têm 9 ou
     * mais, perder a mão é perder a partida, por isso exige mais.
     */
    private function hardEleven(BotView $v, array $deals, float $shift = 0.0): string
    {
        $chance = $this->simulator->winRate($v, $deals);
        $needed = ($v->theirScore() + 3 >= TrucoGame::TARGET ? 0.5 : 0.37) + $shift;

        return $chance >= $needed ? 'eleven_play' : 'eleven_run';
    }

    /** Resposta a truco, seis, nove ou doze. */
    private function hardAnswer(BotView $v, array $deals, BotStyle $s, float $jitter = 0.0): string
    {
        $current = $v->value;
        $asked = $v->pending['to'];

        // Quem pede costuma ter jogo: desconta um pouco à hipótese calculada.
        $respect = 0.08 + 0.01 * $asked;
        $chance = $this->simulator->winRate($v, $deals) - $respect;

        $canRaise = $v->can('raise');

        // Correr daria a partida aos adversários: aceita sempre (e aumenta se tiver jogo).
        if ($v->theirScore() + $current >= TrucoGame::TARGET) {
            return $canRaise && $chance >= 0.65 + $s->raiseShift() ? 'raise' : 'accept';
        }

        if ($canRaise && $chance >= 0.72 + $s->raiseShift() + $jitter) {
            return 'raise';
        }

        // Aceitar compensa quando ganhar "asked" vezes p vale mais que perder "current".
        $needed = (1 - $current / $asked) / 2 + 0.08 + $s->acceptShift() + $jitter;
        if ($v->theirScore() + $asked >= TrucoGame::TARGET) {
            $needed = max($needed, 0.5); // perder a mão é perder a partida
        }

        return $chance >= $needed ? 'accept' : 'run';
    }

    /**
     * Escolhe a carta com mais hipóteses de ganhar a mão. Em caso de quase
     * empate prefere cobrir ou gastar a carta mais fraca, guardando as boas
     * (e a manilha) para depois.
     *
     * @return array{0:array{action:string, card:string}, 1:float}
     */
    private function hardCard(BotView $v, array $deals): array
    {
        $cards = $this->sortedCards($v);

        $options = [];
        if ($v->can('cover')) {
            $options[] = ['action' => 'cover', 'card' => $cards[0]];
        }
        $seen = [];
        foreach ($cards as $card) {
            $strength = $v->strength($card);
            if (! isset($seen[$strength])) {
                $seen[$strength] = true;
                $options[] = ['action' => 'play', 'card' => $card];
            }
        }

        $rates = [];
        foreach ($options as $i => $option) {
            $rates[$i] = $this->simulator->winRate($v, $deals, $option['card'], $option['action'] === 'cover');
        }

        $top = max($rates);
        foreach ($options as $i => $option) {
            if ($rates[$i] >= $top - 0.02) {
                return [$option, $top];
            }
        }

        return [$options[0], $top];
    }

    /**
     * Pedir truco: com jogo forte pede (às vezes esconde o jogo na primeira
     * vaza para apanhar um aumento); com jogo médio depois de ganhar uma vaza
     * arrisca; com jogo fraco faz bluff de vez em quando, mas nunca quando
     * perder daria a partida aos adversários.
     */
    private function hardAsksTruco(BotView $v, float $chance, BotStyle $s = BotStyle::Equilibrado, float $jitter = 0.0): bool
    {
        $next = $this->nextValue($v->value);
        $risky = $v->theirScore() + $next >= TrucoGame::TARGET;
        $shift = $s->trucoShift() + $jitter;

        // Quando perder dá a partida, todos os estilos pedem só com jogo a sério.
        if ($chance >= ($risky ? 0.72 : 0.62 + $shift)) {
            // Mão muito forte logo de início: às vezes espera para os adversários pedirem.
            if ($chance >= 0.9 && $v->rounds === [] && $this->chance($s->sandbag())) {
                return false;
            }

            return true;
        }

        if ($risky) {
            return false;
        }

        if ($chance >= 0.48 + $shift && $v->roundsBalance() > 0) {
            return $this->chance(35);
        }

        // Bluff: mais provável quando já se ganhou uma vaza ou já não restam manilhas escondidas.
        $bluff = $v->roundsBalance() > 0 || $v->unseenManilhas() === 0 ? 14 : 7;

        return $chance < 0.4 && $this->chance($bluff * $s->bluff());
    }

    // ------------------------------------------------------------------
    // Ajudas
    // ------------------------------------------------------------------

    /** @return list<string> da mais fraca para a mais forte */
    private function sortedCards(BotView $v): array
    {
        $cards = $v->myCards;
        usort($cards, fn ($a, $b) => $v->strength($a) <=> $v->strength($b));

        return $cards;
    }

    /** @return array{strength:int, seat:int}|null */
    private function bestOnTable(BotView $v): ?array
    {
        $best = null;
        foreach ($v->table as $play) {
            $s = $play['covered'] ? TrucoGame::COVERED_STRENGTH : $v->strength($play['card']);
            if ($best === null || $s > $best['strength']) {
                $best = ['strength' => $s, 'seat' => $play['seat']];
            }
        }

        return $best;
    }

    private function nextValue(int $value): int
    {
        $index = array_search($value, TrucoGame::VALUES, true);

        return TrucoGame::VALUES[min($index + 1, count(TrucoGame::VALUES) - 1)];
    }
}
