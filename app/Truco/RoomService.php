<?php

namespace App\Truco;

use App\Events\RoomUpdated;
use App\Jobs\BotTurn;
use App\Models\TrucoMatch;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Random\Randomizer;

/**
 * Gere as salas privadas: lugares, início da partida, jogadas e o que cada
 * jogador pode ver. O estado vive no cache (Redis em produção) e só a
 * partida terminada vai para a base de dados.
 */
class RoomService
{
    private const BOT_NAMES = ['Bot Zé', 'Bot Tonho', 'Bot Dita', 'Bot Cida', 'Bot Juca', 'Bot Lia'];

    public function __construct(private readonly Bot $bot = new Bot) {}

    private function store(): Repository
    {
        return Cache::store(config('truco.store'));
    }

    private function key(string $code): string
    {
        return "truco:room:{$code}";
    }

    public function find(string $code): ?array
    {
        return $this->store()->get($this->key(strtoupper($code)));
    }

    public function findOrFail(string $code): array
    {
        return $this->find($code) ?? throw new TrucoException('Sala não encontrada.');
    }

    private function save(array $room): void
    {
        $this->store()->put($this->key($room['code']), $room, config('truco.room_ttl'));
    }

    /**
     * Executa uma alteração com bloqueio da sala, para que duas jogadas ao
     * mesmo tempo não se atropelem. Depois avisa os jogadores e, se for a
     * vez de um bot, agenda a jogada dele.
     */
    private function mutate(string $code, callable $change): array
    {
        $code = strtoupper($code);

        $room = $this->store()->lock("truco:lock:{$code}", 10)->block(5, function () use ($code, $change) {
            $room = $this->findOrFail($code);
            $result = $change($room);
            if ($result === false) {
                return null; // nada mudou
            }
            $room['version']++;
            $this->persistIfFinished($room);
            $this->save($room);

            return $room;
        });

        if ($room !== null) {
            $this->afterChange($room);
        }

        return $room ?? $this->findOrFail($code);
    }

    private function afterChange(array $room): void
    {
        // Se o servidor de tempo real falhar, a jogada continua válida: o erro fica
        // no log e a interface apanha a mudança pela atualização periódica.
        // (event() envia logo; broadcast() só enviaria depois, fora do rescue.)
        rescue(fn () => event(new RoomUpdated($room['code'], $room['version'])));

        if ($this->botToAct($room) !== null) {
            BotTurn::dispatch($room['code'], $room['version'])->delay(now()->addSeconds(config('truco.bot_delay')));
        }
    }

    // ------------------------------------------------------------------
    // Sala e lugares
    // ------------------------------------------------------------------

    public function create(string $playerId, string $name): array
    {
        do {
            $code = strtoupper(Str::random(6));
        } while ($this->find($code) !== null);

        $room = [
            'code' => $code,
            'hostId' => $playerId,
            'seats' => [0 => ['id' => $playerId, 'name' => $name, 'bot' => false], 1 => null, 2 => null, 3 => null],
            'game' => null,
            'version' => 1,
            'saved' => false,
        ];
        $this->save($room);

        return $room;
    }

    public function seatOf(array $room, string $playerId): ?int
    {
        foreach ($room['seats'] as $seat => $player) {
            if ($player !== null && ! $player['bot'] && $player['id'] === $playerId) {
                return $seat;
            }
        }

        return null;
    }

