<?php

namespace Tests\Feature;

use App\Truco\ChatService;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Proteções básicas: limites de pedidos, anti-spam na conversa e
 * validação no servidor de todas as jogadas.
 */
class ProtectionsTest extends TestCase
{
    use RefreshDatabase;

    private function rooms(): RoomService
    {
        return app(RoomService::class);
    }

    private function createRoom(string $player = 'p0'): string
    {
        $response = $this->withSession(['player_id' => $player])->post('/salas', ['name' => 'Gabriel']);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    /** Mesa com 2 humanos (lugares 0 e 1) e 2 bots; cartas fixas e o lugar 0 começa. */
    private function table(): string
    {
        Queue::fake();
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/entrar", ['name' => 'Maria', 'seat' => 1]);
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/comecar");

        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->dealHand(['3o', '3e', '2o', '4o', '4e', '5o', '5e', '6o', '6e', '7e', '7c', 'Ko', '7o']);
        $room = $this->rooms()->find($code);
        $room['game'] = $game->toArray();
        Cache::store(config('truco.store'))->put("truco:room:{$code}", $room, 3600);

        return $code;
    }

    private function act(string $code, string $player, array $body)
    {
        return $this->withSession(['player_id' => $player])->postJson("/s/{$code}/jogada", $body);
    }

    private function say(string $code, string $player, string $body)
    {
        return $this->withSession(['player_id' => $player])->postJson("/s/{$code}/conversa", ['kind' => 'text', 'body' => $body]);
    }

    // ------------------------------------------------------------------
    // Jogadas validadas no servidor
    // ------------------------------------------------------------------

    #[Test]
    public function jogadas_invalidas_sao_recusadas_sem_mudar_a_mesa(): void
    {
        $code = $this->table();
        $version = $this->rooms()->find($code)['version'];

        $cases = [
            ['p0', ['action' => 'play', 'card' => '4o']],      // carta do adversário
            ['p0', ['action' => 'play', 'card' => '8o']],      // carta que não existe no baralho
            ['p0', ['action' => 'play']],                      // jogar sem carta
            ['p0', ['action' => 'cover', 'card' => '3o']],     // coberta na primeira vaza
            ['p0', ['action' => 'accept']],                    // ninguém pediu truco
            ['p0', ['action' => 'apagar_mesa']],               // ação inventada
            ['p1', ['action' => 'play', 'card' => '4o']],      // fora da vez
            ['espectador', ['action' => 'play', 'card' => '3o']], // não está sentado
        ];

        foreach ($cases as [$player, $body]) {
            $this->act($code, $player, $body)->assertStatus(422);
        }

        $room = $this->rooms()->find($code);
        $this->assertSame($version, $room['version']);
        $this->assertCount(3, $room['game']['hand']['hands'][0]);
    }

    #[Test]
    public function um_bot_a_jogar_por_mim_bloqueia_as_minhas_jogadas(): void
    {
        $code = $this->table();
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/sair");

        $this->act($code, 'p0', ['action' => 'play', 'card' => '3o'])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'bot'));
    }

    // ------------------------------------------------------------------
    // Limites de pedidos
    // ------------------------------------------------------------------

    #[Test]
    public function criar_salas_tem_limite(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->withSession(['player_id' => 'p0'])->post('/salas', ['name' => 'Gabriel'])->assertRedirect();
        }

        $this->withSession(['player_id' => 'p0'])->from('/')->post('/salas', ['name' => 'Gabriel'])
            ->assertRedirect('/')
            ->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Demasiados pedidos'));
    }

    #[Test]
    public function jogadas_em_rajada_sao_travadas_com_mensagem_em_portugues(): void
    {
        $code = $this->table();

        for ($i = 0; $i < 60; $i++) {
            $this->act($code, 'p1', ['action' => 'accept']);
        }

        $this->act($code, 'p1', ['action' => 'accept'])
            ->assertStatus(429)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Demasiados pedidos'));

        // O limite é por jogador: o outro continua a jogar.
        $this->act($code, 'p0', ['action' => 'play', 'card' => '3o'])->assertOk();
    }

    #[Test]
    public function codigo_de_sala_estranho_nao_chega_ao_servidor_de_jogo(): void
    {
        $this->getJson('/s/'.str_repeat('A', 40).'/estado')->assertNotFound();
        $this->getJson('/s/AB$CD!/estado')->assertNotFound();
    }

    #[Test]
    public function respostas_levam_cabecalhos_de_seguranca(): void
    {
        $this->get('/')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }

    // ------------------------------------------------------------------
    // Anti-spam na conversa
    // ------------------------------------------------------------------

    #[Test]
    public function mensagem_repetida_e_recusada(): void
    {
        $code = $this->createRoom();

        $this->say($code, 'p0', 'TRUCO!')->assertOk();
        $this->say($code, 'p0', 'truco')->assertStatus(422)
            ->assertJsonPath('message', 'Já mandaste essa mensagem. Diz outra coisa!');

        $this->travel(ChatService::REPEAT_SECONDS + 1)->seconds();
        $this->say($code, 'p0', 'truco')->assertOk();
    }

    #[Test]
    public function links_nao_entram_na_conversa(): void
    {
        $code = $this->createRoom();

        foreach (['vê https://exemplo.com', 'www.promo.net', 'entra em casino.xyz'] as $body) {
            $this->say($code, 'p0', $body)->assertStatus(422);
        }

        $this->assertSame([], app(ChatService::class)->messages($code));
    }

    #[Test]
    public function letras_repetidas_a_mais_sao_encurtadas(): void
    {
        $code = $this->createRoom();

        $this->say($code, 'p0', 'kkkkkkkkkkkkkkkkkkkk!!!!!!!!!!')
            ->assertOk()
            ->assertJsonPath('message.body', 'kkkkkk!!!!!!');
    }

    #[Test]
    public function quem_insiste_no_spam_fica_calado_um_minuto(): void
    {
        $code = $this->createRoom();

        for ($i = 0; $i < ChatService::BURST; $i++) {
            $this->say($code, 'p0', "msg {$i}")->assertOk();
        }
        for ($i = 1; $i < ChatService::STRIKES; $i++) {
            $this->say($code, 'p0', "spam {$i}")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Calma!'));
        }
        $this->say($code, 'p0', 'spam final')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ficas sem falar'));

        // Passado o limite normal continua calado; só fala depois do castigo.
        $this->travel(ChatService::BURST_SECONDS + 1)->seconds();
        $this->say($code, 'p0', 'posso?')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Estás calado'));

        $this->travel(ChatService::MUTE_SECONDS)->seconds();
        $this->say($code, 'p0', 'já posso')->assertOk();
    }
}
