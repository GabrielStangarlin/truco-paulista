<?php

namespace Tests\Unit\Truco;

use App\Truco\BotStyle;
use App\Truco\BotTalk;
use App\Truco\TrucoGame;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Tests\Support\SempreSim;

class BotTalkTest extends TestCase
{
    private const PERSONAS = [
        'teste' => [
            'name' => 'Bot Teste',
            'label' => 'o Teste',
            'lines' => [
                'pede' => ['{pedido}!'],
                'pediram' => ['Com o quê, {alvo}?'],
                'aceita' => ['Desce!'],
                'corre' => ['Fui.'],
                'correram' => ['Correu, {alvo}!', 'Arregou, {alvo}!'],
                'vaza' => ['Minha!'],
                'mao_ganha' => ['Chora!'],
                'mao_perdida' => ['Sorte.'],
                'onze_joga' => ['Jogo!'],
                'onze_corre' => ['Corro.'],
                'partida_ganha' => ['Ganhei!'],
                'partida_perdida' => ['Perdi.'],
            ],
        ],
    ];

    private function talk(): BotTalk
    {
        return new BotTalk(new Randomizer(new SempreSim), self::PERSONAS);
    }

    /** Humanos nos lugares 0 e 2, bots nos lugares 1 e 3. */
    private function seats(): array
    {
        return [
            0 => ['id' => 'p0', 'name' => 'Gabriel', 'bot' => false, 'away' => false],
            1 => ['id' => 'bot-1', 'name' => 'Bot Teste', 'bot' => true, 'persona' => 'teste'],
            2 => ['id' => 'p2', 'name' => 'Maria', 'bot' => false, 'away' => false],
            3 => ['id' => 'bot-3', 'name' => 'Bot Teste', 'bot' => true, 'persona' => 'teste'],
        ];
    }

    /** O lugar 3 dá as cartas, por isso o lugar 0 começa. */
    private function game(array $score = [0, 0]): TrucoGame
    {
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->score = $score;
        $game->dealHand([
            '3o', '3e', '2o',
            '4o', '4e', '5o',
            '5e', '6o', '6e',
            '7e', '7c', 'Ko',
            '7o',
        ]);

        return $game;
    }

    /** Aplica a jogada e devolve a fala que ela provoca. */
    private function react(TrucoGame $game, int $seat, string $action, ?string $card = null, array $seats = [], bool $quiet = false, array $recent = []): ?array
    {
        $before = $game->toArray();
        $game->apply($seat, $action, $card);

        return $this->talk()->react($before, $game->toArray(), $seat, $action, $seats ?: $this->seats(), $recent, $quiet);
    }

    #[Test]
    public function bot_que_pede_truco_grita_o_pedido(): void
    {
        $game = $this->game();
        $game->apply(0, 'play', '3o');

        $line = $this->react($game, 1, 'truco');

        $this->assertSame(1, $line['seat']);
        $this->assertSame('pede', $line['moment']);
        $this->assertSame('TRUCO!', $line['body']);
    }

    #[Test]
    public function aumento_usa_o_nome_do_novo_pedido(): void
    {
        $game = $this->game();
        $game->apply(0, 'truco');

        $line = $this->react($game, 1, 'raise');

        $this->assertSame('SEIS!', $line['body']);
    }

    #[Test]
    public function humano_pede_truco_e_um_bot_adversario_provoca_pelo_nome(): void
    {
        $line = $this->react($this->game(), 0, 'truco');

        $this->assertContains($line['seat'], [1, 3]);
        $this->assertSame('Com o quê, Gabriel?', $line['body']);
    }

    #[Test]
    public function quem_corre_do_truco_do_bot_leva_zoeira(): void
    {
        $game = $this->game();
        $game->apply(0, 'play', '3o');
        $game->apply(1, 'truco');

        $line = $this->react($game, 0, 'run');

        $this->assertSame('correram', $line['moment']);
        $this->assertContains($line['seat'], [1, 3]);
        $this->assertStringContainsString('Gabriel', $line['body']);
    }

    #[Test]
    public function bot_que_ganha_a_vaza_pode_gabar_se(): void
    {
        // Vira 7: a manilha é a dama. O lugar 3 (bot) tem a dama de paus e ganha a vaza.
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->dealHand([
            '4o', '4e', '5o',
            '5e', '6o', '6e',
            '4c', '5c', '6c',
            'Qc', '7c', 'Ko',
            '7o',
        ]);
        $game->apply(0, 'play', '4o');
        $game->apply(1, 'play', '5e');
        $game->apply(2, 'play', '4c');

        $line = $this->react($game, 3, 'play', 'Qc');

        $this->assertSame(3, $line['seat']);
        $this->assertSame('Minha!', $line['body']);
    }