    /**
     * Senta o jogador. Antes do início ocupa um lugar vazio (ou o escolhido);
     * com a partida a decorrer, entra no lugar de um bot.
     */
    public function join(string $code, string $playerId, string $name, ?int $wanted = null): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId, $name, $wanted) {
            if ($this->seatOf($room, $playerId) !== null) {
                return false;
            }

            $free = array_keys(array_filter(
                $room['seats'],
                fn ($p) => $room['game'] === null ? $p === null : ($p === null || $p['bot']),
            ));

            if ($free === []) {
                throw new TrucoException('A mesa está cheia.');
            }

            $seat = in_array($wanted, $free, true) ? $wanted : $free[0];
            $room['seats'][$seat] = ['id' => $playerId, 'name' => $name, 'bot' => false];
        });
    }

    /** Trocar de lugar antes de começar (para escolher parceiro). */
    public function moveSeat(string $code, string $playerId, int $to): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId, $to) {
            $from = $this->seatOf($room, $playerId);
            if ($from === null || $room['game'] !== null || ! array_key_exists($to, $room['seats'])) {
                throw new TrucoException('Não é possível trocar de lugar agora.');
            }
            if ($room['seats'][$to] !== null) {
                throw new TrucoException('Esse lugar já está ocupado.');
            }
            $room['seats'][$to] = $room['seats'][$from];
            $room['seats'][$from] = null;
        });
    }

    /** O anfitrião começa: os lugares vazios são preenchidos por bots. */
    public function start(string $code, string $playerId, ?int $seed = null): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId, $seed) {
            if ($room['hostId'] !== $playerId) {
                throw new TrucoException('Só quem criou a sala pode começar.');
            }
            if ($room['game'] !== null && $room['game']['status'] === 'playing') {
                throw new TrucoException('A partida já começou.');
            }

            $names = self::BOT_NAMES;
            foreach ($room['seats'] as $seat => $player) {
                if ($player === null) {
                    $room['seats'][$seat] = ['id' => 'bot-'.$seat, 'name' => $names[$seat], 'bot' => true];
                }
            }

            $dealer = (new Randomizer)->getInt(0, TrucoGame::SEATS - 1);
            $room['game'] = TrucoGame::start($seed, $dealer)->toArray();
            $room['saved'] = false;
        });
    }

    // ------------------------------------------------------------------
    // Jogadas
    // ------------------------------------------------------------------

    public function act(string $code, string $playerId, string $action, ?string $card = null): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId, $action, $card) {
            $seat = $this->seatOf($room, $playerId);
            if ($seat === null || $room['game'] === null) {
                throw new TrucoException('Não estás sentado nesta mesa.');
            }

            $game = TrucoGame::fromArray($room['game']);
            $game->apply($seat, $action, $card);
            $room['game'] = $game->toArray();
        });
    }

    /**
     * Lugar do bot que deve jogar agora. Se a decisão cabe a uma equipa que
     * tem um humano (responder a truco, mão de onze), espera pelo humano.
     */
    public function botToAct(array $room): ?int
    {
        if ($room['game'] === null) {
            return null;
        }

        $seats = TrucoGame::fromArray($room['game'])->actingSeats();
        if ($seats === []) {
            return null;
        }

        foreach ($seats as $seat) {
            if (! $room['seats'][$seat]['bot']) {
                return null;
            }
        }

        return $seats[0];
    }

    /** Chamado pelo job: o bot só joga se a mesa não mudou desde o agendamento. */
    public function playBot(string $code, int $version): void
    {
        $this->mutate($code, function (array &$room) use ($version) {
            if ($room['version'] !== $version) {
                return false;
            }

            $seat = $this->botToAct($room);
            if ($seat === null) {
                return false;
            }

            $game = TrucoGame::fromArray($room['game']);
            $move = $this->bot->decide($game, $seat);
            if ($move === null) {
                return false;
            }

            $game->apply($seat, $move['action'], $move['card'] ?? null);
            $room['game'] = $game->toArray();
        });
    }

    private function persistIfFinished(array &$room): void
    {
        if ($room['game'] === null || $room['game']['status'] !== 'finished' || $room['saved']) {
            return;
        }

        TrucoMatch::create([
            'room_code' => $room['code'],
            'players' => $room['seats'],
            'score_team_a' => $room['game']['score'][0],
            'score_team_b' => $room['game']['score'][1],
            'winner_team' => $room['game']['winnerTeam'],
            'hands_played' => $room['game']['handNumber'],
        ]);
        $room['saved'] = true;
    }

    // ------------------------------------------------------------------
    // O que cada jogador vê
    // ------------------------------------------------------------------

    /**
     * Vista da mesa para um jogador: só as próprias cartas (e as do parceiro
     * na mão de onze). As cartas dos outros aparecem apenas como quantidade.
     */
    public function view(array $room, ?string $playerId): array
    {
        $mySeat = $playerId === null ? null : $this->seatOf($room, $playerId);

        $view = [
            'code' => $room['code'],
            'version' => $room['version'],
            'isHost' => $playerId !== null && $room['hostId'] === $playerId,
            'mySeat' => $mySeat,
            'seats' => array_map(fn ($p) => $p === null ? null : ['name' => $p['name'], 'bot' => $p['bot']], $room['seats']),
            'game' => null,
        ];

        if ($room['game'] === null) {
            return $view;
        }

        $g = $room['game'];
        $h = $g['hand'];
        $game = TrucoGame::fromArray($g);

        $showPartner = $mySeat !== null && $h['eleven'] !== null && $h['eleven']['team'] === TrucoGame::team($mySeat);
        $partner = $mySeat === null ? null : ($mySeat + 2) % TrucoGame::SEATS;

        $view['game'] = [
            'status' => $g['status'],
            'score' => $g['score'],
            'winnerTeam' => $g['winnerTeam'],
            'handNumber' => $g['handNumber'],
            'dealer' => $g['dealer'],
            'vira' => $h['vira'],
            'manilha' => $h['manilha'],
            'value' => $h['value'],
            'turn' => $g['status'] === 'playing' ? $h['turn'] : null,
            'actingSeats' => $game->actingSeats(),
            'table' => $h['table'],
            'rounds' => array_map(fn ($r) => ['winnerTeam' => $r['winnerTeam'], 'plays' => $r['plays']], $h['rounds']),
            'pending' => $h['pending'],
            'eleven' => $h['eleven'],
            'iron' => $h['iron'],
            'cardCounts' => array_map('count', $h['hands']),
            'myCards' => $mySeat === null ? [] : array_values($h['hands'][$mySeat]),
            'partnerCards' => $showPartner ? array_values($h['hands'][$partner]) : null,
            'actions' => $mySeat === null ? [] : $game->availableActions($mySeat),
            'nextRaise' => TrucoGame::RAISE_NAMES[$h['pending']['to'] ?? $game->nextValue($h['value'])] ?? null,
            'counterRaise' => $h['pending'] && $h['pending']['to'] < TrucoGame::TARGET
                ? TrucoGame::RAISE_NAMES[$game->nextValue($h['pending']['to'])]
                : null,
            'lastHand' => $g['lastHand'],
        ];

        return $view;
    }
}
