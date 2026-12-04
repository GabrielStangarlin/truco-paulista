<?php

namespace Tests\Feature;

use App\Models\MatchPlayer;
use App\Models\User;
use App\Models\UserMission;
use App\Models\XpEvent;
use App\Progression\ProgressionService;
use App\Ranking\RankingService;
use App\Truco\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProgressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sem missões, para o XP das partidas ser fácil de verificar (há testes próprios para elas).
        config(['truco_missoes' => []]);
    }

    private function human(string $id, string $name, array $extra = []): array
    {
        return ['id' => $id, 'name' => $name, 'bot' => false, 'away' => false, ...$extra];
    }

    private function bot(int $seat): array
    {
        return ['id' => 'bot-'.$seat, 'name' => 'Bot '.$seat, 'bot' => true, 'persona' => 'provocador'];
    }

    private function team(array $overrides = []): array
    {
        return [...ProgressionService::emptyTeamTally(), ...$overrides];
    }

    /** Sala terminada com 9 mãos; a equipa 0 ganhou 2 trucos. */
    private function finishedRoom(array $seats, int $winnerTeam, array $options = []): array
    {
        return [
            'code' => 'TESTE1',
            'seats' => $seats,
            'botLevel' => $options['level'] ?? 'medio',
            'startSeats' => array_map(fn ($p) => $p['id'], $seats),
            'trucos' => [2, 0, 1, 0],
            'tally' => [
                'present' => $options['present'] ?? [9, 9, 9, 9],
                'teams' => $options['teams'] ?? [$this->team(['handsWon' => 6, 'trucosWon' => 2, 'bestValue' => 3]), $this->team(['handsWon' => 3, 'bestValue' => 1])],
            ],
            'game' => [
                'status' => 'finished',
                'score' => $options['score'] ?? ($winnerTeam === 0 ? [12, 7] : [5, 12]),
                'winnerTeam' => $winnerTeam,
                'handNumber' => 9,
            ],
        ];
    }

    private function vsBots(User $user, int $winnerTeam = 0, array $options = []): array
    {
        return $this->finishedRoom([$this->human('u:'.$user->id, $user->name), $this->bot(1), $this->bot(2), $this->bot(3)], $winnerTeam, $options);
    }

    /** Grava a partida como o RoomService faz e devolve o resumo de progressão por lugar. */
    private function record(array $room): array
    {
        $saved = app(RankingService::class)->recordMatch($room);

        return app(ProgressionService::class)->record($room, $saved['match']);
    }

    #[Test]
    public function vitoria_contra_bots_da_xp_de_jogar_ganhar_trucos_e_primeira_do_dia(): void
    {
        $user = User::factory()->create();

        $result = $this->record($this->vsBots($user))[0];

        // 20 por jogar + 30 por ganhar + 2 trucos × 5 + 10 da primeira vitória do dia.
        $this->assertSame(['jogar' => 20, 'vitoria' => 30, 'trucos' => 10, 'primeiraDoDia' => 10], $result['breakdown']);
        $this->assertSame(70, $result['xp']);
        $this->assertSame(70, $user->fresh()->xp);
        $this->assertSame(70, MatchPlayer::firstWhere('user_id', $user->id)->xp);
        $this->assertDatabaseHas('xp_events', ['user_id' => $user->id, 'source' => 'partida', 'amount' => 70]);
    }

    #[Test]
    public function a_primeira_vitoria_do_dia_so_conta_uma_vez_e_volta_no_dia_seguinte(): void
    {
        $user = User::factory()->create();

        $this->assertSame(10, $this->record($this->vsBots($user))[0]['breakdown']['primeiraDoDia']);
        $this->assertSame(0, $this->record($this->vsBots($user))[0]['breakdown']['primeiraDoDia']);

        Carbon::setTestNow(now()->addDay());
        $this->assertSame(10, $this->record($this->vsBots($user))[0]['breakdown']['primeiraDoDia']);
        Carbon::setTestNow();
    }

    #[Test]
    public function derrota_da_so_o_xp_de_jogar(): void
    {
        $user = User::factory()->create();

        $result = $this->record($this->vsBots($user, winnerTeam: 1))[0];

        // A equipa 0 ganhou 2 trucos mesmo a perder a partida.
        $this->assertSame(30, $result['xp']);
        $this->assertSame(0, $result['breakdown']['vitoria']);
    }

    #[Test]
    public function bots_faceis_valem_menos(): void
    {
        $user = User::factory()->create();

        $result = $this->record($this->vsBots($user, options: ['level' => 'facil']))[0];

        // Cada parcela × 0,75 e arredondada (15 + 23 + 8), mais 10 da primeira vitória (não é reduzida).
        $this->assertSame(56, $result['xp']);
        $this->assertTrue($result['reduced']);
    }

    #[Test]
    public function depois_de_10_partidas_contra_bots_no_dia_o_xp_passa_a_metade(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['progress' => ['day' => ProgressionService::today(), 'dayMatches' => 10, 'dayBotMatches' => 10, 'dayWins' => 1]])->save();

        $result = $this->record($this->vsBots($user))[0];

        $this->assertSame(30, $result['xp']); // (20 + 30 + 10) × 0,5
        $this->assertSame(11, $user->fresh()->progress['dayBotMatches']);
    }

    #[Test]
    public function com_outra_conta_na_mesa_nao_ha_limite_de_bots(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $a->forceFill(['progress' => ['day' => ProgressionService::today(), 'dayMatches' => 20, 'dayBotMatches' => 20, 'dayWins' => 1]])->save();
        $room = $this->finishedRoom([$this->human('u:'.$a->id, 'A'), $this->human('u:'.$b->id, 'B'), $this->bot(2), $this->bot(3)], 0);

        $results = $this->record($room);

        $this->assertSame(60, $results[0]['xp']);
        $this->assertFalse($results[0]['reduced']);
        $this->assertSame(20, $results[1]['xp']); // perdeu e a equipa 1 não ganhou trucos
    }

    #[Test]
    public function quem_entra_a_meio_ganha_xp_proporcional_as_maos_jogadas(): void
    {
        $user = User::factory()->create();

        $result = $this->record($this->vsBots($user, options: ['present' => [3, 9, 9, 9]]))[0];

        // 20 × 3/9 ≈ 7, trucos 10 × 3/9 ≈ 3; a vitória conta inteira.
        $this->assertSame(['jogar' => 7, 'vitoria' => 30, 'trucos' => 3, 'primeiraDoDia' => 10], $result['breakdown']);
    }

    #[Test]
    public function quem_sai_da_mesa_nao_recebe_a_vitoria(): void
    {
        $user = User::factory()->create();
        $room = $this->finishedRoom([
            $this->human('u:'.$user->id, 'Gabriel', ['away' => true, 'awayReason' => 'left']), $this->bot(1), $this->bot(2), $this->bot(3),
        ], 0, ['present' => [5, 9, 9, 9]]);

        $result = $this->record($room)[0];

        $this->assertSame(0, $result['breakdown']['vitoria']);
        $this->assertSame(0, $result['breakdown']['primeiraDoDia']);
        $this->assertSame(0, $user->fresh()->progress['totals']['vitorias']);
    }

    #[Test]
    public function convidados_e_bots_nao_ganham_xp_mas_os_factos_ficam_guardados(): void
    {
        $room = $this->finishedRoom([$this->human('uuid-convidado', 'Zé'), $this->bot(1), $this->bot(2), $this->bot(3)], 0);

        $this->assertSame([null, null, null, null], $this->record($room));
        $this->assertSame(0, XpEvent::count());
        $seat = MatchPlayer::firstWhere('name', 'Zé');
        $this->assertNull($seat->xp);
        $this->assertSame(2, $seat->stats['trucosWon']);
    }

    #[Test]
    public function o_nivel_sobe_e_avisa(): void
    {
        $user = User::factory()->create(['xp' => 90]);

        $result = $this->record($this->vsBots($user))[0];

        $this->assertTrue($result['levelUp']);
        $this->assertSame(2, $result['level']['level']);
        $this->assertSame(2, $user->fresh()->level);
        $this->assertSame(160, $user->fresh()->xp);
    }

    #[Test]
    public function cada_conquista_so_desbloqueia_uma_vez(): void
    {
        $user = User::factory()->create();

        $first = collect($this->record($this->vsBots($user))[0]['achievements'])->pluck('key');
        $second = collect($this->record($this->vsBots($user))[0]['achievements'])->pluck('key');

        $this->assertContains('primeira_vitoria', $first);
        $this->assertNotContains('primeira_vitoria', $second);
        $this->assertDatabaseCount('user_achievements', $first->count() + $second->count());
    }

    #[Test]
    public function conquistas_de_partida_doze_virada_e_pneu(): void
    {
        $user = User::factory()->create();
        $teams = [$this->team(['handsWon' => 5, 'bestValue' => 12, 'zeroVsTen' => true]), $this->team()];

        $keys = collect($this->record($this->vsBots($user, options: ['teams' => $teams, 'score' => [12, 0]]))[0]['achievements'])->pluck('key');

        $this->assertContains('seis', $keys);
        $this->assertContains('doze', $keys);
        $this->assertContains('virada', $keys);
        $this->assertContains('limpa', $keys);
        $this->assertNotContains('ferro', $keys);
    }

    #[Test]
    public function vencer_bots_dificeis_desbloqueia_doma_bots(): void
    {
        $user = User::factory()->create();

        $medio = collect($this->record($this->vsBots($user))[0]['achievements'])->pluck('key');
        $dificil = collect($this->record($this->vsBots($user, options: ['level' => 'dificil']))[0]['achievements'])->pluck('key');

        $this->assertNotContains('dificil', $medio);
        $this->assertContains('dificil', $dificil);
    }

    #[Test]
    public function as_missoes_do_dia_sao_criadas_uma_vez_e_sempre_as_mesmas(): void
    {
        config(['truco_missoes' => require config_path('truco_missoes.php')]);
        $user = User::factory()->create();
        $service = app(ProgressionService::class);

        $first = $service->missionsFor($user)->pluck('mission');
        $again = $service->missionsFor($user)->pluck('mission');

        $this->assertCount(3, $first);
        $this->assertSame($first->all(), $again->all());
        $this->assertSame(3, UserMission::count());
    }

    #[Test]
    public function as_missoes_renovam_a_meia_noite_de_lisboa(): void
    {
        config(['truco_missoes' => require config_path('truco_missoes.php')]);
        $user = User::factory()->create();
        $service = app(ProgressionService::class);

        // 23:59 em Lisboa (inverno, igual a UTC) e um minuto depois já é outro dia.
        Carbon::setTestNow(Carbon::parse('2026-12-04 23:59:00', 'Europe/Lisbon'));
        $service->missionsFor($user);
        Carbon::setTestNow(Carbon::parse('2026-12-05 00:01:00', 'Europe/Lisbon'));
        $service->missionsFor($user);
        Carbon::setTestNow();

        $this->assertSame(['2026-12-04', '2026-12-05'], UserMission::orderBy('day')->distinct()->pluck('day')->map(fn ($d) => substr($d, 0, 10))->all());
    }

    #[Test]
    public function completar_uma_missao_da_o_xp_dela_uma_so_vez(): void
    {
        config(['truco_missoes' => [
            'ganhar_2' => ['texto' => 'Ganha 2 partidas', 'tipo' => 'vitorias', 'alvo' => 2, 'xp' => 40],
            'pedir_truco_5' => ['texto' => 'Pede truco 5 vezes', 'tipo' => 'trucos_pedidos', 'alvo' => 5, 'xp' => 25],
        ]]);
        $user = User::factory()->create();

        $first = $this->record($this->vsBots($user))[0];
        $second = $this->record($this->vsBots($user))[0];
        $third = $this->record($this->vsBots($user))[0];

        $this->assertSame([], $first['missions']);
        $this->assertSame([['text' => 'Ganha 2 partidas', 'xp' => 40]], $second['missions']);
        $this->assertSame($second['matchXp'] + 40, $second['xp']);
        // À terceira partida já pediu 6 trucos (2 por partida).
        $this->assertSame([['text' => 'Pede truco 5 vezes', 'xp' => 25]], $third['missions']);
        $this->assertSame(2, XpEvent::where('source', 'missao')->count());

        $fourth = $this->record($this->vsBots($user))[0];
        $this->assertSame([], $fourth['missions']);
    }

    #[Test]
    public function a_tarefa_agendada_apaga_missoes_antigas(): void
    {
        $user = User::factory()->create();
        UserMission::create(['user_id' => $user->id, 'day' => now()->subDays(30)->toDateString(), 'mission' => 'ganhar_2', 'target' => 2, 'xp' => 40]);
        UserMission::create(['user_id' => $user->id, 'day' => ProgressionService::today(), 'mission' => 'ganhar_2', 'target' => 2, 'xp' => 40]);

        $this->artisan('truco:limpar-missoes')->assertSuccessful();

        $this->assertSame(1, UserMission::count());
    }

    #[Test]
    public function a_pagina_inicial_mostra_as_missoes_so_a_contas(): void
    {
        config(['truco_missoes' => require config_path('truco_missoes.php')]);
        $user = User::factory()->create();

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('missions', null));
        $this->actingAs($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('missions', 3)
            ->where('missions.0.progress', 0)
            ->where('missions.0.done', false)
            ->where('auth.user.level.level', 1)
            ->where('auth.user.level.title', 'Patinho'));
    }

    #[Test]
    public function o_perfil_mostra_nivel_conquistas_e_xp_de_cada_partida(): void
    {
        $user = User::factory()->create();
        $this->record($this->vsBots($user));

        $this->get("/jogadores/{$user->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Profile')
                ->where('player.level.xp', 70)
                ->has('achievements', count(config('truco_conquistas')))
                ->where('achievements.0.key', 'primeira_vitoria')
                ->whereNot('achievements.0.unlockedAt', null)
                ->where('history.0.xp', 70));
    }

    #[Test]
    public function uma_partida_completa_conta_as_maos_e_mostra_o_xp_so_a_quem_o_ganhou(): void
    {
        $user = User::factory()->create(['name' => 'Gabriel']);
        $response = $this->actingAs($user)->post('/salas', ['bot_level' => 'medio']);
        $code = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->actingAs($user)->post("/s/{$code}/comecar");

        $guard = 0;
        do {
            $state = $this->actingAs($user)->getJson("/s/{$code}/estado")->json();
            if ($state['game']['status'] === 'finished') {
                break;
            }
            $actions = $state['game']['actions'];
            $move = match (true) {
                in_array('eleven_play', $actions) => ['action' => 'eleven_play'],
                in_array('accept', $actions) => ['action' => 'accept'],
                in_array('truco', $actions) => ['action' => 'truco'],
                default => ['action' => 'play', 'card' => $state['game']['myCards'][0]],
            };
            $this->actingAs($user)->postJson("/s/{$code}/jogada", $move)->assertOk();
        } while (++$guard < 500);

        $this->assertSame('finished', $state['game']['status']);
        $room = app(RoomService::class)->find($code);

        // Esteve em todas as mãos, e as mãos ganhas pelas duas equipas não passam do total.
        $hands = $room['game']['handNumber'];
        $this->assertSame($hands, $room['tally']['present'][0]);
        $this->assertSame(0, $room['tally']['present'][1]);
        $won = $room['tally']['teams'][0]['handsWon'] + $room['tally']['teams'][1]['handsWon'];
        $this->assertLessThanOrEqual($hands, $won);
        $this->assertGreaterThan(0, $won);

        $this->assertGreaterThan(0, $state['game']['progress']['xp']);
        $this->assertSame($user->fresh()->xp, $state['game']['progress']['level']['xp']);

        // Quem só está a ver não recebe o resumo de ninguém.
        $this->assertNull(app(RoomService::class)->view($room, 'outro-jogador')['game']['progress']);
    }
}
