<?php

namespace Tests\Feature;

use App\Events\MatchFound;
use App\Matchmaking\MatchmakingService;
use App\Models\User;
use App\Ranking\RankingService;
use App\Truco\BotLevel;
use App\Truco\RoomService;
use App\Truco\TrucoException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake(); // os bots não jogam sozinhos durante os testes
    }

    private function queue(): MatchmakingService
    {
        return app(MatchmakingService::class);
    }

    private function rooms(): RoomService
    {
        return app(RoomService::class);
    }

    /** Põe uma pessoa na fila (convidado se $rating for null). */
    private function enter(string $id, ?int $rating = null): string
    {
        return $this->queue()->join($id, ucfirst($id), $rating);
    }

    #[Test]
    public function quatro_pessoas_com_pontos_parecidos_ficam_na_mesma_mesa(): void
    {
        Event::fake([MatchFound::class]);
        foreach (['ana', 'bia', 'caio', 'duda'] as $id) {
            $this->enter($id);
        }

        $codes = $this->queue()->tick();

        $this->assertCount(1, $codes);
        $room = $this->rooms()->find($codes[0]);
        $this->assertSame('fila', RoomService::origin($room));
        $this->assertSame('playing', $room['game']['status']);
        $this->assertTrue(RoomService::options($room)['private']);
        $this->assertEqualsCanonicalizing(['ana', 'bia', 'caio', 'duda'], array_column($room['seats'], 'id'));

        foreach (['ana', 'bia', 'caio', 'duda'] as $id) {
            $this->assertSame(['status' => 'found', 'token' => $this->queue()->status($id)['token'], 'room' => $codes[0]], $this->queue()->status($id));
        }
        Event::assertDispatchedTimes(MatchFound::class, 4);
    }

    #[Test]
    public function com_menos_de_quatro_espera_e_aos_30_segundos_completa_com_bots(): void
    {
        $this->enter('ana');
        $this->enter('bia');

        $this->assertSame([], $this->queue()->tick());
        $this->assertSame('waiting', $this->queue()->status('ana')['status']);

        $this->travel(31)->seconds();
        // Continuam na página a perguntar o estado.
        $this->queue()->status('ana');
        $this->queue()->status('bia');
        $codes = $this->queue()->tick();

        $this->assertCount(1, $codes);
        $room = $this->rooms()->find($codes[0]);
        $humans = array_filter($room['seats'], fn ($p) => ! $p['bot']);
        $this->assertCount(2, $humans);
        $this->assertCount(2, array_filter($room['seats'], fn ($p) => $p['bot']));
        $this->assertSame(BotLevel::Medio, RoomService::botLevel($room));
    }

    #[Test]
    public function as_equipas_ficam_equilibradas(): void
    {
        $seats = MatchmakingService::balancedSeats([
            ['player' => ['id' => 'a'], 'rating' => 1300],
            ['player' => ['id' => 'b'], 'rating' => 1000],
            ['player' => ['id' => 'c'], 'rating' => 1100],
            ['player' => ['id' => 'd'], 'rating' => 900],
        ]);

        // O mais forte (a) e o mais fraco (d) juntos, contra os dois do meio.
        $this->assertSame(['a', 'c', 'd', 'b'], array_column($seats, 'id'));
    }

    #[Test]
    public function a_margem_de_pontos_cresce_com_a_espera(): void
    {
        $this->assertSame(100, MatchmakingService::margin(0));
        $this->assertSame(150, MatchmakingService::margin(10));
        $this->assertSame(250, MatchmakingService::margin(35));
        $this->assertSame(400, MatchmakingService::margin(600));
    }

    #[Test]
    public function pontos_muito_diferentes_so_se_juntam_depois_de_esperar(): void
    {
        $this->enter('forte', 1400);
        foreach (['b', 'c', 'd'] as $id) {
            $this->enter($id, 1000);
        }

        // 400 pontos de diferença: no início ficam três de um lado e um do outro.
        $this->assertSame([], $this->queue()->tick());

        // Com 3 pessoas compatíveis e menos de 30 s, ainda esperam por uma quarta.
        $this->travel(20)->seconds();
        foreach (['forte', 'b', 'c', 'd'] as $id) {
            $this->queue()->status($id);
        }
        $this->assertSame([], $this->queue()->tick());

        // Ao fim de 60 s a margem chega a ±400 e juntam-se os quatro.
        $this->travel(40)->seconds();
        foreach (['forte', 'b', 'c', 'd'] as $id) {
            $this->queue()->status($id);
        }
        $this->assertCount(1, $this->queue()->tick());
    }

    #[Test]
    public function o_nivel_dos_bots_segue_a_media_de_pontos(): void
    {
        $this->assertSame(BotLevel::Facil, MatchmakingService::botLevelFor(850));
        $this->assertSame(BotLevel::Medio, MatchmakingService::botLevelFor(1000));
        $this->assertSame(BotLevel::Dificil, MatchmakingService::botLevelFor(1250));
    }

    #[Test]
    public function entrar_duas_vezes_mantem_um_so_lugar(): void
    {
        $first = $this->enter('ana');
        $second = $this->enter('ana');

        $this->assertSame($first, $second);
        $this->assertSame(1, $this->queue()->status('ana')['inQueue']);
    }

    #[Test]
    public function cancelar_tira_da_fila(): void
    {
        $this->enter('ana');
        $this->queue()->leave('ana');

        $this->assertSame(['status' => 'none'], $this->queue()->status('ana'));
    }

    #[Test]
    public function quem_fecha_a_pagina_sai_da_fila(): void
    {
        $this->enter('ana');
        $this->enter('bia');

        $this->travel(20)->seconds();
        $this->queue()->status('bia'); // só a Bia continua na página
        $this->queue()->tick();

        $this->assertSame(['status' => 'none'], $this->queue()->status('ana'));
        $this->assertSame('waiting', $this->queue()->status('bia')['status']);
    }

    #[Test]
    public function sair_a_meio_de_uma_partida_da_fila_da_castigo(): void
    {
        foreach (['ana', 'bia', 'caio', 'duda'] as $id) {
            $this->enter($id);
        }
        [$code] = $this->queue()->tick();

        $this->rooms()->leave($code, 'ana');

        $this->expectException(TrucoException::class);
        $this->enter('ana');
    }

    #[Test]
    public function o_castigo_acaba_ao_fim_de_dois_minutos(): void
    {
        foreach (['ana', 'bia', 'caio', 'duda'] as $id) {
            $this->enter($id);
        }
        [$code] = $this->queue()->tick();
        $this->rooms()->leave($code, 'ana');

        $this->travel(121)->seconds();

        $this->enter('ana');
        $this->assertSame('waiting', $this->queue()->status('ana')['status']);
    }

    #[Test]
    public function na_fila_quem_sai_a_meio_conta_como_derrota_no_ranking(): void
    {
        $user = User::factory()->create();
        $id = 'u:'.$user->id;
        $seats = [
            ['id' => $id, 'name' => 'Gabriel', 'bot' => false, 'away' => true, 'awayReason' => 'left'],
            ['id' => 'bot-1', 'name' => 'Bot 1', 'bot' => true, 'persona' => 'provocador'],
            ['id' => 'bot-2', 'name' => 'Bot 2', 'bot' => true, 'persona' => 'provocador'],
            ['id' => 'bot-3', 'name' => 'Bot 3', 'bot' => true, 'persona' => 'provocador'],
        ];
        $room = [
            'code' => 'FILA01',
            'origin' => 'fila',
            'seats' => $seats,
            'botLevel' => 'medio',
            'startSeats' => array_column($seats, 'id'),
            'trucos' => [0, 0, 0, 0],
            // A equipa dele (0) ganhou, mas ele tinha saído.
            'game' => ['status' => 'finished', 'score' => [12, 4], 'winnerTeam' => 0, 'handNumber' => 8],
        ];

        $changes = app(RankingService::class)->record($room);

        $this->assertSame(-8, $changes[0]);
        $this->assertSame(992, $user->fresh()->rating);
    }

    #[Test]
    public function jogar_agora_pela_pagina_inicial_leva_ao_ecra_de_procura(): void
    {
        $this->withSession(['player_id' => 'ana'])
            ->post('/fila', ['name' => 'Ana'])
            ->assertRedirect('/fila');

        $this->withSession(['player_id' => 'ana'])->get('/fila')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Queue')
                ->where('initialStatus.status', 'waiting'));

        $this->withSession(['player_id' => 'ana'])->getJson('/fila/estado')
            ->assertOk()
            ->assertJsonPath('status', 'waiting');
    }

    #[Test]
    public function conta_entra_na_fila_com_os_seus_pontos(): void
    {
        $user = User::factory()->create(['rating' => 1234]);

        foreach (['b', 'c', 'd'] as $id) {
            $this->enter($id);
        }
        $this->actingAs($user)->post('/fila')->assertRedirect('/fila');

        // 234 pontos acima dos convidados (1000): no início não chega para os juntar.
        $this->assertSame([], $this->queue()->tick());
        $this->assertSame('waiting', $this->queue()->status('u:'.$user->id)['status']);
    }

    #[Test]
    public function o_ecra_de_procura_encontra_a_mesa_sem_a_tarefa_agendada(): void
    {
        foreach (['bia', 'caio', 'duda'] as $id) {
            $this->enter($id);
        }
        $this->withSession(['player_id' => 'ana'])->post('/fila', ['name' => 'Ana']);

        $response = $this->withSession(['player_id' => 'ana'])->getJson('/fila/estado')
            ->assertOk()
            ->assertJsonPath('status', 'found');

        $this->withSession(['player_id' => 'ana'])->get('/fila')
            ->assertRedirect('/s/'.$response->json('room'));
    }

    #[Test]
    public function sem_procura_ativa_o_ecra_da_fila_volta_ao_inicio(): void
    {
        $this->withSession(['player_id' => 'ana'])->get('/fila')->assertRedirect('/');
    }

    #[Test]
    public function cancelar_pela_pagina(): void
    {
        $this->withSession(['player_id' => 'ana'])->post('/fila', ['name' => 'Ana']);

        $this->withSession(['player_id' => 'ana'])->delete('/fila')->assertRedirect('/');

        $this->assertSame(['status' => 'none'], $this->queue()->status('ana'));
    }

    #[Test]
    public function o_aviso_so_leva_o_codigo_da_sala(): void
    {
        $event = new MatchFound('segredo', 'ABC123');

        $this->assertSame('fila.segredo', $event->broadcastOn()->name);
        $this->assertSame(['room' => 'ABC123'], $event->broadcastWith());
    }
}
