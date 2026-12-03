<?php

namespace App\Truco;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Motor de regras do truco paulista para 4 jogadores (2 contra 2).
 *
 * Lugares 0 a 3 sentados em sentido horário. Equipa = lugar % 2
 * (lugares 0 e 2 são a equipa 0, lugares 1 e 3 a equipa 1).
 *
 * A classe guarda todo o estado em arrays simples para poder ser
 * serializada em JSON (Redis) sem perder nada.
 */
final class TrucoGame
{
    public const SEATS = 4;

    public const TARGET = 12;

    /** Valores da mão: normal, truco, seis, nove e doze. */
    public const VALUES = [1, 3, 6, 9, 12];

    public const RAISE_NAMES = [3 => 'truco', 6 => 'seis', 9 => 'nove', 12 => 'doze'];

    /** Força de uma carta jogada coberta: perde para qualquer carta aberta. */
    public const COVERED_STRENGTH = -1;

    public string $status = 'playing';

    /** @var array{0:int,1:int} */
    public array $score = [0, 0];

    public int $dealer = 0;

    public int $handNumber = 0;

    public ?int $winnerTeam = null;

    /** Estado da mão em curso. */
    public array $hand = [];

    /** Resumo da última mão terminada (para a interface mostrar). */
    public ?array $lastHand = null;

    private Randomizer $random;

    public function __construct(?int $seed = null, int $dealer = 0)
    {
        $this->random = new Randomizer($seed === null ? null : new Mt19937($seed));
        $this->dealer = $dealer;
    }

    public static function start(?int $seed = null, int $dealer = 0): self
    {
        $game = new self($seed, $dealer);
        $game->dealHand();

        return $game;
    }

    public static function team(int $seat): int
    {
        return $seat % 2;
    }

    public static function next(int $seat): int
    {
        return ($seat + 1) % self::SEATS;
    }

    // ------------------------------------------------------------------
    // Distribuição
    // ------------------------------------------------------------------

    /**
     * Dá uma nova mão. $deck permite fixar o baralho nos testes:
     * as primeiras 12 cartas vão 3 a 3 para cada jogador a partir do
     * lugar a seguir ao que deu, e a 13.ª é a vira.
     *
     * @param  list<string>|null  $deck
     */
    public function dealHand(?array $deck = null): void
    {
        $deck ??= $this->random->shuffleArray(Card::fullDeck());

        $first = self::next($this->dealer);
        $hands = [];
        for ($i = 0; $i < self::SEATS; $i++) {
            $seat = ($first + $i) % self::SEATS;
            $hands[$seat] = array_slice($deck, $i * 3, 3);
        }
        ksort($hands);

        $vira = $deck[12];
        $this->handNumber++;

        $elevenTeams = array_keys(array_filter($this->score, fn ($s) => $s === self::TARGET - 1));

        $this->hand = [
            'hands' => $hands,
            'vira' => $vira,
            'manilha' => Card::manilhaFor($vira),
            'rounds' => [],
            'table' => [],
            'leader' => $first,
            'turn' => $first,
            'value' => 1,
            'pending' => null,
            'lastRaiseTeam' => null,
            // Mão de onze: a equipa com 11 pontos decide se joga (vale 3) ou corre (adversário ganha 1).
            'eleven' => count($elevenTeams) === 1 ? ['team' => $elevenTeams[0], 'decided' => false] : null,
            // Mão de ferro: as duas equipas com 11. Vale 1 e não se pode pedir truco.
            'iron' => count($elevenTeams) === 2,
        ];
    }

    // ------------------------------------------------------------------
    // Quem tem de agir
    // ------------------------------------------------------------------

    public function isElevenDecisionPending(): bool
    {
        return $this->hand['eleven'] !== null && ! $this->hand['eleven']['decided'];
    }

    /**
     * Lugares que podem agir agora. Na decisão da mão de onze e na resposta
     * a um truco, qualquer jogador da equipa pode responder.
     *
     * @return list<int>
     */
    public function actingSeats(): array
    {
        if ($this->status !== 'playing') {
            return [];
        }

        if ($this->isElevenDecisionPending()) {
            return $this->teamSeats($this->hand['eleven']['team']);
        }

        if ($this->hand['pending'] !== null) {
            return $this->teamSeats(1 - $this->hand['pending']['team']);
        }

        return [$this->hand['turn']];
    }

    /** @return list<int> */
    public function teamSeats(int $team): array
    {
        return [$team, $team + 2];
    }

