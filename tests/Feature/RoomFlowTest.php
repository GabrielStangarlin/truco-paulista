<?php

namespace Tests\Feature;

use App\Models\TrucoMatch;
use App\Truco\BotLevel;
use App\Truco\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RoomFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createRoom(string $player = 'host'): string
    {
        $response = $this->withSession(['player_id' => $player])
            ->post('/salas', ['name' => 'Gabriel']);

        $response->assertRedirect();

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    #[Test]
    public function a_pagina_inicial_abre(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Home'));
    }

    #[Test]
    public function criar_uma_sala_senta_o_anfitriao_no_primeiro_lugar(): void
    {
        $code = $this->createRoom();

        $this->withSession(['player_id' => 'host'])->get("/s/{$code}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Room')
                ->where('initialState.mySeat', 0)
                ->where('initialState.isHost', true)
                ->where('initialState.seats.0.name', 'Gabriel'));
    }

    #[Test]
    public function outro_jogador_entra_pelo_link_e_pode_escolher_o_lugar(): void
    {
        $code = $this->createRoom();

        $this->withSession(['player_id' => 'maria'])
            ->post("/s/{$code}/entrar", ['name' => 'Maria', 'seat' => 2])
            ->assertRedirect("/s/{$code}");

        $room = app(RoomService::class)->find($code);
        $this->assertSame('Maria', $room['seats'][2]['name']);
    }

    #[Test]
    public function sala_inexistente_volta_ao_inicio(): void
    {
        $this->get('/s/NAOEXISTE')->assertRedirect('/');
    }

    #[Test]
    public function so_o_anfitriao_pode_comecar(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'maria'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        $this->withSession(['player_id' => 'maria'])->post("/s/{$code}/comecar")
            ->assertSessionHas('error');

        $this->assertNull(app(RoomService::class)->find($code)['game']);
    }

    #[Test]
    public function o_anfitriao_escolhe_o_nivel_dos_bots_ao_criar_a_sala(): void
    {
        $response = $this->withSession(['player_id' => 'host'])
            ->post('/salas', ['name' => 'Gabriel', 'bot_level' => 'dificil']);
        $code = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));

        $this->assertSame('dificil', app(RoomService::class)->find($code)['botLevel']);
        $this->withSession(['player_id' => 'host'])->getJson("/s/{$code}/estado")
            ->assertJsonPath('botLevel', ['value' => 'dificil', 'label' => 'Difícil']);
    }

    #[Test]
    public function sem_escolha_os_bots_ficam_no_nivel_medio_e_niveis_invalidos_sao_recusados(): void
    {
        $code = $this->createRoom();
        $this->assertSame('medio', app(RoomService::class)->find($code)['botLevel']);

        $this->withSession(['player_id' => 'outro'])
            ->post('/salas', ['name' => 'Ana', 'bot_level' => 'impossivel'])
            ->assertSessionHasErrors('bot_level');
    }

    #[Test]
    public function os_bots_jogam_com_o_nivel_da_sala(): void
    {
        $rooms = app(RoomService::class);
        $room = $rooms->create('host', 'Gabriel', BotLevel::Facil);
        $rooms->start($room['code'], 'host', seed: 3);

        $this->assertSame(BotLevel::Facil, RoomService::botLevel($rooms->find($room['code'])));

        // Sem nível guardado (salas criadas antes desta versão) usa-se o médio.
        $this->assertSame(BotLevel::Medio, RoomService::botLevel(['code' => 'X']));
    }

    #[Test]
    public function comecar_preenche_lugares_vazios_com_bots(): void
    {
        $code = $this->createRoom();

        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $room = app(RoomService::class)->find($code);
        $this->assertNotNull($room['game']);
        $this->assertFalse($room['seats'][0]['bot']);
        $this->assertTrue($room['seats'][1]['bot']);
        $this->assertTrue($room['seats'][2]['bot']);
        $this->assertTrue($room['seats'][3]['bot']);
    }

    #[Test]
    public function cada_jogador_so_ve_as_suas_cartas(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'maria'])->post("/s/{$code}/entrar", ['name' => 'Maria']);
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $room = app(RoomService::class)->find($code);
        $state = $this->withSession(['player_id' => 'maria'])->getJson("/s/{$code}/estado")->assertOk()->json();

        $this->assertSame(1, $state['mySeat']);
        $this->assertEquals($room['game']['hand']['hands'][1], $state['game']['myCards']);
        $this->assertStringNotContainsString(
            json_encode($room['game']['hand']['hands'][0]),
            json_encode($state),
        );
    }

    #[Test]
    public function jogada_invalida_devolve_erro_sem_mudar_a_mesa(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $this->withSession(['player_id' => 'host'])
            ->postJson("/s/{$code}/jogada", ['action' => 'play', 'card' => 'XX'])
            ->assertStatus(422);

        $this->withSession(['player_id' => 'estranho'])
            ->postJson("/s/{$code}/jogada", ['action' => 'accept'])
            ->assertStatus(422);
    }

    #[Test]
    public function um_humano_contra_tres_bots_joga_uma_partida_ate_ao_fim(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $guard = 0;
        do {
            $state = $this->withSession(['player_id' => 'host'])->getJson("/s/{$code}/estado")->json();
            $actions = $state['game']['actions'];

            if ($state['game']['status'] === 'finished') {
                break;
            }

            // Os bots jogam pela fila; com a fila síncrona dos testes, quando
            // o pedido volta é sempre a vez do humano (ou de alguém da equipa dele).
            $this->assertNotEmpty($actions, 'O jogo ficou parado à espera de um bot');

            $move = match (true) {
                in_array('eleven_play', $actions) => ['action' => 'eleven_play'],
                in_array('accept', $actions) => ['action' => 'accept'],
                default => ['action' => 'play', 'card' => $state['game']['myCards'][0]],
            };

            $this->withSession(['player_id' => 'host'])->postJson("/s/{$code}/jogada", $move)->assertOk();
        } while (++$guard < 500);

        $this->assertSame('finished', $state['game']['status']);
        $this->assertDatabaseCount(TrucoMatch::class, 1);
        $this->assertSame(12, max($state['game']['score']));
    }

    #[Test]
    public function um_jogador_pode_entrar_a_meio_no_lugar_de_um_bot(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $this->withSession(['player_id' => 'maria'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        $room = app(RoomService::class)->find($code);
        $this->assertSame('Maria', $room['seats'][1]['name']);
        $this->assertFalse($room['seats'][1]['bot']);
    }

    #[Test]
    public function se_o_servidor_de_tempo_real_falhar_a_jogada_continua_a_funcionar(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => 'outra-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
        ]);

        $code = $this->createRoom();

        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/lugar", ['seat' => 2])
            ->assertRedirect("/s/{$code}");
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/lugar", ['seat' => 1])
            ->assertRedirect("/s/{$code}");

        $this->assertSame('Gabriel', app(RoomService::class)->find($code)['seats'][1]['name']);
    }
}
