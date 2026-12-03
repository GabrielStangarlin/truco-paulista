<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Truco\BotStyle;
use App\Truco\BotTalk;
use App\Truco\RoomService;
use App\Truco\TrucoGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Random\Randomizer;
use Tests\Support\SempreSim;
use Tests\TestCase;

/**
 * Falas dos bots na mesa: aparecem só no balão, com pausa entre falas e sem cartas.
 */
class BotTalkFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Bots não jogam sozinhos nestes testes e falam sempre que podem.
        Queue::fake();
        $this->app->instance(BotTalk::class, new BotTalk(new Randomizer(new SempreSim)));
    }

    private function rooms(): RoomService
    {
        return app(RoomService::class);
    }

    /** Gabriel sozinho com 3 bots; cartas fixas e o lugar 0 começa. */
    private function tableWithBots(): string
    {
        $response = $this->withSession(['player_id' => 'p0'])->post('/salas', ['name' => 'Gabriel']);
        $code = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->withSession(['player_id' => 'p0'])->post("/s/{$code}/comecar");
        $this->freshHand($code);

        return $code;
    }

    /** Põe uma mão nova com cartas fixas. */
    private function freshHand(string $code): void
    {
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->dealHand([
            '3o', '3e', '2o',
            '4o', '4e', '5o',
            '5e', '6o', '6e',
            '7e', '7c', 'Ko',
            '7o',
        ]);
        $room = $this->rooms()->find($code);
        $room['game'] = $game->toArray();
        Cache::store(config('truco.store'))->put("truco:room:{$code}", $room, 3600);
    }

    private function act(string $code, string $action, ?string $card = null)
    {
        return $this->withSession(['player_id' => 'p0'])->postJson("/s/{$code}/jogada", ['action' => $action, 'card' => $card]);
    }

    #[Test]
    public function cada_bot_recebe_uma_personalidade_diferente(): void
    {
        $code = $this->tableWithBots();
        $seats = $this->rooms()->find($code)['seats'];

        $personas = array_column(array_slice($seats, 1), 'persona');
        $this->assertCount(3, array_unique($personas));
        $this->assertCount(3, array_unique(array_column(array_slice($seats, 1), 'name')), 'Nomes repetidos na mesa');
        foreach ([1, 2, 3] as $seat) {
            $this->assertContains($seats[$seat]['name'], config("truco_falas.{$seats[$seat]['persona']}.names"));
        }
    }

    #[Test]
    public function a_mesa_mostra_o_estilo_de_jogo_de_cada_bot_sem_mostrar_cartas(): void
    {
        $code = $this->tableWithBots();
        $seats = $this->rooms()->find($code)['seats'];

        $view = $this->withSession(['player_id' => 'p0'])->getJson("/s/{$code}/estado")->json('seats');

        $this->assertNull($view[0]['style'], 'Humanos não têm estilo');
        foreach ([1, 2, 3] as $seat) {
            $style = BotStyle::from(config("truco_falas.{$seats[$seat]['persona']}.style"));
            $this->assertSame(['value' => $style->value, 'label' => $style->label(), 'hint' => $style->hint()], $view[$seat]['style']);
            $this->assertSame(['name', 'bot', 'userId', 'away', 'style'], array_keys($view[$seat]));
        }
    }

    #[Test]
    public function cada_personalidade_tem_um_estilo_proprio_e_nomes_unicos(): void
    {
        $personas = config('truco_falas');
        $styles = array_column($personas, 'style');

        $this->assertSame($styles, array_unique($styles), 'Duas personalidades com o mesmo estilo');
        foreach ($styles as $style) {
            $this->assertNotNull(BotStyle::tryFrom($style), "Estilo desconhecido: {$style}");
        }

        $names = array_merge(...array_column($personas, 'names'));
        $this->assertSame($names, array_unique($names), 'Nome de bot repetido entre personalidades');
        foreach ($personas as $key => $persona) {
            $this->assertContains($persona['name'], $persona['names'], $key);
            foreach ($persona['names'] as $name) {
                $this->assertStringStartsWith('Bot ', $name, $key);
            }
        }
    }

    #[Test]
    public function bot_provoca_no_balao_sem_cartas_e_sem_ir_para_o_historico(): void
    {
        $code = $this->tableWithBots();
        Event::fake([ChatMessageSent::class]);

        $this->act($code, 'truco')->assertOk();

        $sent = Event::dispatched(ChatMessageSent::class);
        $this->assertCount(1, $sent);
        $message = $sent[0][0]->broadcastWith()['message'];

        $this->assertSame(['id', 'seat', 'name', 'kind', 'body', 'at'], array_keys($message));
        $this->assertSame('bot', $message['kind']);
        $this->assertContains($message['seat'], [1, 3]); // os adversários reagem ao pedido
        $this->assertDoesNotMatchRegularExpression('/\{\w+\}/', $message['body']);
        foreach (['3o', '3e', '2o', '4o', '4e', '5o', '5e', '6o', '6e', '7e', '7c', 'Ko'] as $card) {
            $this->assertStringNotContainsString($card, json_encode($sent[0][0]->broadcastWith()));
        }

        // Só no balão: não fica guardada na conversa.
        $this->assertSame([], $this->withSession(['player_id' => 'p0'])->getJson("/s/{$code}/estado")->json('chat'));
    }

    #[Test]
    public function ha_uma_pausa_entre_falas(): void
    {
        $code = $this->tableWithBots();
        Event::fake([ChatMessageSent::class]);

        $this->act($code, 'truco')->assertOk();
        Event::assertDispatchedTimes(ChatMessageSent::class, 1);

        // Logo a seguir, outro pedido não dá fala.
        $this->freshHand($code);
        $this->act($code, 'truco')->assertOk();
        Event::assertDispatchedTimes(ChatMessageSent::class, 1);

        // Passada a pausa, voltam a falar.
        $this->travel(config('truco.bot_talk_cooldown') + 1)->seconds();
        $this->freshHand($code);
        $this->act($code, 'truco')->assertOk();
        Event::assertDispatchedTimes(ChatMessageSent::class, 2);
    }

    #[Test]
    public function falas_podem_ser_desligadas(): void
    {
        config(['truco.bot_talk' => false]);
        $code = $this->tableWithBots();
        Event::fake([ChatMessageSent::class]);

        $this->act($code, 'truco')->assertOk();

        Event::assertNotDispatched(ChatMessageSent::class);
    }

    #[Test]
    public function todas_as_personalidades_tem_falas_para_todos_os_momentos(): void
    {
        $personas = config('truco_falas');
        $this->assertGreaterThanOrEqual(4, count($personas), 'Precisa de pelo menos 4 para 3 bots diferentes e trocas.');

        foreach ($personas as $key => $persona) {
            $this->assertStringStartsWith('Bot ', $persona['name'], $key);
            foreach (array_keys(BotTalk::CHANCES) as $moment) {
                $lines = $persona['lines'][$moment] ?? [];
                $this->assertNotEmpty($lines, "{$key} sem falas para {$moment}");
                foreach ($lines as $line) {
                    preg_match_all('/\{(\w+)\}/', $line, $m);
                    $allowed = match ($moment) {
                        'pede' => ['pedido'],
                        'pediram', 'correram' => ['alvo'],
                        default => [],
                    };
                    $this->assertSame([], array_diff($m[1], $allowed), "Marcador inválido em {$key}.{$moment}: {$line}");
                    $this->assertLessThanOrEqual(70, mb_strlen($line), "Fala longa demais para o balão: {$line}");
                }
            }
        }
    }
}
