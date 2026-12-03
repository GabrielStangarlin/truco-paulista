<?php

namespace Tests\Feature;

use App\Models\MatchPlayer;
use App\Models\User;
use App\Ranking\RankingService;
use App\Truco\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    private function human(string $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'bot' => false, 'away' => false];
    }

    private function bot(int $seat): array
    {
        return ['id' => 'bot-'.$seat, 'name' => 'Bot '.$seat, 'bot' => true, 'persona' => 'provocador'];
    }

    /** Sala terminada, com os lugares dados; por omissão todos estavam lá desde o início. */
    private function finishedRoom(array $seats, int $winnerTeam, ?array $startSeats = null, string $level = 'medio'): array
    {
        $score = $winnerTeam === 0 ? [12, 7] : [5, 12];

        return [
            'code' => 'TESTE1',
            'seats' => $seats,
            'botLevel' => $level,
            'startSeats' => $startSeats ?? array_map(fn ($p) => $p['id'], $seats),
            'trucos' => [2, 0, 1, 0],
            'game' => ['status' => 'finished', 'score' => $score, 'winnerTeam' => $winnerTeam, 'handNumber' => 9],
        ];
    }

    #[Test]
    public function conta_contra_bots_ganha_meio_peso(): void
    {
        $user = User::factory()->create();
        $room = $this->finishedRoom([$this->human('u:'.$user->id, 'Gabriel'), $this->bot(1), $this->bot(2), $this->bot(3)], 0);

        $changes = app(RankingService::class)->record($room);

        // Forças iguais (1000 contra 1000): esperado 0,5, logo 16 × 0,5 = 8.
        $this->assertSame([8, null, null, null], $changes);
        $this->assertSame(1008, $user->fresh()->rating);
        $this->assertSame(1, $user->fresh()->rated_matches);
        $this->assertSame(2, MatchPlayer::firstWhere('user_id', $user->id)->trucos_called);
    }

    #[Test]
    public function contas_em_equipas_opostas_valem_peso_cheio(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $room = $this->finishedRoom([
            $this->human('u:'.$a->id, 'A'), $this->human('u:'.$b->id, 'B'), $this->bot(2), $this->bot(3),
        ], 1);

        app(RankingService::class)->record($room);

        $this->assertSame(984, $a->fresh()->rating);
        $this->assertSame(1016, $b->fresh()->rating);
        $this->assertSame(1016, $b->fresh()->rating_peak);
    }

    #[Test]
    public function ganhar_a_bots_faceis_vale_menos_do_que_a_bots_dificeis(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $seats = fn (User $u) => [$this->human('u:'.$u->id, $u->name), $this->bot(1), $this->bot(2), $this->bot(3)];

        $easy = app(RankingService::class)->record($this->finishedRoom($seats($a), 0, level: 'facil'))[0];
        $hard = app(RankingService::class)->record($this->finishedRoom($seats($b), 0, level: 'dificil'))[0];

        $this->assertGreaterThan(0, $easy);
        $this->assertGreaterThan($easy, $hard);
    }

    #[Test]
    public function quem_entra_a_meio_fica_com_historico_mas_sem_pontos(): void
    {
        $user = User::factory()->create();
        $room = $this->finishedRoom(
            [$this->human('u:'.$user->id, 'Gabriel'), $this->bot(1), $this->bot(2), $this->bot(3)],
            0,
            startSeats: ['bot-0', 'bot-1', 'bot-2', 'bot-3'],
        );

        $changes = app(RankingService::class)->record($room);

        $this->assertNull($changes[0]);
        $this->assertSame(1000, $user->fresh()->rating);
        $seat = MatchPlayer::firstWhere('user_id', $user->id);
        $this->assertFalse($seat->rated);
        $this->assertTrue($seat->won);
    }

    #[Test]
    public function convidados_ficam_no_historico_sem_conta(): void
    {
        $room = $this->finishedRoom([$this->human('uuid-convidado', 'Zé'), $this->bot(1), $this->bot(2), $this->bot(3)], 1);

        $this->assertSame([null, null, null, null], app(RankingService::class)->record($room));
        $this->assertDatabaseHas('match_players', ['name' => 'Zé', 'user_id' => null, 'rated' => false]);
        $this->assertDatabaseCount('match_players', 4);
    }

    #[Test]
    public function os_pontos_nunca_descem_abaixo_do_minimo(): void
    {
        $user = User::factory()->create(['rating' => RankingService::FLOOR]);
        $room = $this->finishedRoom([$this->human('u:'.$user->id, 'Gabriel'), $this->bot(1), $this->bot(2), $this->bot(3)], 1);

        $changes = app(RankingService::class)->record($room);

        $this->assertSame(0, $changes[0]);
        $this->assertSame(RankingService::FLOOR, $user->fresh()->rating);
    }

    #[Test]
    public function uma_partida_completa_com_conta_atualiza_o_ranking_e_mostra_os_pontos(): void
    {
        $user = User::factory()->create(['name' => 'Gabriel']);
        $response = $this->actingAs($user)->post('/salas', ['bot_level' => 'facil']);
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
        $user->refresh();
        $this->assertSame(1, $user->rated_matches);
        $this->assertNotSame(1000, $user->rating);
        $this->assertSame($user->rating - 1000, $state['game']['ratingChanges'][0]);
        $this->assertGreaterThan(0, MatchPlayer::firstWhere('user_id', $user->id)->trucos_called);

        // Jogar outra limpa os pontos da partida anterior.
        $this->actingAs($user)->post("/s/{$code}/comecar");
        $this->assertNull(app(RoomService::class)->find($code)['ratingChanges']);
    }

    #[Test]
    public function a_pagina_de_ranking_ordena_por_pontos_e_esconde_quem_nao_jogou(): void
    {
        User::factory()->create(['name' => 'Segundo', 'rating' => 1050, 'rated_matches' => 3]);
        User::factory()->create(['name' => 'Primeiro', 'rating' => 1200, 'rated_matches' => 5]);
        $novo = User::factory()->create(['name' => 'Novo']);

        $this->actingAs($novo)->get('/ranking')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Ranking')
                ->has('players', 2)
                ->where('players.0.name', 'Primeiro')
                ->where('players.1.name', 'Segundo')
                ->where('me.position', null));
    }

    #[Test]
    public function o_perfil_mostra_estatisticas_e_historico(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $room = $this->finishedRoom([
            $this->human('u:'.$a->id, $a->name), $this->human('u:'.$b->id, $b->name), $this->bot(2), $this->bot(3),
        ], 0);
        app(RankingService::class)->record($room);

        $this->get("/jogadores/{$a->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Profile')
                ->where('player.rating', 1016)
                ->where('player.position', 1)
                ->where('stats.played', 1)
                ->where('stats.won', 1)
                ->where('stats.trucos', 2)
                ->has('history', 1)
                ->where('history.0.ratingChange', 16)
                ->where('history.0.score', [12, 7])
                ->where('history.0.opponents.0.userId', $b->id));

        $this->get("/jogadores/{$b->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('player.position', 2)
                ->where('stats.lost', 1)
                ->where('history.0.score', [7, 12]));
    }
}
