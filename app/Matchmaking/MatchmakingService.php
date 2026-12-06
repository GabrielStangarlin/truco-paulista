<?php

namespace App\Matchmaking;

use App\Events\MatchFound;
use App\Push\PushNotifier;
use App\Ranking\RankingService;
use App\Truco\BotLevel;
use App\Truco\RoomService;
use App\Truco\TrucoException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fila automática ("Jogar agora"). Junta 4 pessoas com pontos parecidos
 * numa sala nova; se ao fim de algum tempo não houver gente suficiente,
 * completa a mesa com bots.
 *
 * - A margem de pontos aceite cresce com a espera: ±100 no início, +50 a
 *   cada 10 s, até ±400.
 * - As equipas ficam equilibradas: o mais forte e o mais fraco contra os
 *   dois do meio.
 * - O nível dos bots segue a média de pontos das pessoas na mesa.
 * - Contas e convidados (1000 pontos) estão na mesma fila.
 *
 * O estado vive no mesmo cache das mesas (Redis em produção). Cada pessoa
 * recebe um código secreto: o aviso "encontrámos partida" vai pelo canal
 * público fila.{código}, que só ela conhece. Quem tem notificações push
 * ligadas recebe também uma no telemóvel e pode fechar o ecrã da fila
 * (fica nela mais tempo, ver truco.push.queue_expire).
 */
class MatchmakingService
{
    private const QUEUE_KEY = 'truco:fila';

    private const LOCK_KEY = 'truco:fila:lock';

    /** O ecrã da fila pergunta a cada 3 s: sem pedidos visíveis há 8 s, está noutra app. */
    private const VIEWING_GRACE = 8;

    public function __construct(
        private readonly RoomService $rooms,
        private readonly ?PushNotifier $push = null,
    ) {}

    private function store(): Repository
    {
        return Cache::store(config('truco.store'));
    }

    private function playerKey(string $playerId): string
    {
        return 'truco:fila:jogador:'.$playerId;
    }

    /** Chave do castigo de quem saiu de uma partida da fila (usada também pelo RoomService). */
    public static function penaltyKey(string $playerId): string
    {
        return 'truco:fila:castigo:'.$playerId;
    }

    /** Margem de pontos aceite para quem espera há $waited segundos. */
    public static function margin(int $waited): int
    {
        return min(400, 100 + 50 * intdiv(max(0, $waited), 10));
    }

    /** Nível dos bots para uma mesa com esta média de pontos (coerente com 800/1000/1200 do ranking). */
    public static function botLevelFor(float $average): BotLevel
    {
        return match (true) {
            $average <= 900 => BotLevel::Facil,
            $average <= 1100 => BotLevel::Medio,
            default => BotLevel::Dificil,
        };
    }

    /** Executa com o bloqueio da fila, para ninguém ser posto em duas salas. */
    private function locked(callable $callback): mixed
    {
        return $this->store()->lock(self::LOCK_KEY, 10)->block(5, $callback);
    }

    /** @return array<string, array> entradas da fila, por código secreto */
    private function entries(): array
    {
        return $this->store()->get(self::QUEUE_KEY, []);
    }

    private function saveEntries(array $entries): void
    {
        $this->store()->put(self::QUEUE_KEY, $entries, 60 * 60);
    }

    /** Segundos de castigo que faltam a quem saiu de uma partida da fila (0 se nenhum). */
    public function penaltyLeft(string $playerId): int
    {
        $until = $this->store()->get(self::penaltyKey($playerId));

        return $until === null ? 0 : max(0, $until - now()->getTimestamp());
    }

