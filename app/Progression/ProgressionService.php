<?php

namespace App\Progression;

use App\Models\MatchPlayer;
use App\Models\TrucoMatch;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserMission;
use App\Models\XpEvent;
use App\Ranking\RankingService;
use App\Truco\BotLevel;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Progressão das contas: XP, níveis, conquistas e missões diárias.
 *
 * Tudo é calculado no servidor no fim de cada partida, logo a seguir ao
 * ranking. Só contas ganham progressão. As regras estão em
 * config/truco_progressao.php, as conquistas em config/truco_conquistas.php
 * e as missões em config/truco_missoes.php.
 */
class ProgressionService
{
    // ------------------------------------------------------------------
    // Níveis
    // ------------------------------------------------------------------

    /** XP total necessário para chegar a um nível (nível 1 = 0 XP). */
    public static function xpForLevel(int $level): int
    {
        return intdiv(config('truco_progressao.passo_nivel') * ($level - 1) * $level, 2);
    }

    public static function levelFor(int $xp): int
    {
        $level = 1;
        while (self::xpForLevel($level + 1) <= $xp) {
            $level++;
        }

        return $level;
    }

    public static function title(int $level): string
    {
        $title = 'Patinho';
        foreach (config('truco_progressao.titulos') as $from => $name) {
            if ($level >= $from) {
                $title = $name;
            }
        }

        return $title;
    }

    /**
     * Resumo para a interface: nível, título e quanto falta para o próximo.
     *
     * @return array{level:int, title:string, xp:int, current:int, needed:int, percent:int}
     */
    public static function levelInfo(int $xp): array
    {
        $level = self::levelFor($xp);
        $start = self::xpForLevel($level);
        $needed = self::xpForLevel($level + 1) - $start;

        return [
            'level' => $level,
            'title' => self::title($level),
            'xp' => $xp,
            'current' => $xp - $start,
            'needed' => $needed,
            'percent' => (int) floor(100 * ($xp - $start) / $needed),
        ];
    }

    // ------------------------------------------------------------------
    // Dia (primeira vitória do dia, limite contra bots, missões)
    // ------------------------------------------------------------------

    public static function today(): string
    {
        return Carbon::now(config('truco_progressao.timezone'))->toDateString();
    }

    // ------------------------------------------------------------------
    // Factos de um lugar na partida
    // ------------------------------------------------------------------

    /** Contadores vazios de uma equipa (a sala vai somando em RoomService). */
    public static function emptyTeamTally(): array
    {
        return ['handsWon' => 0, 'trucosWon' => 0, 'elevenWon' => 0, 'ironWon' => 0, 'bestValue' => 0, 'zeroVsTen' => false];
    }

    /**
     * O que aconteceu a este lugar na partida terminada, a partir dos
     * contadores que a sala foi somando. Também se grava em match_players.stats.
     */
    public static function seatStats(array $room, int $seat): array
    {
        $game = $room['game'];
        $team = TrucoGame::team($seat);
        $other = 1 - $team;
        $player = $room['seats'][$seat];
        $tally = $room['tally']['teams'][$team] ?? self::emptyTeamTally();
        $hands = max(1, (int) $game['handNumber']);
        $present = min($hands, (int) ($room['tally']['present'][$seat] ?? $hands));
        $teamWon = $game['winnerTeam'] === $team;
        $left = ! empty($player['away']) && ($player['awayReason'] ?? null) === 'left';

        $opponents = [$room['seats'][$other], $room['seats'][$other + 2]];
        $isAccount = fn (?array $p) => $p !== null && ! $p['bot'] && RankingService::userIdOf($p['id']) !== null;
        $myId = $player['id'] ?? null;
        $otherAccounts = array_filter($room['seats'], fn ($p) => $isAccount($p) && $p['id'] !== $myId);

        return [
            'won' => $teamWon && ! $left, // quem saiu não conta a vitória
            'teamWon' => $teamWon,
            'left' => $left,
            'hands' => $hands,
            'present' => $present,
            'handsWon' => $tally['handsWon'],
            'trucosCalled' => (int) ($room['trucos'][$seat] ?? 0),
            'trucosWon' => $tally['trucosWon'],
            'elevenWon' => $tally['elevenWon'],
            'ironWon' => $tally['ironWon'],
            'bestValue' => $tally['bestValue'],
            'comeback' => $teamWon && $tally['zeroVsTen'],
            'shutout' => $teamWon && $game['score'][$other] === 0,
            'vsHardBots' => RoomService::botLevel($room) === BotLevel::Dificil
                && (($opponents[0]['bot'] ?? true) || ($opponents[1]['bot'] ?? true)),
            'vsAccounts' => $isAccount($opponents[0]) || $isAccount($opponents[1]),
            'onlyBots' => $otherAccounts === [],
        ];
    }