    /**
     * Ações que este lugar pode fazer agora.
     *
     * @return list<string>
     */
    public function availableActions(int $seat): array
    {
        if (! in_array($seat, $this->actingSeats(), true)) {
            return [];
        }

        if ($this->isElevenDecisionPending()) {
            return ['eleven_play', 'eleven_run'];
        }

        if ($this->hand['pending'] !== null) {
            $actions = ['accept', 'run'];
            if ($this->hand['pending']['to'] < self::TARGET) {
                $actions[] = 'raise';
            }

            return $actions;
        }

        $actions = ['play'];
        if ($this->canCover()) {
            $actions[] = 'cover';
        }
        if ($this->canAskRaise($seat)) {
            $actions[] = 'truco';
        }

        return $actions;
    }

    /** Carta coberta (virada para baixo): proibida na primeira vaza. */
    private function canCover(): bool
    {
        return $this->hand['rounds'] !== [];
    }

    /** Força de uma carta na mesa, tendo em conta se foi jogada coberta. */
    public static function playStrength(array $play, string $manilha): int
    {
        return ! empty($play['covered'])
            ? self::COVERED_STRENGTH
            : Card::fromCode($play['card'])->strength($manilha);
    }

    private function canAskRaise(int $seat): bool
    {
        return $this->hand['eleven'] === null
            && ! $this->hand['iron']
            && $this->hand['value'] < self::TARGET
            && $this->hand['lastRaiseTeam'] !== self::team($seat);
    }

    public function nextValue(int $value): int
    {
        $index = array_search($value, self::VALUES, true);

        return self::VALUES[min($index + 1, count(self::VALUES) - 1)];
    }

    // ------------------------------------------------------------------
    // Ações
    // ------------------------------------------------------------------

    public function apply(int $seat, string $action, ?string $card = null): void
    {
        if (! in_array($action, $this->availableActions($seat), true)) {
            throw new TrucoException('Jogada não permitida neste momento.');
        }

        match ($action) {
            'play' => $this->play($seat, (string) $card),
            'cover' => $this->play($seat, (string) $card, covered: true),
            'truco' => $this->askRaise($seat),
            'accept' => $this->accept($seat),
            'run' => $this->run($seat),
            'raise' => $this->counterRaise($seat),
            'eleven_play' => $this->elevenPlay($seat),
            'eleven_run' => $this->elevenRun($seat),
        };
    }

    private function play(int $seat, string $card, bool $covered = false): void
    {
        $hand = &$this->hand['hands'][$seat];
        $index = array_search($card, $hand, true);
        if ($index === false) {
            throw new TrucoException('Essa carta não está na tua mão.');
        }

        array_splice($hand, $index, 1);
        unset($hand);

        $this->hand['table'][] = ['seat' => $seat, 'card' => $card, 'covered' => $covered];

        if (count($this->hand['table']) < self::SEATS) {
            $this->hand['turn'] = self::next($seat);

            return;
        }

        $this->closeRound();
    }

    private function askRaise(int $seat): void
    {
        $this->hand['pending'] = [
            'team' => self::team($seat),
            'seat' => $seat,
            'to' => $this->nextValue($this->hand['value']),
        ];
    }

    private function accept(int $seat): void
    {
        $pending = $this->hand['pending'];
        $this->hand['value'] = $pending['to'];
        $this->hand['lastRaiseTeam'] = $pending['team'];
        $this->hand['pending'] = null;
    }

    /** Correr do truco: quem pediu ganha o valor que a mão tinha antes do pedido. */
    private function run(int $seat): void
    {
        $pending = $this->hand['pending'];
        $this->finishHand($pending['team'], $this->hand['value'], 'run');
    }

    /** Aceitar e aumentar logo (ex.: responder ao truco com "seis"). */
    private function counterRaise(int $seat): void
    {
        $pending = $this->hand['pending'];
        $this->hand['value'] = $pending['to'];
        $this->hand['lastRaiseTeam'] = $pending['team'];
        $this->hand['pending'] = [
            'team' => self::team($seat),
            'seat' => $seat,
            'to' => $this->nextValue($pending['to']),
        ];
    }

    private function elevenPlay(int $seat): void
    {
        $this->hand['eleven']['decided'] = true;
        $this->hand['value'] = 3;
    }

    private function elevenRun(int $seat): void
    {
        $this->hand['eleven']['decided'] = true;
        $this->finishHand(1 - $this->hand['eleven']['team'], 1, 'eleven_run');
    }