    /**
     * Entrar na fila. Cada pessoa só tem um lugar: entrar outra vez devolve
     * o mesmo código secreto.
     */
    public function join(string $playerId, string $name, ?int $rating = null): string
    {
        $left = $this->penaltyLeft($playerId);
        if ($left > 0) {
            throw new TrucoException("Saíste de uma partida da fila há pouco. Podes voltar a procurar daqui a {$left} s.");
        }

        return $this->locked(function () use ($playerId, $name, $rating) {
            $entries = $this->entries();
            $now = now()->getTimestamp();

            foreach ($entries as $token => $entry) {
                if ($entry['playerId'] === $playerId) {
                    $entries[$token]['seenAt'] = $now;
                    $this->saveEntries($entries);

                    return $token;
                }
            }

            $token = Str::random(32);
            $entries[$token] = [
                'token' => $token,
                'playerId' => $playerId,
                'name' => $name,
                'rating' => $rating ?? RankingService::GUEST,
                'account' => $rating !== null,
                'joinedAt' => $now,
                'seenAt' => $now,
                'viewedAt' => $now,
            ];
            $this->saveEntries($entries);
            $this->store()->put($this->playerKey($playerId), ['token' => $token, 'room' => null], 60 * 60);

            return $token;
        });
    }

    /** Sair da fila (cancelar a procura). */
    public function leave(string $playerId): void
    {
        $this->locked(function () use ($playerId) {
            $entries = array_filter($this->entries(), fn ($e) => $e['playerId'] !== $playerId);
            $this->saveEntries($entries);
            $this->store()->forget($this->playerKey($playerId));
        });
    }

    /**
     * Estado da procura para esta pessoa. Cada pedido conta como "ainda estou
     * aqui": quem fecha a página sai da fila ao fim de alguns segundos.
     * $visible = false quando o ecrã da fila está escondido (outra app).
     *
     * @return array{status: 'none'|'waiting'|'found', token?: string, room?: string, waited?: int, margin?: int, inQueue?: int}
     */
    public function status(string $playerId, bool $visible = true): array
    {
        $mine = $this->store()->get($this->playerKey($playerId));
        if ($mine === null) {
            return ['status' => 'none'];
        }
        if ($mine['room'] !== null) {
            return ['status' => 'found', 'token' => $mine['token'], 'room' => $mine['room']];
        }

        return $this->locked(function () use ($playerId, $mine, $visible) {
            $entries = $this->entries();
            $entry = $entries[$mine['token']] ?? null;
            if ($entry === null) {
                // Pode ter sido emparelhado entretanto.
                $mine = $this->store()->get($this->playerKey($playerId));

                return $mine !== null && $mine['room'] !== null
                    ? ['status' => 'found', 'token' => $mine['token'], 'room' => $mine['room']]
                    : ['status' => 'none'];
            }

            $now = now()->getTimestamp();
            $entries[$mine['token']]['seenAt'] = $now;
            if ($visible) {
                $entries[$mine['token']]['viewedAt'] = $now;
            }
            $this->saveEntries($entries);
            $waited = $now - $entry['joinedAt'];

            return [
                'status' => 'waiting',
                'token' => $mine['token'],
                'waited' => $waited,
                'margin' => self::margin($waited),
                'inQueue' => count($entries),
                'fillAfter' => (int) config('truco.queue_fill_after'),
            ];
        });
    }

    /**
     * Uma volta do emparelhamento (tarefa agendada a cada 2 s e também a cada
     * pedido de estado, como rede de segurança). Se outra volta estiver a
     * correr, não faz nada.
     *
     * @return array<int, string> códigos das salas criadas
     */
    public function tick(): array
    {
        $lock = $this->store()->lock(self::LOCK_KEY, 10);
        if (! $lock->get()) {
            return [];
        }

        try {
            return $this->matchQueue();
        } finally {
            $lock->release();
        }
    }