    // ------------------------------------------------------------------
    // Fim da partida
    // ------------------------------------------------------------------

    /**
     * Dá XP, avança missões e desbloqueia conquistas das contas sentadas.
     * Deve correr na mesma transação que grava a partida.
     *
     * @return array<int, ?array> resumo por lugar (null para convidados e bots)
     */
    public function record(array $room, TrucoMatch $match): array
    {
        $results = array_fill(0, TrucoGame::SEATS, null);
        $day = self::today();

        $accountOf = fn (?array $p) => $p === null || $p['bot'] ? null : RankingService::userIdOf($p['id']);
        $users = User::whereIn('id', array_filter(array_map($accountOf, $room['seats'])))
            ->lockForUpdate()->get()->keyBy('id');

        foreach ($room['seats'] as $seat => $player) {
            if ($player === null || $player['bot']) {
                continue;
            }

            $stats = self::seatStats($room, $seat);
            $user = $users->get($accountOf($player));
            $row = MatchPlayer::where('truco_match_id', $match->id)->where('seat', $seat);

            if ($user === null) {
                $row->update(['stats' => json_encode($stats)]);

                continue;
            }

            $results[$seat] = $this->award($user, $stats, $match, $room, $day);
            $row->update(['stats' => json_encode($stats), 'xp' => $results[$seat]['xp']]);
        }

        return $results;
    }

