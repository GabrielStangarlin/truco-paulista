<?php

namespace App\Ranking;

use App\Models\MatchPlayer;
use App\Models\TrucoMatch;
use App\Models\User;
use App\Truco\BotLevel;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Support\Facades\DB;

/**
 * Guarda as partidas terminadas e atualiza o ranking (ELO por equipa).
 *
 * Regras:
 * - Cada lugar tem uma força: conta = pontuação dela; convidado = 1000;
 *   bot = conforme o nível (fácil 800, médio 1000, difícil 1200).
 * - A força da equipa é a média dos dois lugares. O resultado esperado vem
 *   da fórmula ELO; ganhar a quem é mais forte dá mais pontos.
 * - Peso cheio (K = 32) quando a equipa adversária tem pelo menos uma conta;
 *   meio peso (K = 16) contra só bots e convidados.
 * - Só conta para o ranking quem estava sentado quando a partida começou.
 *   Quem entra a meio fica com a partida no histórico, mas sem pontos.
 *   Quem sai a meio continua responsável pelo resultado (o bot joga por ele).
 * - Nas partidas da fila automática, quem sai a meio e não volta conta
 *   como derrota no ranking, mesmo que o bot ganhe por ele.
 */
class RankingService
{
    public const START = 1000;

    public const GUEST = 1000;

    public const FLOOR = 100;

    public const K_ACCOUNTS = 32;

    public const K_BOTS = 16;

    /** Força atribuída aos bots de cada nível. */
    public static function botRating(BotLevel $level): int
    {
        return match ($level) {
            BotLevel::Facil => 800,
            BotLevel::Medio => 1000,
            BotLevel::Dificil => 1200,
        };
    }

    /** Id da conta por trás de um id de jogador ("u:12"), ou null para convidados e bots. */
    public static function userIdOf(?string $playerId): ?int
    {
        if ($playerId === null || ! str_starts_with($playerId, 'u:')) {
            return null;
        }

        $id = substr($playerId, 2);

        return ctype_digit($id) ? (int) $id : null;
    }

    /** Resultado esperado (0 a 1) de quem tem a força $mine contra $theirs. */
    public static function expected(float $mine, float $theirs): float
    {
        return 1 / (1 + 10 ** (($theirs - $mine) / 400));
    }

    /**
     * Grava a partida terminada e devolve a mudança de pontos por lugar
     * (null quando o lugar não conta para o ranking).
     *
     * @return array<int, ?int>
     */
    public function record(array $room): array
    {
        return $this->recordMatch($room)['changes'];
    }

    /**
     * O mesmo que record(), devolvendo também a partida gravada (a
     * progressão precisa dela para ligar o XP à partida).
     *
     * @return array{match: TrucoMatch, changes: array<int, ?int>}
     */
    public function recordMatch(array $room): array
    {
        $game = $room['game'];

        return DB::transaction(function () use ($room, $game) {
            $match = TrucoMatch::create([
                'room_code' => $room['code'],
                'players' => $room['seats'],
                'score_team_a' => $game['score'][0],
                'score_team_b' => $game['score'][1],
                'winner_team' => $game['winnerTeam'],
                'hands_played' => $game['handNumber'],
                'bot_level' => RoomService::botLevel($room)->value,
            ]);

            // Contas sentadas, bloqueadas para duas partidas ao mesmo tempo não se pisarem.
            $userIds = array_filter(array_map(
                fn ($p) => $p === null || $p['bot'] ? null : self::userIdOf($p['id']),
                $room['seats'],
            ));
            $users = User::whereIn('id', $userIds)->lockForUpdate()->get()->keyBy('id');

            $strength = [];
            $rated = [];
            foreach ($room['seats'] as $seat => $player) {
                $user = $player === null || $player['bot'] ? null : $users->get(self::userIdOf($player['id']));
                $strength[$seat] = match (true) {
                    $player === null || $player['bot'] => self::botRating(RoomService::botLevel($room)),
                    $user !== null => $user->rating,
                    default => self::GUEST,
                };
                $startedHere = ($room['startSeats'][$seat] ?? null) === ($player['id'] ?? false);
                $rated[$seat] = $user !== null && $startedHere ? $user : null;
            }

            $teamStrength = fn (int $team) => ($strength[$team] + $strength[$team + 2]) / 2;
            $hasAccount = fn (int $team) => $users->has(self::userIdOf($room['seats'][$team]['id'] ?? null) ?? 0)
                || $users->has(self::userIdOf($room['seats'][$team + 2]['id'] ?? null) ?? 0);

            $changes = [];
            foreach ($room['seats'] as $seat => $player) {
                $team = TrucoGame::team($seat);
                $won = $game['winnerTeam'] === $team;
                $user = $rated[$seat];
                $change = null;

                if ($user !== null) {
                    $k = $hasAccount(1 - $team) ? self::K_ACCOUNTS : self::K_BOTS;
                    $expected = self::expected($teamStrength($team), $teamStrength(1 - $team));
                    // Na fila, quem saiu a meio e não voltou conta como derrota, mesmo que o bot ganhe.
                    $abandoned = RoomService::origin($room) === 'fila' && ($player['awayReason'] ?? null) === 'left';
                    $change = (int) round($k * (($won && ! $abandoned ? 1 : 0) - $expected));
                    $before = $user->rating;
                    $after = max(self::FLOOR, $before + $change);
                    $change = $after - $before;

                    $user->forceFill([
                        'rating' => $after,
                        'rating_peak' => max($user->rating_peak, $after),
                        'rated_matches' => $user->rated_matches + 1,
                    ])->save();
                }

                MatchPlayer::create([
                    'truco_match_id' => $match->id,
                    'user_id' => $player === null || $player['bot'] ? null : $users->get(self::userIdOf($player['id']))?->id,
                    'seat' => $seat,
                    'team' => $team,
                    'name' => $player['name'] ?? 'Bot',
                    'is_bot' => $player === null || $player['bot'],
                    'won' => $won,
                    'rated' => $user !== null,
                    'trucos_called' => $room['trucos'][$seat] ?? 0,
                    'rating_before' => $user !== null ? $before : null,
                    'rating_after' => $user !== null ? $after : null,
                ]);

                $changes[$seat] = $change;
            }

            return ['match' => $match, 'changes' => $changes];
        });
    }

    /**
     * Estatísticas de uma conta, calculadas a partir das partidas guardadas.
     *
     * @return array{played:int, won:int, lost:int, winRate:int, trucos:int, rated:int}
     */
    public function stats(User $user): array
    {
        $row = $user->matchSeats()
            ->selectRaw('count(*) as played, coalesce(sum(case when won then 1 else 0 end), 0) as won, coalesce(sum(trucos_called), 0) as trucos')
            ->first();

        $played = (int) $row->played;
        $won = (int) $row->won;

        return [
            'played' => $played,
            'won' => $won,
            'lost' => $played - $won,
            'winRate' => $played === 0 ? 0 : (int) round(100 * $won / $played),
            'trucos' => (int) $row->trucos,
            'rated' => $user->rated_matches,
        ];
    }

    /** Posição da conta no ranking (null se ainda não jogou partidas a contar). */
    public function position(User $user): ?int
    {
        if ($user->rated_matches === 0) {
            return null;
        }

        return User::where('rated_matches', '>', 0)
            ->where(fn ($q) => $q->where('rating', '>', $user->rating)
                ->orWhere(fn ($q) => $q->where('rating', $user->rating)->where('id', '<', $user->id)))
            ->count() + 1;
    }
}
