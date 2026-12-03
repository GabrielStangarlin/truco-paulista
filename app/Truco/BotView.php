<?php

namespace App\Truco;

/**
 * O que um jogador sentado num lugar sabe da mão: as suas cartas, as do
 * parceiro na mão de onze, a vira, as cartas abertas na mesa e o placar.
 *
 * Os bots decidem só a partir desta vista. As cartas dos outros jogadores e
 * as cartas cobertas por eles nunca entram aqui, por isso o bot não tem
 * forma de "espreitar".
 */
final class BotView
{
    /**
     * @param  list<string>  $myCards
     * @param  list<string>|null  $partnerCards  só na mão de onze da própria equipa
     * @param  list<array{plays:list<array{seat:int,card:?string,covered:bool}>, winnerTeam:?int}>  $rounds
     * @param  list<array{seat:int,card:?string,covered:bool}>  $table
     * @param  array<int,int>  $cardCounts  quantas cartas cada lugar ainda tem
     * @param  array{0:int,1:int}  $score
     * @param  list<string>  $actions
     */
    public function __construct(
        public readonly int $seat,
        public readonly array $myCards,
        public readonly ?array $partnerCards,
        public readonly string $vira,
        public readonly string $manilha,
        public readonly array $rounds,
        public readonly array $table,
        public readonly array $cardCounts,
        public readonly array $score,
        public readonly int $value,
        public readonly ?array $pending,
        public readonly ?array $eleven,
        public readonly bool $iron,
        public readonly int $turn,
        public readonly array $actions,
    ) {}

    public static function fromGame(TrucoGame $game, int $seat): self
    {
        $h = $game->hand;
        $partner = self::partnerOf($seat);
        $showPartner = $h['eleven'] !== null && $h['eleven']['team'] === TrucoGame::team($seat);

        $hide = fn (array $plays) => array_map(fn ($p) => [
            'seat' => $p['seat'],
            'card' => ! empty($p['covered']) && $p['seat'] !== $seat ? null : $p['card'],
            'covered' => ! empty($p['covered']),
        ], $plays);

        return new self(
            seat: $seat,
            myCards: array_values($h['hands'][$seat]),
            partnerCards: $showPartner ? array_values($h['hands'][$partner]) : null,
            vira: $h['vira'],
            manilha: $h['manilha'],
            rounds: array_map(fn ($r) => ['plays' => $hide($r['plays']), 'winnerTeam' => $r['winnerTeam']], $h['rounds']),
            table: $hide($h['table']),
            cardCounts: array_map('count', $h['hands']),
            score: $game->score,
            value: $h['value'],
            pending: $h['pending'],
            eleven: $h['eleven'],
            iron: $h['iron'],
            turn: $h['turn'],
            actions: $game->availableActions($seat),
        );
    }

    public static function partnerOf(int $seat): int
    {
        return ($seat + 2) % TrucoGame::SEATS;
    }

    public function team(): int
    {
        return TrucoGame::team($this->seat);
    }

    public function partner(): int
    {
        return self::partnerOf($this->seat);
    }

    public function myScore(): int
    {
        return $this->score[$this->team()];
    }

    public function theirScore(): int
    {
        return $this->score[1 - $this->team()];
    }

    public function can(string $action): bool
    {
        return in_array($action, $this->actions, true);
    }

    public function strength(string $card): int
    {
        return Card::fromCode($card)->strength($this->manilha);
    }

    /** Vazas ganhas menos vazas perdidas pela minha equipa nesta mão. */
    public function roundsBalance(): int
    {
        $balance = 0;
        foreach ($this->rounds as $round) {
            if ($round['winnerTeam'] === $this->team()) {
                $balance++;
            } elseif ($round['winnerTeam'] !== null) {
                $balance--;
            }
        }

        return $balance;
    }

    /** Cartas cuja posição o jogador conhece: as suas, as do parceiro (se vê), a vira e as abertas na mesa. */
    public function knownCards(): array
    {
        $known = [$this->vira, ...$this->myCards, ...($this->partnerCards ?? [])];
        foreach ([...array_merge(...array_column($this->rounds, 'plays') ?: [[]]), ...$this->table] as $play) {
            if ($play['card'] !== null) {
                $known[] = $play['card'];
            }
        }

        return $known;
    }

    /** Quantas manilhas ainda podem estar nas mãos dos outros (as que não vi). */
    public function unseenManilhas(): int
    {
        $seen = array_filter($this->knownCards(), fn ($c) => Card::fromCode($c)->rank === $this->manilha);

        return 4 - count($seen);
    }
}