    private function award(User $user, array $stats, TrucoMatch $match, array $room, string $day): array
    {
        $rules = config('truco_progressao');
        $progress = $user->progress ?? [];
        if (($progress['day'] ?? null) !== $day) {
            $progress = [...$progress, 'day' => $day, 'dayMatches' => 0, 'dayBotMatches' => 0, 'dayWins' => 0];
        }

        // XP da partida.
        $share = $stats['present'] / $stats['hands'];
        $breakdown = [
            'jogar' => $rules['xp']['jogar'] * $share,
            'vitoria' => $stats['won'] ? $rules['xp']['vitoria'] : 0,
            'trucos' => $rules['xp']['truco_ganho'] * $stats['trucosWon'] * $share,
        ];

        $multiplier = 1.0;
        if ($stats['onlyBots']) {
            $progress['dayBotMatches']++;
            if (RoomService::botLevel($room) === BotLevel::Facil) {
                $multiplier *= $rules['bots']['facil'];
            }
            if ($progress['dayBotMatches'] > $rules['bots']['partidas_dia']) {
                $multiplier *= $rules['bots']['depois_do_limite'];
            }
        }
        $breakdown = array_map(fn ($v) => (int) round($v * $multiplier), $breakdown);
        $breakdown['primeiraDoDia'] = $stats['won'] && $progress['dayWins'] === 0 ? $rules['xp']['primeira_vitoria_dia'] : 0;
        $matchXp = array_sum($breakdown);

        $progress['dayMatches']++;
        $progress['dayWins'] += $stats['won'] ? 1 : 0;

        // Totais usados pelas conquistas.
        $amounts = self::amounts($stats);
        $totals = $progress['totals'] ?? [];
        foreach ($amounts as $key => $value) {
            $totals[$key] = ($totals[$key] ?? 0) + $value;
        }
        $progress['totals'] = $totals;

        XpEvent::create([
            'user_id' => $user->id,
            'truco_match_id' => $match->id,
            'source' => 'partida',
            'reference' => 'partida:'.$match->id,
            'amount' => $matchXp,
            'details' => ['breakdown' => $breakdown, 'multiplier' => $multiplier],
        ]);

        // Missões do dia.
        $completed = [];
        $missionXp = 0;
        foreach ($this->missionsFor($user, $day) as $mission) {
            if ($mission->completed_at !== null) {
                continue;
            }
            $add = $amounts[config("truco_missoes.{$mission->mission}.tipo")] ?? 0;
            if ($add === 0) {
                continue;
            }
            $mission->progress = min($mission->target, $mission->progress + $add);
            if ($mission->progress >= $mission->target) {
                $mission->completed_at = now();
                $missionXp += $mission->xp;
                $completed[] = ['text' => $mission->text(), 'xp' => $mission->xp];
                XpEvent::create([
                    'user_id' => $user->id,
                    'truco_match_id' => $match->id,
                    'source' => 'missao',
                    'reference' => 'missao:'.$mission->id,
                    'amount' => $mission->xp,
                    'details' => ['mission' => $mission->mission, 'day' => $day],
                ]);
            }
            $mission->save();
        }

        $levelBefore = $user->level;
        $user->xp += $matchXp + $missionXp;
        $user->level = self::levelFor($user->xp);
        $user->progress = $progress;
        $user->save();

        $unlocked = $this->unlockAchievements($user, $stats, $totals, $match);

        return [
            'xp' => $matchXp + $missionXp,
            'matchXp' => $matchXp,
            'breakdown' => $breakdown,
            'reduced' => $multiplier < 1,
            'levelUp' => $user->level > $levelBefore,
            'level' => self::levelInfo($user->xp),
            'missions' => $completed,
            'achievements' => $unlocked,
        ];
    }

    /**
     * Quanto esta partida soma a cada contador (conquistas e missões usam os mesmos nomes).
     *
     * @return array<string, int>
     */
    public static function amounts(array $stats): array
    {
        return [
            'partidas' => 1,
            'vitorias' => $stats['won'] ? 1 : 0,
            'vitorias_dificil' => $stats['won'] && $stats['vsHardBots'] ? 1 : 0,
            'vitorias_contas' => $stats['won'] && $stats['vsAccounts'] ? 1 : 0,
            'trucos_pedidos' => $stats['trucosCalled'],
            'trucos_ganhos' => $stats['trucosWon'],
            'maos_ganhas' => $stats['handsWon'],
            'maos_onze' => $stats['elevenWon'],
        ];
    }

    /** Factos de uma partida que desbloqueiam conquistas do tipo "partida". */
    private static function facts(array $stats): array
    {
        return [
            'seis' => $stats['bestValue'] >= 6,
            'doze' => $stats['bestValue'] >= 12,
            'virada' => $stats['comeback'],
            'ferro' => $stats['ironWon'] > 0,
            'limpa' => $stats['shutout'],
        ];
    }

    /** @return list<array{key:string, name:string, description:string, icon:string}> */
    private function unlockAchievements(User $user, array $stats, array $totals, TrucoMatch $match): array
    {
        $have = $user->achievements()->pluck('achievement')->all();
        $facts = self::facts($stats);
        $unlocked = [];

        foreach (config('truco_conquistas') as $key => $a) {
            if (in_array($key, $have, true)) {
                continue;
            }

            $earned = match ($a['tipo']) {
                'total' => ($totals[$a['contador']] ?? 0) >= $a['alvo'],
                'partida' => $facts[$a['facto']] ?? false,
                'nivel' => $user->level >= $a['alvo'],
                default => false,
            };
            if (! $earned) {
                continue;
            }

            UserAchievement::create(['user_id' => $user->id, 'achievement' => $key, 'truco_match_id' => $match->id]);
            $unlocked[] = self::achievementView($key, $a);
        }

        return $unlocked;
    }