    // ------------------------------------------------------------------
    // Vazas e fim de mão
    // ------------------------------------------------------------------

    private function closeRound(): void
    {
        $manilha = $this->hand['manilha'];
        $table = $this->hand['table'];

        $best = max(array_map(fn ($p) => self::playStrength($p, $manilha), $table));
        $top = array_values(array_filter($table, fn ($p) => self::playStrength($p, $manilha) === $best));
        $teams = array_unique(array_map(fn ($p) => self::team($p['seat']), $top));

        // Empate ("cangou") só acontece quando as duas equipas têm a carta mais alta.
        $winnerTeam = count($teams) === 1 ? self::team($top[0]['seat']) : null;

        $this->hand['rounds'][] = [
            'plays' => $table,
            'winnerTeam' => $winnerTeam,
            'winnerSeat' => $winnerTeam === null ? null : $top[0]['seat'],
        ];
        $this->hand['table'] = [];

        $handWinner = $this->resolveHandWinner();
        if ($handWinner !== false) {
            if ($handWinner === null) {
                $this->finishHand(null, 0, 'tie');
            } else {
                $this->finishHand($handWinner, $this->hand['value'], 'rounds');
            }

            return;
        }

        // Quem ganhou a vaza começa a seguinte. Em empate, começa quem jogou a primeira carta mais alta.
        $this->hand['leader'] = $top[0]['seat'];
        $this->hand['turn'] = $top[0]['seat'];
    }

    /**
     * Decide o vencedor da mão pelas vazas jogadas.
     *
     * @return int|null|false equipa vencedora, null se ninguém pontua, false se a mão continua
     */
    public function resolveHandWinner(): int|null|false
    {
        return self::handWinnerFromRounds(array_column($this->hand['rounds'], 'winnerTeam'));
    }

    /**
     * A mesma regra a partir só da lista de vencedores das vazas (equipa ou
     * null em empate). Os bots usam-na para simular o resto da mão.
     *
     * @param  list<int|null>  $results
     */
    public static function handWinnerFromRounds(array $results): int|null|false
    {
        $count = count($results);

        if ($count < 2) {
            return false;
        }

        [$r1, $r2] = $results;

        if ($count === 2) {
            if ($r1 !== null && $r1 === $r2) {
                return $r1;           // ganhou as duas primeiras
            }
            if ($r1 === null && $r2 !== null) {
                return $r2;           // empatou a 1.ª, ganha quem fizer a 2.ª
            }
            if ($r1 !== null && $r2 === null) {
                return $r1;           // empatou a 2.ª, ganha quem fez a 1.ª
            }

            return false;             // 1-1 ou duas empatadas: vai à 3.ª
        }

        $r3 = $results[2];

        // Empate na 3.ª: ganha quem fez a 1.ª; se tudo empatou, ninguém pontua.
        return $r3 ?? $r1;
    }

    private function finishHand(?int $winnerTeam, int $points, string $reason): void
    {
        if ($winnerTeam !== null) {
            $this->score[$winnerTeam] += $points;
        }

        $this->lastHand = [
            'number' => $this->handNumber,
            'winnerTeam' => $winnerTeam,
            'points' => $winnerTeam === null ? 0 : $points,
            'reason' => $reason,
            'vira' => $this->hand['vira'],
            'rounds' => $this->hand['rounds'],
            'table' => $this->hand['table'],
        ];

        if ($winnerTeam !== null && $this->score[$winnerTeam] >= self::TARGET) {
            $this->score[$winnerTeam] = min($this->score[$winnerTeam], self::TARGET);
            $this->status = 'finished';
            $this->winnerTeam = $winnerTeam;
            $this->hand['pending'] = null;

            return;
        }

        $this->dealer = self::next($this->dealer);
        $this->dealHand();
    }

    // ------------------------------------------------------------------
    // Serialização
    // ------------------------------------------------------------------

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'score' => $this->score,
            'dealer' => $this->dealer,
            'handNumber' => $this->handNumber,
            'winnerTeam' => $this->winnerTeam,
            'hand' => $this->hand,
            'lastHand' => $this->lastHand,
        ];
    }

    public static function fromArray(array $data): self
    {
        $game = new self;
        $game->status = $data['status'];
        $game->score = $data['score'];
        $game->dealer = $data['dealer'];
        $game->handNumber = $data['handNumber'];
        $game->winnerTeam = $data['winnerTeam'];
        $game->hand = $data['hand'];
        $game->lastHand = $data['lastHand'];

        return $game;
    }
}