    #[Test]
    public function humano_que_ganha_a_vaza_nao_faz_bot_falar(): void
    {
        $game = $this->game();
        $game->apply(0, 'play', '3o');
        $game->apply(1, 'play', '4o');
        $game->apply(2, 'play', '5e');

        $this->assertNull($this->react($game, 3, 'play', '7e'));
    }

    #[Test]
    public function fim_da_partida_fala_sempre_mesmo_em_pausa(): void
    {
        // Equipa 0 na mão de onze: joga e ganha as duas primeiras vazas com os 3.
        $game = $this->game([11, 0]);
        $game->apply(0, 'eleven_play');
        $game->apply(0, 'play', '3o');
        $game->apply(1, 'play', '4o');
        $game->apply(2, 'play', '5e');
        $game->apply(3, 'play', '7e');
        $game->apply(0, 'play', '3e');
        $game->apply(1, 'play', '4e');
        $game->apply(2, 'play', '6o');
        $before = $game->toArray();
        $game->apply(3, 'play', '7c');
        $this->assertSame('finished', $game->status);

        $line = $this->talk()->react($before, $game->toArray(), 3, 'play', $this->seats(), quiet: true);

        $this->assertSame('partida_perdida', $line['moment']);
    }

    #[Test]
    public function em_pausa_os_outros_momentos_ficam_calados(): void
    {
        $this->assertNull($this->react($this->game(), 0, 'truco', quiet: true));
    }

    #[Test]
    public function humano_ausente_com_bot_a_jogar_por_ele_nao_fala(): void
    {
        $seats = $this->seats();
        $seats[1] = ['id' => 'p1', 'name' => 'Ana', 'bot' => false, 'away' => true];
        $seats[3] = ['id' => 'p3', 'name' => 'Rui', 'bot' => false, 'away' => true];
        $game = $this->game();
        $game->apply(0, 'play', '3o');

        $this->assertNull($this->react($game, 1, 'truco', seats: $seats));
    }

    #[Test]
    public function evita_repetir_frases_ditas_ha_pouco(): void
    {
        $game = $this->game();
        $game->apply(0, 'play', '3o');
        $game->apply(1, 'truco');

        $line = $this->react($game, 0, 'run', recent: ['Correu, {alvo}!']);

        $this->assertSame('Arregou, Gabriel!', $line['body']);
    }

    #[Test]
    public function personalidades_escolhidas_sao_todas_diferentes(): void
    {
        $personas = ['a' => [], 'b' => [], 'c' => [], 'd' => [], 'e' => []];
        $talk = new BotTalk(new Randomizer, $personas);

        $picked = $talk->pickPersonas(4);

        $this->assertCount(4, $picked);
        $this->assertCount(4, array_unique($picked));
    }

    #[Test]
    public function nome_curto_tira_o_prefixo_bot(): void
    {
        $this->assertSame('Zé', BotTalk::shortName('Bot Zé'));
        $this->assertSame('Gabriel', BotTalk::shortName('Gabriel'));
    }

    #[Test]
    public function nome_do_bot_e_sorteado_sem_repetir_os_da_mesa(): void
    {
        $personas = ['x' => ['name' => 'Bot Ana', 'names' => ['Bot Ana', 'Bot Bia', 'Bot Cris'], 'style' => 'blefador']];
        $talk = new BotTalk(new Randomizer, $personas);

        for ($i = 0; $i < 20; $i++) {
            $this->assertSame('Bot Cris', $talk->pickName('x', ['Bot Ana', 'Bot Bia']));
            $this->assertContains($talk->pickName('x'), ['Bot Ana', 'Bot Bia', 'Bot Cris']);
        }
        $this->assertSame('Bot Ana', $talk->pickName('x', ['Bot Ana', 'Bot Bia', 'Bot Cris']), 'Sem nomes livres usa o principal');
    }

    #[Test]
    public function estilo_vem_da_personalidade_e_mesas_antigas_reconhecem_os_nomes_novos(): void
    {
        $personas = ['x' => ['name' => 'Bot Ana', 'names' => ['Bot Ana', 'Bot Bia'], 'style' => 'analista', 'lines' => []]];
        $talk = new BotTalk(new Randomizer, $personas);

        $this->assertSame(BotStyle::Analista, $talk->styleOf('x'));
        $this->assertSame(BotStyle::Equilibrado, $talk->styleOf('nao-existe'));
        $this->assertSame('x', $talk->personaOf([['name' => 'Bot Bia', 'bot' => true]], 0));
    }
}