    /**
     * Conquista do tutorial: desbloqueia uma só vez, quando a conta acabou
     * todas as lições. Devolve a conquista se for nova.
     */
    public function unlockTutorial(User $user): ?array
    {
        $key = collect(config('truco_conquistas'))->search(fn ($a) => $a['tipo'] === 'tutorial');
        if ($key === false) {
            return null;
        }

        $achievement = UserAchievement::firstOrCreate(['user_id' => $user->id, 'achievement' => $key]);

        return $achievement->wasRecentlyCreated ? self::achievementView($key, config('truco_conquistas')[$key]) : null;
    }

    private static function achievementView(string $key, array $a): array
    {
        return ['key' => $key, 'name' => $a['nome'], 'description' => $a['descricao'], 'icon' => $a['icone']];
    }

    // ------------------------------------------------------------------
    // Conquistas no perfil
    // ------------------------------------------------------------------

    /**
     * Todas as conquistas, com a data em que a conta as desbloqueou (ou null).
     *
     * @return list<array>
     */
    public function achievementsOf(User $user): array
    {
        $have = $user->achievements()->pluck('created_at', 'achievement');

        return collect(config('truco_conquistas'))
            ->map(fn ($a, $key) => [
                ...self::achievementView($key, $a),
                'unlockedAt' => $have->has($key) ? $have[$key]->toIso8601String() : null,
            ])
            ->sortBy(fn ($a) => $a['unlockedAt'] === null ? 1 : 0)
            ->values()
            ->all();
    }

    // ------------------------------------------------------------------
    // Missões diárias
    // ------------------------------------------------------------------

    /**
     * Missões do dia da conta. São criadas na primeira vez que se pedem nesse
     * dia (ao abrir a página inicial ou no fim de uma partida). O sorteio
     * depende só da conta e do dia, por isso dois pedidos ao mesmo tempo
     * escolhem as mesmas missões.
     *
     * @return Collection<int, UserMission>
     */
    public function missionsFor(User $user, ?string $day = null): Collection
    {
        $day ??= self::today();
        $missions = $user->missions()->where('day', $day)->orderBy('id')->get();
        if ($missions->isNotEmpty()) {
            return $missions;
        }

        $catalog = config('truco_missoes');
        if ($catalog === []) {
            return $missions;
        }
        $random = new Randomizer(new Mt19937(crc32($user->id.'|'.$day)));
        $keys = $random->pickArrayKeys($catalog, min(config('truco_progressao.missoes_por_dia'), count($catalog)));

        UserMission::insertOrIgnore(array_map(fn ($key) => [
            'user_id' => $user->id,
            'day' => $day,
            'mission' => $key,
            'progress' => 0,
            'target' => $catalog[$key]['alvo'],
            'xp' => $catalog[$key]['xp'],
            'created_at' => now(),
            'updated_at' => now(),
        ], $keys));

        return $user->missions()->where('day', $day)->orderBy('id')->get();
    }

    /** Missões de hoje prontas para a interface. */
    public function missionsView(User $user): array
    {
        return $this->missionsFor($user)->map(fn (UserMission $m) => [
            'key' => $m->mission,
            'text' => $m->text(),
            'progress' => $m->progress,
            'target' => $m->target,
            'xp' => $m->xp,
            'done' => $m->completed_at !== null,
        ])->all();
    }

    /** Apaga missões com mais dias do que o configurado. Corre pela tarefa agendada. */
    public function pruneMissions(): int
    {
        $limit = Carbon::now(config('truco_progressao.timezone'))
            ->subDays(config('truco_progressao.missoes_guardar_dias'))
            ->toDateString();

        return UserMission::where('day', '<', $limit)->delete();
    }
}
