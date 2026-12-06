<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Matchmaking\MatchmakingService;
use App\Models\PushSubscription;
use App\Push\PushSender;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'truco.push.public_key' => 'chave-publica-de-teste',
            'truco.push.private_key' => 'chave-privada-de-teste',
        ]);
    }

    private function subscribe(string $playerId, string $endpoint = self::ENDPOINT): PushSubscription
    {
        return PushSubscription::create([
            'player_id' => $playerId,
            'endpoint' => $endpoint,
            'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
            'public_key' => 'p256dh',
            'auth_token' => 'auth',
        ]);
    }

    private function payload(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPub', 'auth' => 'segredo']];
    }

    /** Mesa com 4 pessoas (sem bots), já começada. Devolve a sala. */
    private function fullRoom(): array
    {
        $rooms = app(RoomService::class);
        $room = $rooms->create('h0', 'Ana');
        foreach (['h1', 'h2', 'h3'] as $i => $id) {
            $rooms->join($room['code'], $id, 'Jogador '.$i);
        }
        foreach (['h0', 'h1', 'h2', 'h3'] as $id) {
            $this->subscribe($id, self::ENDPOINT.$id);
        }

        return $rooms->start($room['code'], 'h0', seed: 7);
    }

    private function actingId(array $room): string
    {
        $seat = TrucoGame::fromArray($room['game'])->actingSeats()[0];

        return $room['seats'][$seat]['id'];
    }

    // ------------------------------------------------------------------
    // Ligar e desligar
    // ------------------------------------------------------------------

    #[Test]
    public function sem_chaves_vapid_as_notificacoes_estao_desligadas(): void
    {
        config(['truco.push.public_key' => null]);

        $this->withSession(['player_id' => 'ana'])->postJson('/push/subscricao', $this->payload())->assertNotFound();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('push.publicKey', null));
    }

    #[Test]
    public function a_chave_publica_vai_para_a_pagina(): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('push.publicKey', 'chave-publica-de-teste'));
    }

    #[Test]
    public function convidado_liga_as_notificacoes_e_recebe_aviso_de_teste(): void
    {
        Queue::fake();

        $this->withSession(['player_id' => 'convidado-1'])
            ->postJson('/push/subscricao', [...$this->payload(), 'welcome' => true])
            ->assertOk()
            ->assertJson(['created' => true]);

        $this->assertDatabaseHas('push_subscriptions', ['player_id' => 'convidado-1', 'endpoint' => self::ENDPOINT, 'user_id' => null]);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->playerId === 'convidado-1' && $job->message['tag'] === 'boas-vindas');
    }

    #[Test]
    public function o_mesmo_aparelho_passa_para_o_jogador_da_sessao_atual(): void
    {
        Queue::fake();
        $this->subscribe('convidado-antigo');

        // Depois de entrar na conta o id de jogador muda; o aparelho acompanha-o.
        $this->withSession(['player_id' => 'jogador-novo'])->postJson('/push/subscricao', $this->payload())->assertOk()->assertJson(['created' => false]);

        $this->assertSame(1, PushSubscription::count());
        $this->assertSame('jogador-novo', PushSubscription::first()->player_id);
        Queue::assertNothingPushed(); // sem "welcome", sem aviso de teste
    }

    #[Test]
    public function so_aceita_servicos_de_push_conhecidos(): void
    {
        $this->withSession(['player_id' => 'ana'])
            ->postJson('/push/subscricao', $this->payload('https://servidor-malicioso.example/x'))
            ->assertStatus(422);
        $this->withSession(['player_id' => 'ana'])
            ->postJson('/push/subscricao', $this->payload('http://fcm.googleapis.com/x'))
            ->assertStatus(422);

        $this->withSession(['player_id' => 'ana'])
            ->postJson('/push/subscricao', $this->payload('https://web.push.apple.com/QGr4'))
            ->assertOk();
        $this->assertSame(1, PushSubscription::count());
    }

    #[Test]
    public function desligar_so_apaga_o_proprio_aparelho(): void
    {
        $this->subscribe('ana');

        $this->withSession(['player_id' => 'outro'])->deleteJson('/push/subscricao', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->withSession(['player_id' => 'ana'])->deleteJson('/push/subscricao', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    // ------------------------------------------------------------------
    // Envio
    // ------------------------------------------------------------------

    #[Test]
    public function o_envio_apaga_aparelhos_que_ja_nao_existem(): void
    {
        $this->subscribe('ana', self::ENDPOINT.'vivo');
        $this->subscribe('ana', self::ENDPOINT.'morto');
        $sent = [];
        $this->app->instance(PushSender::class, new class($sent) implements PushSender
        {
            public function __construct(private array &$sent) {}

            public function send(PushSubscription $subscription, string $payload, array $options = []): bool
            {
                $this->sent[] = json_decode($payload, true);

                return ! str_ends_with($subscription->endpoint, 'morto');
            }
        });

        SendPushNotification::dispatchSync('ana', ['title' => 'Olá', 'body' => 'Teste', 'url' => '/', 'tag' => 't']);

        $this->assertCount(2, $sent);
        $this->assertSame('Olá', $sent[0]['title']);
        $this->assertSame([self::ENDPOINT.'vivo'], PushSubscription::pluck('endpoint')->all());
    }

    #[Test]
    public function quem_nao_ligou_as_notificacoes_nao_gera_trabalho(): void
    {
        Queue::fake();
        $rooms = app(RoomService::class);
        $room = $rooms->create('h0', 'Ana');
        $rooms->join($room['code'], 'h1', 'Bia');
        $rooms->start($room['code'], 'h0', seed: 7);

        Queue::assertNotPushed(SendPushNotification::class);
    }

    // ------------------------------------------------------------------
    // Mesa: "a partida começou" e "é a tua vez"
    // ------------------------------------------------------------------

    #[Test]
    public function ao_comecar_avisa_quem_tem_de_jogar_e_quem_estava_a_espera(): void
    {
        Queue::fake();
        $room = $this->fullRoom();
        $acting = $this->actingId($room);

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->playerId === $acting && $job->message['title'] === 'É a tua vez! 🃏'
            && $job->message['url'] === '/s/'.$room['code']);

        foreach (['h1', 'h2', 'h3'] as $id) {
            if ($id !== $acting) {
                Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->playerId === $id && $job->message['title'] === 'A partida começou');
            }
        }
        // O anfitrião carregou em "Começar": só recebe se for a vez dele. Ninguém recebe dois avisos.
        Queue::assertPushedTimes(SendPushNotification::class, $acting === 'h0' ? 4 : 3);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => ! str_contains(json_encode($job->message), 'hands'));
    }

    #[Test]
    public function quem_esta_a_olhar_para_a_mesa_nao_recebe_notificacao(): void
    {
        Queue::fake();
        $rooms = app(RoomService::class);
        $room = $rooms->create('h0', 'Ana');
        foreach (['h1', 'h2', 'h3'] as $i => $id) {
            $rooms->join($room['code'], $id, 'Jogador '.$i);
            $this->subscribe($id, self::ENDPOINT.$id);
            $rooms->markViewing($room['code'], $id);
        }
        $rooms->markViewing($room['code'], 'h0');
        $this->subscribe('h0', self::ENDPOINT.'h0');

        $rooms->start($room['code'], 'h0', seed: 7);

        Queue::assertNotPushed(SendPushNotification::class);
    }

    #[Test]
    public function aba_escondida_nao_conta_como_estar_a_olhar(): void
    {
        $rooms = app(RoomService::class);
        $room = $rooms->create('h0', 'Ana');

        $this->withSession(['player_id' => 'h0'])->getJson("/s/{$room['code']}/estado?oculto=1")->assertOk();
        $this->assertNull($rooms->lastViewed($room['code'], 'h0'));

        $this->withSession(['player_id' => 'h0'])->getJson("/s/{$room['code']}/estado")->assertOk();
        $this->assertNotNull($rooms->lastViewed($room['code'], 'h0'));
    }

    #[Test]
    public function depois_de_uma_jogada_avisa_o_seguinte_sem_repetir_avisos_seguidos(): void
    {
        Queue::fake();
        $rooms = app(RoomService::class);
        $room = $this->fullRoom();

        // Passado meio minuto, a vez de outro jogador gera novo aviso.
        $this->travel(31)->seconds();
        $first = $this->actingId($room);
        $seat = array_search($first, array_column($room['seats'], 'id'), true);
        $room = $rooms->act($room['code'], $first, 'play', $room['game']['hand']['hands'][$seat][0]);
        $next = $this->actingId($room);

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->playerId === $next && $job->message['title'] === 'É a tua vez! 🃏');
        $count = Queue::pushed(SendPushNotification::class)->count();

        // Uma mudança qualquer logo a seguir (ex.: outra jogada) não repete o aviso ao mesmo jogador.
        $rooms->markAbsent($room['code']);
        $rooms->act($room['code'], $next, 'play', $room['game']['hand']['hands'][($seat + 1) % 4][0]);
        Queue::assertPushedTimes(SendPushNotification::class, $count + (int) ($this->actingId($rooms->find($room['code'])) !== $first));
    }

    // ------------------------------------------------------------------
    // Fila automática
    // ------------------------------------------------------------------

    #[Test]
    public function fila_avisa_quem_esta_noutra_app_quando_encontra_partida(): void
    {
        Queue::fake();
        $queue = app(MatchmakingService::class);
        foreach (['ana', 'bia', 'caio', 'duda'] as $id) {
            $this->subscribe($id, self::ENDPOINT.$id);
            $queue->join($id, ucfirst($id));
        }

        $this->travel(10)->seconds();
        $queue->status('ana', visible: false); // ecrã da fila escondido
        $queue->status('bia');                 // a olhar para o ecrã
        $codes = $queue->tick();

        $this->assertCount(1, $codes);
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->playerId === 'ana'
            && $job->message['title'] === 'Encontrámos partida! 🎉' && $job->message['url'] === '/s/'.$codes[0]);
        Queue::assertNotPushed(SendPushNotification::class, fn ($job) => $job->playerId === 'bia');
    }

    #[Test]
    public function com_notificacoes_ligadas_fica_mais_tempo_na_fila_sem_o_ecra_aberto(): void
    {
        Queue::fake();
        $queue = app(MatchmakingService::class);
        $this->subscribe('ana');
        $queue->join('ana', 'Ana');
        $queue->join('bia', 'Bia');

        // Ninguém pergunta o estado durante 20 s (mais do que queue_expire).
        $this->travel(20)->seconds();
        $queue->tick();

        $this->assertSame('waiting', $queue->status('ana')['status']);
        $this->assertSame('none', $queue->status('bia')['status']);
    }
}