    private function matchQueue(): array
    {
        $now = now()->getTimestamp();
        $expire = (int) config('truco.queue_expire');
        $fillAfter = (int) config('truco.queue_fill_after');

        // Quem deixou de perguntar o estado (fechou a página) sai da fila. Com
        // notificações ligadas espera mais: o aviso chama-o quando houver mesa.
        $entries = $this->entries();
        $stale = array_column(array_filter($entries, fn ($e) => $now - $e['seenAt'] > $expire), 'playerId');
        $withPush = array_flip(($this->push ?? app(PushNotifier::class))->subscribed($stale));
        $pushExpire = (int) config('truco.push.queue_expire');

        $entries = array_filter($entries, function ($e) use ($now, $expire, $withPush, $pushExpire) {
            $limit = isset($withPush[$e['playerId']]) ? max($expire, $pushExpire) : $expire;
            if ($now - $e['seenAt'] <= $limit) {
                return true;
            }
            $this->store()->forget($this->playerKey($e['playerId']));

            return false;
        });

        // Os que esperam há mais tempo escolhem primeiro (têm a margem maior).
        $pending = $entries;
        uasort($pending, fn ($a, $b) => [$a['joinedAt'], $a['token']] <=> [$b['joinedAt'], $b['token']]);

        $groups = [];
        while ($pending !== []) {
            $anchor = array_shift($pending);
            $waited = $now - $anchor['joinedAt'];
            $margin = self::margin($waited);

            $candidates = array_filter($pending, fn ($e) => abs($e['rating'] - $anchor['rating']) <= $margin);
            uasort($candidates, fn ($a, $b) => [abs($a['rating'] - $anchor['rating']), $a['joinedAt']]
                <=> [abs($b['rating'] - $anchor['rating']), $b['joinedAt']]);

            if (count($candidates) >= 3) {
                $group = [$anchor, ...array_slice($candidates, 0, 3)];
            } elseif ($waited >= $fillAfter) {
                $group = [$anchor, ...$candidates]; // o resto da mesa são bots
            } else {
                continue;
            }

            foreach ($group as $member) {
                unset($pending[$member['token']], $entries[$member['token']]);
            }
            $groups[] = $group;
        }

        // Tira-os da fila antes de criar as salas: ninguém fica em duas.
        $this->saveEntries($entries);

        $codes = [];
        foreach ($groups as $group) {
            $codes[] = $this->createRoom($group);
        }

        return $codes;
    }

    /** Cria a sala com equipas equilibradas, começa a partida e avisa cada pessoa. */
    private function createRoom(array $group): string
    {
        $average = array_sum(array_column($group, 'rating')) / count($group);
        $level = self::botLevelFor($average);

        $slots = array_map(fn ($e) => ['player' => ['id' => $e['playerId'], 'name' => $e['name']], 'rating' => $e['rating']], $group);
        while (count($slots) < 4) {
            $slots[] = ['player' => null, 'rating' => RankingService::botRating($level)];
        }

        $room = $this->rooms->createFromQueue(self::balancedSeats($slots), $level);
        $now = now()->getTimestamp();

        foreach ($group as $member) {
            $this->store()->put($this->playerKey($member['playerId']), ['token' => $member['token'], 'room' => $room['code']], 60 * 5);
            rescue(fn () => event(new MatchFound($member['token'], $room['code'])));

            // Notificação só para quem não está a olhar para o ecrã da fila.
            if ($now - ($member['viewedAt'] ?? $member['seenAt']) >= self::VIEWING_GRACE) {
                rescue(fn () => ($this->push ?? app(PushNotifier::class))->notify($member['playerId'], [
                    'title' => 'Encontrámos partida! 🎉',
                    'body' => 'A tua mesa está pronta. Toca para jogar antes que um bot ocupe o teu lugar.',
                    'url' => '/s/'.$room['code'],
                    'tag' => 'mesa-'.$room['code'],
                ], 'mesa:'.$room['code'], 30, 120));
            }
        }

        return $room['code'];
    }

    /**
     * Equipas equilibradas: ordena por pontos e junta o mais forte com o mais
     * fraco (lugares 0 e 2) contra os dois do meio (lugares 1 e 3).
     *
     * @param  array<int, array{player: ?array, rating: int|float}>  $slots
     * @return array<int, ?array>
     */
    public static function balancedSeats(array $slots): array
    {
        usort($slots, fn ($a, $b) => $b['rating'] <=> $a['rating']);

        return [
            0 => $slots[0]['player'],
            1 => $slots[1]['player'],
            2 => $slots[3]['player'],
            3 => $slots[2]['player'],
        ];
    }
}
