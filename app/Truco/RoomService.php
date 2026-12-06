<?php

namespace App\Truco;

use App\Events\ChatMessageSent;
use App\Events\RoomUpdated;
use App\Jobs\BotTurn;
use App\Matchmaking\MatchmakingService;
use App\Progression\ProgressionService;
use App\Push\PushNotifier;
use App\Ranking\RankingService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Randomizer;

/**
 * Gere as salas privadas: lugares, início da partida, jogadas e o que cada
 * jogador pode ver. O estado vive no cache (Redis em produção) e só a
 * partida terminada vai para a base de dados.
 */
class RoomService
{
    /** Fala de bot a enviar depois de gravar a jogada. */
    private ?array $pendingTalk = null;

    public function __construct(
        private readonly Bot $bot = new Bot,
        private readonly BotTalk $talk = new BotTalk,
        private readonly ?RankingService $ranking = null,
        private readonly ?ProgressionService $progression = null,
        private readonly ?PushNotifier $push = null,
    ) {}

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

        $result = $this->store()->lock("truco:lock:{$code}", 10)->block(5, function () use ($code, $change) {
            $room = $this->findOrFail($code);
            $before = $this->roundKey($room);
            if ($change($room) === false) {
                return null; // nada mudou
            }
            $room['version']++;
            $this->persistIfFinished($room);
            $this->save($room);

            return [$room, $before !== $this->roundKey($room)];
        });

        if ($result === null) {
            return $this->findOrFail($code);
        }

        [$room, $roundClosed] = $result;
        $this->syncPublicList($room);
        $this->afterChange($room, $roundClosed);

