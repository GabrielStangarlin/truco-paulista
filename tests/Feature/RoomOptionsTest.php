<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Truco\BotTalk;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Random\Randomizer;
use Tests\Support\SempreSim;
use Tests\TestCase;

/**
 * Opções da sala escolhidas pelo anfitrião: nível dos bots, falas e sala privada.
 */
class RoomOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function rooms(): RoomService
    {
        return app(RoomService::class);
    }

    private function createRoom(array $options = [], string $player = 'host'): string
    {
        $response = $this->withSession(['player_id' => $player])
            ->post('/salas', ['name' => 'Gabriel', ...$options]);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    private function setOptions(string $code, string $player, array $changes)
    {
        return $this->withSession(['player_id' => $player])->postJson("/s/{$code}/opcoes", $changes);
    }

    #[Test]
    public function por_omissao_a_sala_e_privada_e_os_bots_falam(): void
    {
        $code = $this->createRoom();

        $this->withSession(['player_id' => 'host'])->getJson("/s/{$code}/estado")
            ->assertJsonPath('options.private', true)
            ->assertJsonPath('options.botTalk', true);
    }

    #[Test]
    public function o_anfitriao_escolhe_as_opcoes_ao_criar_a_sala(): void
    {
        $code = $this->createRoom(['bot_level' => 'dificil', 'bot_talk' => false, 'private' => false]);

        $room = $this->rooms()->find($code);
        $this->assertSame('dificil', $room['botLevel']);
        $this->assertSame(['botTalk' => false, 'private' => false], RoomService::options($room));
    }

    #[Test]
    public function o_anfitriao_muda_as_opcoes_na_sala_de_espera(): void
    {
        $code = $this->createRoom();

        $this->setOptions($code, 'host', ['bot_level' => 'facil', 'bot_talk' => false, 'private' => false])
            ->assertOk()
            ->assertJsonPath('botLevel.value', 'facil')
            ->assertJsonPath('options.botTalk', false)
            ->assertJsonPath('options.private', false);
    }

    #[Test]
    public function so_o_anfitriao_muda_as_opcoes(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'maria'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        $this->setOptions($code, 'maria', ['bot_talk' => false])->assertStatus(422);
        $this->setOptions($code, 'host', ['bot_level' => 'impossivel'])->assertStatus(422);

        $this->assertTrue(RoomService::options($this->rooms()->find($code))['botTalk']);
    }

    #[Test]
    public function o_nivel_so_muda_entre_partidas_mas_as_falas_mudam_a_qualquer_momento(): void
    {
        Queue::fake();
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");

        $this->setOptions($code, 'host', ['bot_level' => 'dificil'])->assertStatus(422);
        $this->setOptions($code, 'host', ['bot_talk' => false])->assertOk()->assertJsonPath('options.botTalk', false);
    }

    #[Test]
    public function com_as_falas_desligadas_na_sala_os_bots_ficam_calados(): void
    {
        Queue::fake();
        $this->app->instance(BotTalk::class, new BotTalk(new Randomizer(new SempreSim)));
        $code = $this->createRoom(['bot_talk' => false]);
        $this->withSession(['player_id' => 'host'])->post("/s/{$code}/comecar");
        Event::fake([ChatMessageSent::class]);

        // Mão com cartas fixas em que o anfitrião (lugar 0) começa.
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->dealHand(['3o', '3e', '2o', '4o', '4e', '5o', '5e', '6o', '6e', '7e', '7c', 'Ko', '7o']);
        $room = $this->rooms()->find($code);
        $room['game'] = $game->toArray();
        Cache::store(config('truco.store'))->put("truco:room:{$code}", $room, 3600);

        $this->withSession(['player_id' => 'host'])->postJson("/s/{$code}/jogada", ['action' => 'truco'])->assertOk();

        Event::assertNotDispatched(ChatMessageSent::class);
    }

    #[Test]
    public function salas_abertas_aparecem_na_pagina_inicial_e_as_privadas_nao(): void
    {
        $open = $this->createRoom(['private' => false], 'a');
        $private = $this->createRoom(['private' => true], 'b');

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Home')
            ->has('publicRooms', 1)
            ->where('publicRooms.0.code', $open)
            ->where('publicRooms.0.host', 'Gabriel')
            ->where('publicRooms.0.open', 3));

        // Fica privada: sai da lista.
        $this->setOptions($open, 'a', ['private' => true])->assertOk();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->has('publicRooms', 0));

        $this->assertNotNull($this->rooms()->find($private));
    }

    #[Test]
    public function sala_aberta_cheia_de_humanos_nao_aparece(): void
    {
        $code = $this->createRoom(['private' => false], 'p0');
        foreach (['p1', 'p2', 'p3'] as $id) {
            $this->withSession(['player_id' => $id])->post("/s/{$code}/entrar", ['name' => $id]);
        }

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->has('publicRooms', 0));
    }
}
