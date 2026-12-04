<?php

namespace Tests\Feature;

use App\Models\TrucoMatch;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Carta coberta vista pelos outros, última vaza, saída e regresso de jogadores.
 */
class TableEventsTest extends TestCase
{
    use RefreshDatabase;

    private const PLAYERS = ['p0', 'p1', 'p2', 'p3'];

    private function rooms(): RoomService
    {
        return app(RoomService::class);
    }

    private function createRoom(): string
    {
        $response = $this->withSession(['player_id' => 'p0'])->post('/salas', ['name' => 'Gabriel']);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    /** Mesa com 4 humanos e cartas fixas: o lugar 0 começa. */
    private function fullTable(): string
    {
        $code = $this->createRoom();
        foreach (['p1' => 'Maria', 'p2' => 'João', 'p3' => 'Ana'] as $id => $name) {
            $this->withSession(['player_id' => $id])->post("/s/{$code}/entrar", ['name' => $name]);
        }
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/comecar");

        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->dealHand([
            '3o', '3e', '2o',
            '4o', '4e', '5o',
            '5e', '6o', '6e',
            '7e', '7c', 'Ko',
            '7o',
        ]);
        $this->putGame($code, $game);

        return $code;
    }

    private function putGame(string $code, TrucoGame $game): void
    {
        $room = $this->rooms()->find($code);
        $room['game'] = $game->toArray();
        Cache::store(config('truco.store'))->put("truco:room:{$code}", $room, 3600);
    }

    private function act(string $code, int $seat, string $action, ?string $card = null)
    {
        return $this->withSession(['player_id' => self::PLAYERS[$seat]])
            ->postJson("/s/{$code}/jogada", ['action' => $action, 'card' => $card]);
    }

    private function state(string $code, int $seat): array
    {
        return $this->withSession(['player_id' => self::PLAYERS[$seat]])->getJson("/s/{$code}/estado")->json();
    }

    private function actingSeats(string $code): array
    {
        return TrucoGame::fromArray($this->rooms()->find($code)['game'])->actingSeats();
    }

    private function playFirstRound(string $code): void
    {
        foreach ([[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']] as [$seat, $card]) {
            $this->act($code, $seat, 'play', $card)->assertOk();
        }
    }

    // ------------------------------------------------------------------
    // Carta coberta
    // ------------------------------------------------------------------

    #[Test]
    public function a_carta_coberta_so_e_vista_por_quem_a_jogou(): void
    {
        $code = $this->fullTable();
        $this->playFirstRound($code);

        $this->act($code, 0, 'cover', '2o')->assertOk()
            ->assertJsonPath('game.table.0', ['seat' => 0, 'card' => '2o', 'covered' => true]);

        foreach ([1, 2, 3] as $seat) {
            $state = $this->state($code, $seat);
            $this->assertSame(['seat' => 0, 'card' => null, 'covered' => true], $state['game']['table'][0]);
            $this->assertStringNotContainsString('"2o"', json_encode($state));
        }

        // Depois de fechar a vaza continua escondida (vazas e última vaza).
        foreach ([[1, '4e'], [2, '6o'], [3, '7c']] as [$seat, $card]) {
            $this->act($code, $seat, 'play', $card)->assertOk();
        }
        $this->assertStringNotContainsString('"2o"', json_encode($this->state($code, 1)));
    }

    #[Test]
    public function nao_se_pode_jogar_coberta_na_primeira_vaza_pela_interface(): void
    {
        $code = $this->fullTable();

        $this->act($code, 0, 'cover', '3o')->assertStatus(422);
    }

    // ------------------------------------------------------------------
    // Última vaza
    // ------------------------------------------------------------------

    #[Test]
    public function a_vista_traz_a_ultima_vaza_para_mostrar_antes_de_limpar(): void
    {
        $code = $this->fullTable();
        $this->assertNull($this->state($code, 1)['game']['lastRound']);

        $this->playFirstRound($code);

        $state = $this->state($code, 1);
        $this->assertSame([], $state['game']['table']);
        $this->assertSame('1-0', $state['game']['lastRound']['id']);
        $this->assertSame(0, $state['game']['lastRound']['winnerSeat']);
        $this->assertSame(0, $state['game']['lastRound']['winnerTeam']);
        $this->assertCount(4, $state['game']['lastRound']['plays']);
    }

    #[Test]
    public function a_ultima_vaza_da_mao_continua_visivel_quando_comeca_outra_mao(): void
    {
        $code = $this->fullTable();
        $this->playFirstRound($code);
        foreach ([[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']] as [$seat, $card]) {
            $this->act($code, $seat, 'play', $card)->assertOk();
        }

        $state = $this->state($code, 2);
        $this->assertSame(2, $state['game']['handNumber']);
        $this->assertSame('1-1', $state['game']['lastRound']['id']);
    }

    // ------------------------------------------------------------------
    // Saída e regresso
    // ------------------------------------------------------------------

    #[Test]
    public function quem_sai_a_meio_fica_com_um_bot_no_lugar_e_volta_pelo_link(): void
    {
        $code = $this->fullTable();

        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/sair")
            ->assertRedirect('/')
            ->assertSessionHas('success');

        $room = $this->rooms()->find($code);
        $this->assertTrue($room['seats'][1]['away']);
        $this->assertSame('p1', $room['seats'][1]['id']);
        $this->assertTrue($this->state($code, 0)['seats'][1]['away']);

        // Na vez dele, o bot joga (ou pede truco) e a vez passa.
        $this->act($code, 0, 'play', '3o')->assertOk();
        $this->assertNotContains(1, $this->actingSeats($code));
        $this->act($code, 1, 'play', '4e')->assertStatus(422);

        // Outra pessoa não pode ficar com o lugar guardado.
        $this->withSession(['player_id' => 'intruso'])->post("/s/{$code}/entrar", ['name' => 'Zé'])
            ->assertSessionHas('error');

        // Abrir o link outra vez devolve-lhe o lugar.
        $this->withSession(['player_id' => 'p1'])->get("/s/{$code}")->assertOk();
        $room = $this->rooms()->find($code);
        $this->assertFalse($room['seats'][1]['away']);
        $this->assertSame(1, $this->state($code, 1)['mySeat']);
    }

    #[Test]
    public function se_o_unico_humano_sai_os_bots_acabam_a_partida(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/comecar");

        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/sair");

        $room = $this->rooms()->find($code);
        $this->assertSame('finished', $room['game']['status']);
        $this->assertDatabaseCount(TrucoMatch::class, 1);
    }

    #[Test]
    public function voltar_a_mesa_pelo_botao(): void
    {
        $code = $this->fullTable();
        $this->withSession(['player_id' => 'p2'])->post("/s/{$code}/sair");

        $this->withSession(['player_id' => 'p2'])->postJson("/s/{$code}/voltar")
            ->assertOk()
            ->assertJsonPath('away', false)
            ->assertJsonPath('mySeat', 2);
    }

    #[Test]
    public function sair_da_sala_de_espera_liberta_o_lugar_e_passa_o_anfitriao(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/sair");

        $room = $this->rooms()->find($code);
        $this->assertNull($room['seats'][0]);
        $this->assertSame('p1', $room['hostId']);
    }

    #[Test]
    public function quem_fecha_a_pagina_fica_ausente_e_um_bot_joga_por_ele(): void
    {
        $code = $this->fullTable();
        $this->state($code, 0); // o lugar 0 tem a página aberta

        // Ainda dentro do tempo: espera.
        $this->travel(config('truco.away_after') - 10)->seconds();
        $this->state($code, 1);
        $this->assertFalse($this->rooms()->find($code)['seats'][0]['away']);

        // Passou o tempo sem notícias do lugar 0: um bot joga por ele.
        $this->travel(20)->seconds();
        $this->state($code, 1);

        $room = $this->rooms()->find($code);
        $this->assertTrue($room['seats'][0]['away']);
        $this->assertNotContains(0, $this->actingSeats($code));
    }

    #[Test]
    public function quem_esta_com_a_pagina_aberta_nao_fica_ausente(): void
    {
        $code = $this->fullTable();

        for ($i = 0; $i < 5; $i++) {
            $this->travel(30)->seconds();
            $this->state($code, 0);
            $this->state($code, 1);
        }

        $this->assertFalse($this->rooms()->find($code)['seats'][0]['away']);
    }

    #[Test]
    public function quem_perdeu_a_ligacao_retoma_o_lugar_sozinho_quando_a_mesa_volta(): void
    {
        $code = $this->fullTable();
        $this->state($code, 0);

        // O lugar 0 perde a ligação: passado o tempo, um bot joga por ele.
        $this->travel(config('truco.away_after') + 10)->seconds();
        $this->state($code, 1);
        $room = $this->rooms()->find($code);
        $this->assertTrue($room['seats'][0]['away']);
        $this->assertSame('absent', $room['seats'][0]['awayReason']);

        // A ligação volta: o primeiro pedido de estado devolve-lhe o lugar, sem carregar em nada.
        $state = $this->state($code, 0);
        $this->assertFalse($state['away']);
        $this->assertSame(0, $state['mySeat']);
        $this->assertArrayNotHasKey('awayReason', $this->rooms()->find($code)['seats'][0]);
    }

    #[Test]
    public function quem_saiu_pelo_botao_nao_volta_sozinho(): void
    {
        $code = $this->fullTable();
        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/sair");

        // Um pedido de estado (ex.: outro separador aberto) não o senta de novo.
        $this->assertTrue($this->state($code, 1)['away']);
        $this->assertSame('left', $this->rooms()->find($code)['seats'][1]['awayReason']);
    }
}