        return $room;
    }

    /** Identifica a vaza em curso: muda quando uma vaza fecha ou começa outra mão. */
    private function roundKey(array $room): ?string
    {
        $game = $room['game'];

        return $game === null ? null : $game['handNumber'].'-'.count($game['hand']['rounds']).'-'.$game['status'];
    }

    private function afterChange(array $room, bool $roundClosed = false): void
    {
        // Se o servidor de tempo real falhar, a jogada continua válida: o erro fica
        // no log e a interface apanha a mudança pela atualização periódica.
        // (event() envia logo; broadcast() só enviaria depois, fora do rescue.)
        rescue(fn () => event(new RoomUpdated($room['code'], $room['version'])));
        $this->sendTalk($room['code']);
        $this->notifyTurn($room);

        if ($this->botToAct($room) !== null) {
            // Depois de fechar uma vaza o bot espera mais, para todos verem as cartas.
            $delay = $roundClosed ? config('truco.round_pause') : config('truco.bot_delay');
            BotTurn::dispatch($room['code'], $room['version'])->delay(now()->addSeconds($delay));
        }
    }

    // ------------------------------------------------------------------
    // Sala e lugares
    // ------------------------------------------------------------------

    /**
     * Cria a sala. O anfitrião escolhe o nível dos bots, se os bots falam e
     * se a sala é privada (só entra quem tem o link) ou aparece na lista de
     * salas abertas da página inicial.
     */
    public function create(
        string $playerId,
        string $name,
        BotLevel $botLevel = BotLevel::Medio,
        bool $botTalk = true,
        bool $private = true,
    ): array {
        do {
            $code = strtoupper(Str::random(6));
        } while ($this->find($code) !== null);

        $room = [
            'code' => $code,
            'hostId' => $playerId,
            'seats' => [0 => $this->human($playerId, $name), 1 => null, 2 => null, 3 => null],
            'game' => null,
            'botLevel' => $botLevel->value,
            'options' => ['botTalk' => $botTalk, 'private' => $private],
            'version' => 1,
            'saved' => false,
        ];
        $this->save($room);
        $this->syncPublicList($room);

        return $room;
    }

    /**
     * Sala criada pela fila automática: as pessoas já vêm sentadas (lugares a
     * null ficam para bots) e a partida começa logo. É privada e fica marcada
     * com a origem "fila" (para o ranking e o castigo de quem sai).
     *
     * @param  array<int, ?array{id: string, name: string}>  $seats
     */
    public function createFromQueue(array $seats, BotLevel $botLevel): array
    {
        do {
            $code = strtoupper(Str::random(6));
        } while ($this->find($code) !== null);

        $hostId = null;
        $taken = [];
        foreach (range(0, TrucoGame::SEATS - 1) as $seat) {
            $player = $seats[$seat] ?? null;
            $taken[$seat] = $player === null ? null : $this->human($player['id'], $player['name']);
            $hostId ??= $player['id'] ?? null;
        }
        if ($hostId === null) {
            throw new TrucoException('A fila precisa de pelo menos uma pessoa.');
        }

        $this->save([
            'code' => $code,
            'hostId' => $hostId,
            'seats' => $taken,
            'game' => null,
            'botLevel' => $botLevel->value,
            'options' => ['botTalk' => true, 'private' => true],
            'origin' => 'fila',
            'version' => 1,
            'saved' => false,
        ]);

        // Quem vem da fila recebe o aviso "encontrámos partida" (MatchmakingService);
        // não precisa também de "a partida começou" ou "é a tua vez" no mesmo instante.
        foreach (array_filter($taken) as $player) {
            $this->markViewing($code, $player['id']);
        }

        return $this->start($code, $hostId);
    }

    /** De onde veio a sala: "fila" (Jogar agora) ou "sala" (criada por alguém). */
    public static function origin(array $room): string
    {
        return $room['origin'] ?? 'sala';
    }

    /** Opções da sala (salas antigas, sem opções, ficam privadas e com falas). */
    public static function options(array $room): array
    {
        return [
            'botTalk' => (bool) ($room['options']['botTalk'] ?? true),
            'private' => (bool) ($room['options']['private'] ?? true),
        ];
    }

    /**
     * O anfitrião muda as opções da sala. As falas podem ligar-se e
     * desligar-se a qualquer momento; o nível dos bots só fora de uma partida.
     */
    public function updateOptions(string $code, string $playerId, ?BotLevel $level, ?bool $botTalk, ?bool $private): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId, $level, $botTalk, $private) {
            if ($room['hostId'] !== $playerId) {
                throw new TrucoException('Só o anfitrião pode mudar as opções da sala.');
            }

            $playing = $room['game'] !== null && $room['game']['status'] === 'playing';
            if ($level !== null && $level->value !== self::botLevel($room)->value) {
                if ($playing) {
                    throw new TrucoException('O nível dos bots só muda entre partidas.');
                }
                $room['botLevel'] = $level->value;
            }

            $room['options'] = [
                'botTalk' => $botTalk ?? self::options($room)['botTalk'],
                'private' => $private ?? self::options($room)['private'],
            ];
        });
    }

    // ------------------------------------------------------------------
    // Salas abertas (não privadas), listadas na página inicial
    // ------------------------------------------------------------------

    private const PUBLIC_KEY = 'truco:public-rooms';

    /** Mantém a lista de salas abertas: entra quando é pública, sai quando fica privada. */
    private function syncPublicList(array $room): void
    {
        $public = ! self::options($room)['private'];
        $codes = $this->store()->get(self::PUBLIC_KEY, []);
        $listed = in_array($room['code'], $codes, true);

        if ($public === $listed) {
            return;
        }

        $codes = $public
            ? array_slice([...$codes, $room['code']], -100)
            : array_values(array_diff($codes, [$room['code']]));
        $this->store()->put(self::PUBLIC_KEY, $codes, config('truco.room_ttl'));
    }

    /**
     * Salas abertas onde ainda se pode entrar: com lugar livre na sala de
     * espera, ou com um bot no lugar durante a partida. As mais recentes primeiro.
     */
    public function publicRooms(int $limit = 10): array
    {
        $list = [];
        foreach (array_reverse($this->store()->get(self::PUBLIC_KEY, [])) as $code) {
            $room = $this->find($code);
            if ($room === null || self::options($room)['private']) {
                continue;
            }

            $waiting = $room['game'] === null;
            if (! $waiting && $room['game']['status'] !== 'playing') {
                continue;
            }

            $humans = count(array_filter($room['seats'], fn ($p) => $p !== null && ! $p['bot']));
            $open = count(array_filter($room['seats'], fn ($p) => $p === null || $p['bot']));
            if ($open === 0) {
                continue;
            }

            $host = collect($room['seats'])->first(fn ($p) => $p !== null && ! $p['bot'] && $p['id'] === $room['hostId']);
            $list[] = [
                'code' => $room['code'],
                'host' => $host['name'] ?? null,
                'players' => $humans,
                'open' => $open,
                'playing' => ! $waiting,
                'botLevel' => self::botLevel($room)->label(),
            ];

            if (count($list) >= $limit) {
                break;
            }
        }

        return $list;
    }

    private function human(string $playerId, string $name): array
    {
        return ['id' => $playerId, 'name' => $name, 'bot' => false, 'away' => false];
    }

    /** Lugar jogado por um bot: lugar de bot ou de um humano que saiu. */
    public static function botControlled(?array $player): bool
    {
        return $player !== null && ($player['bot'] || ! empty($player['away']));
    }

    /** Estilo de jogo de um lugar: o da personalidade do bot; humanos ausentes jogam equilibrado. */
    public function botStyle(?array $player): BotStyle
    {
        if ($player === null || empty($player['bot'])) {
            return BotStyle::Equilibrado;
        }

        return $this->talk->styleOf($this->talk->personaOf([$player], 0));
    }

    /** Nível dos bots da sala (salas antigas, sem nível, ficam no médio). */
    public static function botLevel(array $room): BotLevel
    {
        return BotLevel::tryFrom($room['botLevel'] ?? '') ?? BotLevel::Medio;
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
            $mine = $this->seatOf($room, $playerId);
            if ($mine !== null) {
                // Já tinha lugar: se tinha saído, volta a ele.
                if (empty($room['seats'][$mine]['away'])) {
                    return false;
                }
                $room['seats'][$mine]['away'] = false;
                $room['seats'][$mine]['name'] = $name;
                unset($room['seats'][$mine]['awayReason']);

                return;
            }

            // Lugares de quem saiu ficam guardados para essa pessoa voltar.
            $free = array_keys(array_filter(
                $room['seats'],
                fn ($p) => $room['game'] === null ? $p === null : ($p === null || $p['bot']),
            ));

            if ($free === []) {
                throw new TrucoException('A mesa está cheia.');
            }

            $seat = in_array($wanted, $free, true) ? $wanted : $free[0];
            $room['seats'][$seat] = $this->human($playerId, $name);
        });
    }

    /**
     * Sair da mesa. Na sala de espera o lugar fica livre; com a partida a
     * decorrer um bot passa a jogar no lugar, guardado para a pessoa voltar.
     */
    public function leave(string $code, string $playerId): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId) {
            $seat = $this->seatOf($room, $playerId);
            if ($seat === null) {
                return false;
            }

            if ($room['game'] === null) {
                $room['seats'][$seat] = null;
                if ($room['hostId'] === $playerId) {
                    $room['hostId'] = $this->firstHumanId($room) ?? $playerId;
                }

                return;
            }

            if (! empty($room['seats'][$seat]['away'])) {
                return false;
            }
            $room['seats'][$seat]['away'] = true;
            $room['seats'][$seat]['awayReason'] = 'left';

            // Sair a meio de uma partida da fila: espera antes de voltar a procurar.
            if (self::origin($room) === 'fila' && $room['game']['status'] === 'playing') {
                $penalty = (int) config('truco.queue_leave_penalty');
                $this->store()->put(MatchmakingService::penaltyKey($playerId), now()->getTimestamp() + $penalty, $penalty);
            }
        });
    }

    /** Voltar ao lugar depois de sair (ou de ficar ausente). */
    public function rejoin(string $code, string $playerId): array
    {
        return $this->mutate($code, function (array &$room) use ($playerId) {
            $seat = $this->seatOf($room, $playerId);
            if ($seat === null || empty($room['seats'][$seat]['away'])) {
                return false;
            }
            $room['seats'][$seat]['away'] = false;
            unset($room['seats'][$seat]['awayReason']);
        });
    }

    /**
     * Reconexão automática: quem ficou ausente por ter perdido a ligação (e não
     * por ter carregado em "Sair") retoma o lugar assim que a mesa volta a
     * pedir o estado. O bot que jogava por ele devolve-lhe o lugar.
     */
    public function returnIfDisconnected(string $code, string $playerId): void
    {
        $room = $this->find($code);
        $seat = $room === null ? null : $this->seatOf($room, $playerId);
        if ($seat === null || ($room['seats'][$seat]['awayReason'] ?? null) !== 'absent') {
            return;
        }

        $this->rejoin($code, $playerId);
    }

    private function firstHumanId(array $room): ?string
    {
        foreach ($room['seats'] as $player) {
            if ($player !== null && ! $player['bot']) {
                return $player['id'];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Presença: quem fecha a página sem sair fica "ausente" e um bot joga
    // ------------------------------------------------------------------

    /** Regista que o jogador ainda tem a mesa aberta (cada pedido de estado conta). */
    public function touch(string $code, string $playerId): void
    {
        $this->store()->put($this->seenKey($code, $playerId), now()->getTimestamp(), config('truco.room_ttl'));
    }

    public function lastSeen(string $code, string $playerId): ?int
    {
        return $this->store()->get($this->seenKey($code, $playerId));
    }

    private function seenKey(string $code, string $playerId): string
    {
        return 'truco:seen:'.strtoupper($code).':'.$playerId;
    }

    /**
     * O jogador está com a mesa à frente (página visível). Diferente de touch():
     * uma aba escondida continua a contar como presente, mas não a olhar,
     * e é aí que faz sentido a notificação "é a tua vez".
     */
    public function markViewing(string $code, string $playerId): void
    {
        $this->store()->put($this->viewKey($code, $playerId), now()->getTimestamp(), config('truco.room_ttl'));
    }

    public function lastViewed(string $code, string $playerId): ?int
    {
        return $this->store()->get($this->viewKey($code, $playerId));
    }

    private function viewKey(string $code, string $playerId): string
    {
        return 'truco:olhar:'.strtoupper($code).':'.$playerId;
    }

    /** Está a olhar para a mesa agora (há menos de push.idle_after segundos)? */
    private function isViewing(string $code, string $playerId): bool
    {
        $viewed = $this->lastViewed($code, $playerId);

        return $viewed !== null && $viewed > now()->getTimestamp() - config('truco.push.idle_after');
    }

    // ------------------------------------------------------------------
    // Notificações push
    // ------------------------------------------------------------------

    private function pusher(): PushNotifier
    {
        return $this->push ?? app(PushNotifier::class);
    }

    /** "É a tua vez" para quem tem de jogar e não está a olhar para a mesa. */
    private function notifyTurn(array $room): void
    {
        if (! PushNotifier::enabled()) {
            return;
        }

        foreach ($this->humansToAct($room) as $seat) {
            $id = $room['seats'][$seat]['id'];
            if ($this->isViewing($room['code'], $id)) {
                continue;
            }
            $this->pusher()->notify($id, [
                'title' => 'É a tua vez! 🃏',
                'body' => 'A mesa '.$room['code'].' está à tua espera. Se demorares, um bot joga por ti.',
                'url' => '/s/'.$room['code'],
                'tag' => 'mesa-'.$room['code'],
            ], 'mesa:'.$room['code'], 30, 60);
        }
    }

    /** "A partida começou" para quem estava na sala de espera noutra app. */
    private function notifyStart(array $room, string $hostId): void
    {
        if (! PushNotifier::enabled()) {
            return;
        }

        foreach ($room['seats'] as $player) {
            if ($player === null || $player['bot'] || $player['id'] === $hostId || $this->isViewing($room['code'], $player['id'])) {
                continue;
            }
            $this->pusher()->notify($player['id'], [
                'title' => 'A partida começou',
                'body' => 'Já estão a dar as cartas na sala '.$room['code'].'. Toca para jogar.',
                'url' => '/s/'.$room['code'],
                'tag' => 'mesa-'.$room['code'],
            ], 'mesa:'.$room['code'], 30, 120);
        }
    }

    /** Lugares de humanos (presentes) que têm de agir agora. */
    public function humansToAct(array $room): array
    {
        if ($room['game'] === null) {
            return [];
        }

        $seats = TrucoGame::fromArray($room['game'])->actingSeats();

        return array_values(array_filter($seats, fn ($s) => ! self::botControlled($room['seats'][$s])));
    }

    /**
     * Quem tem de jogar e não abre a mesa há algum tempo fica "ausente" e um
     * bot joga por ele. É verificado sempre que alguém pede o estado da mesa,
     * por isso só acontece quando há outros jogadores à espera.
     */
    public function markAbsent(string $code): void
    {
        $room = $this->find($code);
        if ($room === null) {
            return;
        }

        $limit = now()->getTimestamp() - config('truco.away_after');
        $absent = [];
        foreach ($this->humansToAct($room) as $seat) {
            $id = $room['seats'][$seat]['id'];
            $seen = $this->lastSeen($code, $id);
            if ($seen === null) {
                $this->touch($code, $id); // sem registo (ex.: cache limpo): dá-lhe tempo
            } elseif ($seen < $limit) {
                $absent[] = $seat;
            }
        }

        // Basta alguém da equipa estar presente para decidir (truco, mão de onze).
        if ($absent === [] || count($absent) < count($this->humansToAct($room))) {
            return;
        }

        $version = $room['version'];
        $this->mutate($code, function (array &$room) use ($version, $absent) {
            if ($room['version'] !== $version) {
                return false;
            }
            foreach ($absent as $seat) {
                $room['seats'][$seat]['away'] = true;
                $room['seats'][$seat]['awayReason'] = 'absent';
            }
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
        $room = $this->mutate($code, function (array &$room) use ($playerId, $seed) {
            if ($room['hostId'] !== $playerId) {
                throw new TrucoException('Só quem criou a sala pode começar.');
            }
            if ($room['game'] !== null && $room['game']['status'] === 'playing') {
                throw new TrucoException('A partida já começou.');
            }

            // Cada bot novo recebe uma personalidade diferente, ao calhas: nome,
            // jeito de falar e estilo de jogo (blefador, conservador, analista...).
            $empty = array_keys(array_filter($room['seats'], fn ($p) => $p === null));
            $taken = array_column(array_filter($room['seats']), 'persona');
            $names = array_column(array_filter($room['seats']), 'name');
            $personas = array_values(array_diff($this->talk->pickPersonas(count($empty) + count($taken)), $taken));
            foreach ($empty as $i => $seat) {
                $persona = $personas[$i] ?? 'provocador';
                $name = $this->talk->pickName($persona, $names);
                $names[] = $name;
                $room['seats'][$seat] = [
                    'id' => 'bot-'.$seat,
                    'name' => $name,
                    'bot' => true,
                    'persona' => $persona,
                ];
            }

            $dealer = (new Randomizer)->getInt(0, TrucoGame::SEATS - 1);
            $room['game'] = TrucoGame::start($seed, $dealer)->toArray();
            $room['saved'] = false;

            // Para o ranking: quem estava sentado no início e quantos trucos cada lugar pediu.
            $room['startSeats'] = array_map(fn ($p) => $p['id'], $room['seats']);
            $room['trucos'] = array_fill(0, TrucoGame::SEATS, 0);
            $room['ratingChanges'] = null;

            // Para a progressão: em quantas mãos cada lugar estava na mesa e o que cada equipa fez.
            $room['tally'] = [
                'present' => array_fill(0, TrucoGame::SEATS, 0),
                'teams' => [ProgressionService::emptyTeamTally(), ProgressionService::emptyTeamTally()],
            ];
            $room['progress'] = null;
        });

        $this->notifyStart($room, $playerId);

        return $room;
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
            if (! empty($room['seats'][$seat]['away'])) {
                throw new TrucoException('Um bot está a jogar por ti. Volta à mesa para jogares.');
            }

            $before = $room['game'];
            $game = TrucoGame::fromArray($before);
            $game->apply($seat, $action, $card);
            $room['game'] = $game->toArray();
            $this->countTruco($room, $seat, $action);
            $this->tallyHand($room, $before);
            $this->queueTalk($room, $before, $seat, $action);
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
            if (! self::botControlled($room['seats'][$seat])) {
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
            $move = $this->bot->decide($game, $seat, self::botLevel($room), $this->botStyle($room['seats'][$seat]));
            if ($move === null) {
                return false;
            }

            $before = $room['game'];
            $game->apply($seat, $move['action'], $move['card'] ?? null);
            $room['game'] = $game->toArray();
            $this->countTruco($room, $seat, $move['action']);
            $this->tallyHand($room, $before);
            $this->queueTalk($room, $before, $seat, $move['action']);
        });
    }

    // ------------------------------------------------------------------
    // Falas dos bots (só no balão da mesa, sem IA)
    // ------------------------------------------------------------------

    private function talkKey(string $code): string
    {
        return 'truco:talk:'.strtoupper($code);
    }

    /**
     * Decide se um bot comenta a jogada. Respeita uma pausa mínima entre
     * falas (menos no fim da partida) e evita repetir frases recentes.
     * Corre dentro do bloqueio da sala; a fala só sai depois de gravar.
     */
    private function queueTalk(array $room, array $before, int $seat, string $action): void
    {
        // Desligado no servidor (TRUCO_BOT_TALK) ou pelo anfitrião nas opções da sala.
        if (! config('truco.bot_talk') || ! self::options($room)['botTalk']) {
            return;
        }

        $state = $this->store()->get($this->talkKey($room['code']), ['until' => 0, 'recent' => []]);
        $quiet = now()->getTimestamp() < $state['until'];

        $line = $this->talk->react($before, $room['game'], $seat, $action, $room['seats'], $state['recent'], $quiet);
        if ($line === null) {
            return;
        }

        $this->store()->put($this->talkKey($room['code']), [
            'until' => now()->getTimestamp() + config('truco.bot_talk_cooldown'),
            'recent' => array_slice([...$state['recent'], $line['template']], -8),
        ], config('truco.room_ttl'));

        $this->pendingTalk = [
            'id' => (string) Str::ulid(),
            'seat' => $line['seat'],
            'name' => $room['seats'][$line['seat']]['name'],
            'kind' => 'bot',
            'body' => $line['body'],
            'at' => now()->getTimestamp(),
        ];
    }

    /** Envia em tempo real a fala guardada. Não fica no histórico da conversa: só aparece no balão. */
    private function sendTalk(string $code): void
    {
        $message = $this->pendingTalk;
        $this->pendingTalk = null;
        if ($message !== null) {
            rescue(fn () => event(new ChatMessageSent($code, $message)));
        }
    }

    /** Conta os pedidos de truco (e de seis, nove, doze) de cada lugar, para as estatísticas. */
    private function countTruco(array &$room, int $seat, string $action): void
    {
        if (in_array($action, ['truco', 'raise'], true)) {
            $room['trucos'][$seat] = ($room['trucos'][$seat] ?? 0) + 1;
        }
    }

    /**
     * Quando uma mão acaba, soma o que aconteceu: quem estava na mesa e, para a
     * equipa que ganhou, mãos, trucos, mão de onze, mão de ferro e o maior
     * valor ganho. Só conta, não muda nenhuma regra.
     */
    private function tallyHand(array &$room, array $before): void
    {
        $game = $room['game'];
        $last = $game['lastHand'];
        if (! isset($room['tally']) || $last === null || ($before['lastHand']['number'] ?? null) === $last['number']) {
            return;
        }

        foreach ($room['seats'] as $seat => $player) {
            if ($player !== null && ! self::botControlled($player)) {
                $room['tally']['present'][$seat]++;
            }
        }

        $hand = $before['hand'];
        $winner = $last['winnerTeam'];
        if ($winner !== null) {
            $team = &$room['tally']['teams'][$winner];
            $team['handsWon']++;
            // Truco ganho: o adversário correu do pedido, ou a mão valia 3+ por truco (não por ser mão de onze).
            if ($last['reason'] === 'run' || ($last['points'] >= 3 && $hand['eleven'] === null)) {
                $team['trucosWon']++;
            }
            if ($hand['eleven'] !== null && $hand['eleven']['team'] === $winner && $last['reason'] !== 'eleven_run') {
                $team['elevenWon']++;
            }
            if ($hand['iron']) {
                $team['ironWon']++;
            }
            $team['bestValue'] = max($team['bestValue'], $last['points']);
            unset($team);
        }

        // Virada: em algum momento a equipa esteve a 0 com o adversário a 10 ou mais.
        foreach ([0, 1] as $t) {
            if ($game['score'][$t] === 0 && $game['score'][1 - $t] >= 10) {
                $room['tally']['teams'][$t]['zeroVsTen'] = true;
            }
        }
    }

    /** Partida terminada: guarda o histórico, atualiza o ranking e dá XP às contas sentadas. */
    private function persistIfFinished(array &$room): void
    {
        if ($room['game'] === null || $room['game']['status'] !== 'finished' || $room['saved']) {
            return;
        }

        [$changes, $progress] = DB::transaction(function () use ($room) {
            $saved = ($this->ranking ?? app(RankingService::class))->recordMatch($room);
            $progress = ($this->progression ?? app(ProgressionService::class))->record($room, $saved['match']);

            return [$saved['changes'], $progress];
        });

        $room['ratingChanges'] = $changes;
        $room['progress'] = $progress;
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
            'botLevel' => ['value' => self::botLevel($room)->value, 'label' => self::botLevel($room)->label()],
            'options' => self::options($room),
            'origin' => self::origin($room),
            'mySeat' => $mySeat,
            'seats' => array_map(fn ($p) => $p === null ? null : [
                'name' => $p['name'],
                'bot' => $p['bot'],
                'userId' => $p['bot'] ? null : RankingService::userIdOf($p['id']),
                'away' => ! empty($p['away']),
            ], $room['seats']),
            'away' => $mySeat !== null && ! empty($room['seats'][$mySeat]['away']),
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
            'table' => $this->hidePlays($h['table'], $mySeat),
            'rounds' => array_map(fn ($r) => [
                'winnerTeam' => $r['winnerTeam'],
                'plays' => $this->hidePlays($r['plays'], $mySeat),
            ], $h['rounds']),
            'lastRound' => $this->lastRound($g, $mySeat),
            'pending' => $h['pending'],
            'eleven' => $h['eleven'],
            'iron' => $h['iron'],
            'cardCounts' => array_map('count', $h['hands']),
            'ratingChanges' => $g['status'] === 'finished' ? ($room['ratingChanges'] ?? null) : null,
            // XP, nível, missões e conquistas ganhas: só as de quem está a ver.
            'progress' => $g['status'] === 'finished' && $mySeat !== null ? ($room['progress'][$mySeat] ?? null) : null,
            'myCards' => $mySeat === null ? [] : array_values($h['hands'][$mySeat]),
            'partnerCards' => $showPartner ? array_values($h['hands'][$partner]) : null,
            'actions' => $mySeat === null || $view['away'] ? [] : $game->availableActions($mySeat),
            'nextRaise' => TrucoGame::RAISE_NAMES[$h['pending']['to'] ?? $game->nextValue($h['value'])] ?? null,
            'counterRaise' => $h['pending'] && $h['pending']['to'] < TrucoGame::TARGET
                ? TrucoGame::RAISE_NAMES[$game->nextValue($h['pending']['to'])]
                : null,
            'lastHand' => $g['lastHand'] === null ? null : [
                ...$g['lastHand'],
                'rounds' => array_map(fn ($r) => [...$r, 'plays' => $this->hidePlays($r['plays'], $mySeat)], $g['lastHand']['rounds']),
                'table' => $this->hidePlays($g['lastHand']['table'], $mySeat),
            ],
        ];

        return $view;
    }

    /** Cartas cobertas só são vistas por quem as jogou. */
    private function hidePlays(array $plays, ?int $mySeat): array
    {
        return array_map(function ($p) use ($mySeat) {
            $covered = ! empty($p['covered']);

            return [
                'seat' => $p['seat'],
                'card' => $covered && $p['seat'] !== $mySeat ? null : $p['card'],
                'covered' => $covered,
            ];
        }, $plays);
    }

    /**
     * A última vaza fechada (desta mão ou, se a mão acabou de mudar, da
     * anterior), para a interface a mostrar uns segundos antes de limpar.
     */
    private function lastRound(array $g, ?int $mySeat): ?array
    {
        $rounds = $g['hand']['rounds'];
        $number = $g['handNumber'];

        if ($rounds === [] || $g['status'] === 'finished') {
            $last = $g['lastHand'];
            if ($last === null || $last['rounds'] === [] || $last['table'] !== []) {
                return null; // a mão acabou a meio de uma vaza (correram)
            }
            if ($g['status'] !== 'finished' && $last['number'] !== $number - 1) {
                return null;
            }
            $rounds = $last['rounds'];
            $number = $last['number'];
        }

        $index = count($rounds) - 1;
        $round = $rounds[$index];

        return [
            'id' => $number.'-'.$index,
            'winnerTeam' => $round['winnerTeam'],
            'winnerSeat' => $round['winnerSeat'] ?? null,
            'plays' => $this->hidePlays($round['plays'], $mySeat),
        ];
    }
}
