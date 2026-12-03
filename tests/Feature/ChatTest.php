<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Events\RoomUpdated;
use App\Truco\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Conversa da mesa: mensagens, reações e limite contra spam.
 */
class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function createRoom(): string
    {
        $response = $this->withSession(['player_id' => 'p0'])->post('/salas', ['name' => 'Gabriel']);

        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    private function say(string $code, string $player, string $kind, string $body)
    {
        return $this->withSession(['player_id' => $player])
            ->postJson("/s/{$code}/conversa", ['kind' => $kind, 'body' => $body]);
    }

    #[Test]
    public function mensagem_chega_aos_outros_jogadores_pela_vista_e_em_tempo_real(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        Event::fake([ChatMessageSent::class, RoomUpdated::class]);

        $this->say($code, 'p0', 'text', '  Truco   ladrão!  ')
            ->assertOk()
            ->assertJsonPath('message.body', 'Truco ladrão!')
            ->assertJsonPath('message.seat', 0)
            ->assertJsonPath('message.name', 'Gabriel');

        $chat = $this->withSession(['player_id' => 'p1'])->getJson("/s/{$code}/estado")->json('chat');
        $this->assertCount(1, $chat);
        $this->assertSame('Truco ladrão!', $chat[0]['body']);

        Event::assertDispatched(ChatMessageSent::class, fn ($e) => $e->code === $code
            && $e->broadcastAs() === 'chat.message'
            && $e->broadcastWith()['message']['body'] === 'Truco ladrão!');

        // Falar não muda a versão da mesa (não obriga ninguém a recarregar as cartas).
        Event::assertNotDispatched(RoomUpdated::class);
    }

    #[Test]
    public function aviso_da_conversa_nunca_leva_cartas(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/comecar");

        Event::fake([ChatMessageSent::class]);
        $this->say($code, 'p0', 'emoji', '👏')->assertOk();

        Event::assertDispatched(ChatMessageSent::class, function ($e) {
            $this->assertSame(['id', 'seat', 'name', 'kind', 'body', 'at'], array_keys($e->broadcastWith()['message']));

            return true;
        });
    }

    #[Test]
    public function so_quem_esta_sentado_pode_falar(): void
    {
        $code = $this->createRoom();

        $this->say($code, 'intruso', 'text', 'olá')->assertStatus(422);
        $this->assertSame([], app(ChatService::class)->messages($code));
    }

    #[Test]
    public function reacoes_so_com_os_emojis_da_mesa(): void
    {
        $code = $this->createRoom();

        $this->say($code, 'p0', 'emoji', '🔥')->assertOk()->assertJsonPath('message.kind', 'emoji');
        $this->say($code, 'p0', 'emoji', 'texto qualquer')->assertStatus(422);
        $this->say($code, 'p0', 'nada', 'olá')->assertStatus(422);
    }

    #[Test]
    public function mensagens_vazias_sao_recusadas_e_longas_sao_cortadas(): void
    {
        $code = $this->createRoom();

        $this->say($code, 'p0', 'text', "   \n\t ")->assertStatus(422);

        $body = $this->say($code, 'p0', 'text', str_repeat('a', 300))->assertOk()->json('message.body');
        $this->assertLessThanOrEqual(ChatService::MAX_LENGTH + 1, mb_strlen($body));
    }

    #[Test]
    public function limite_contra_spam(): void
    {
        $code = $this->createRoom();
        $this->withSession(['player_id' => 'p1'])->post("/s/{$code}/entrar", ['name' => 'Maria']);

        for ($i = 0; $i < ChatService::BURST; $i++) {
            $this->say($code, 'p0', 'text', "msg {$i}")->assertOk();
        }
        $this->say($code, 'p0', 'text', 'mais uma')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Calma!'));

        // O limite é por jogador: a Maria continua a poder falar.
        $this->say($code, 'p1', 'text', 'olá')->assertOk();

        // Passado o intervalo, volta a poder falar.
        $this->travel(ChatService::BURST_SECONDS + 1)->seconds();
        $this->say($code, 'p0', 'text', 'voltei')->assertOk();
    }

    #[Test]
    public function guarda_so_as_ultimas_mensagens(): void
    {
        $code = $this->createRoom();
        $chat = app(ChatService::class);

        for ($i = 0; $i < ChatService::KEEP + 5; $i++) {
            $this->travel(ChatService::BURST_SECONDS)->seconds();
            $chat->send($code, 'p0', 'text', "msg {$i}");
        }

        $messages = $chat->messages($code);
        $this->assertCount(ChatService::KEEP, $messages);
        $this->assertSame('msg '.(ChatService::KEEP + 4), end($messages)['body']);
    }
}
