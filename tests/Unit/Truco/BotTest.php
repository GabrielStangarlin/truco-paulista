<?php

namespace Tests\Unit\Truco;

use App\Truco\Bot;
use App\Truco\BotArena;
use App\Truco\BotLevel;
use App\Truco\BotStyle;
use App\Truco\BotView;
use App\Truco\TrucoGame;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class BotTest extends TestCase
{
    /**
     * Jogo com cartas fixas. O lugar 3 dá as cartas, por isso o lugar 0 começa.
     *
     * @param  array<int, list<string>>  $hands
     */
    private function game(array $hands, string $vira = '7o', array $score = [0, 0]): TrucoGame
    {
        $game = new TrucoGame(seed: 1, dealer: 3);
        $game->score = $score;
        $game->dealHand([...$hands[0], ...$hands[1], ...$hands[2], ...$hands[3], $vira]);

        return $game;
    }

    private function bot(int $seed = 7): Bot
    {
        return new Bot(new Randomizer(new Mt19937($seed)), samples: 80);
    }

    /**
     * Carta escolhida pelo bot. Se ele pedir truco, os adversários aceitam e
     * pergunta-se outra vez (a mesma equipa não pode pedir duas vezes seguidas).
     */
    private function cardChoice(TrucoGame $game, int $seat, BotLevel $level): array
    {
        $move = $this->bot()->decide($game, $seat, $level);
        if ($move['action'] === 'truco') {
            $game->apply($seat, 'truco');
            $game->apply(TrucoGame::next($seat), 'accept');
            $move = $this->bot()->decide($game, $seat, $level);
        }

        return $move;
    }

    // ------------------------------------------------------------------
    // O bot só sabe o que um jogador naquele lugar saberia
    // ------------------------------------------------------------------

    #[Test]
    public function o_bot_nao_ve_as_cartas_dos_outros_jogadores(): void
    {
        $mine = ['3o', 'Ke', '5c'];
        $a = $this->game([$mine, ['4o', '4e', '5o'], ['Qp', '2c', '6e'], ['7e', '7c', 'Ko']]);
        $b = $this->game([$mine, ['Qc', 'Qe', 'Ap'], ['4c', '4p', '5e'], ['6o', '6c', '2o']]);

        // A vista é igual, por isso a decisão também tem de ser igual.
        $this->assertEquals(BotView::fromGame($a, 0), BotView::fromGame($b, 0));

        foreach (BotLevel::cases() as $level) {
            $this->assertSame(
                $this->bot(42)->decide($a, 0, $level),
                $this->bot(42)->decide($b, 0, $level),
                "O bot {$level->label()} decidiu de forma diferente com cartas escondidas diferentes",
            );
        }
    }

    #[Test]
    public function a_carta_coberta_de_outro_jogador_fica_escondida_na_vista_do_bot(): void
    {
        $game = $this->game([['3o', '3e', '2o'], ['4o', '4e', '5o'], ['5e', '6o', '6e'], ['7e', '7c', 'Ko']]);
        foreach ([[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']] as [$seat, $card]) {
            $game->apply($seat, 'play', $card);
        }
        $game->apply(0, 'play', '3e');
        $game->apply(1, 'cover', '4e');

        $this->assertNull(BotView::fromGame($game, 2)->table[1]['card']);
        $this->assertNotContains('4e', BotView::fromGame($game, 2)->knownCards());
        $this->assertSame('4e', BotView::fromGame($game, 1)->table[1]['card']);
    }

    #[Test]
    public function o_bot_so_ve_as_cartas_do_parceiro_na_mao_de_onze(): void
    {
        $hands = [['3o', '3e', '2o'], ['4o', '4e', '5o'], ['5e', '6o', '6e'], ['7e', '7c', 'Ko']];

        $this->assertNull(BotView::fromGame($this->game($hands), 0)->partnerCards);

        $eleven = $this->game($hands, score: [11, 4]);
        $this->assertSame(['5e', '6o', '6e'], BotView::fromGame($eleven, 0)->partnerCards);
        $this->assertNull(BotView::fromGame($eleven, 1)->partnerCards, 'Os adversários não veem nada');
    }

    // ------------------------------------------------------------------
    // Partidas completas
    // ------------------------------------------------------------------

    public static function confrontos(): array
    {
        return [
            'fácil contra difícil' => [BotLevel::Facil, BotLevel::Dificil],
            'médio contra fácil' => [BotLevel::Medio, BotLevel::Facil],
            'difícil contra médio' => [BotLevel::Dificil, BotLevel::Medio],
        ];
    }

    #[Test]
    #[DataProvider('confrontos')]
    public function bots_de_niveis_diferentes_jogam_partidas_completas_sem_jogadas_invalidas(BotLevel $a, BotLevel $b): void
    {
        $arena = new BotArena(samples: 30);

        for ($seed = 1; $seed <= 6; $seed++) {
            $this->assertContains($arena->match($a, $b, $seed), [0, 1]);
        }
    }

    #[Test]
    public function o_bot_dificil_ganha_ao_facil_na_maior_parte_das_partidas(): void
    {
        $wins = (new BotArena(samples: 40))->series(BotLevel::Dificil, BotLevel::Facil, 20);

        $this->assertGreaterThanOrEqual(14, $wins, "O difícil só ganhou {$wins} de 20 ao fácil");
    }

    // ------------------------------------------------------------------
    // Jogar as cartas
    // ------------------------------------------------------------------

    #[Test]
    public function o_bot_dificil_ganha_a_vaza_com_a_carta_mais_fraca_que_chega_e_guarda_a_manilha(): void
    {
        // Vira 6: a manilha é o 7.
        $game = $this->game([['Ko', '4c', '5c'], ['4o', '5o', '6c'], ['4e', '5e', '6e'], ['Ap', '7c', '4p']], vira: '6o');
        $game->apply(0, 'play', 'Ko');
        $game->apply(1, 'play', '4o');
        $game->apply(2, 'play', '4e');

        $this->assertSame(['action' => 'play', 'card' => 'Ap'], $this->cardChoice($game, 3, BotLevel::Dificil));
    }

    #[Test]
    #[DataProvider('niveisEspertos')]
    public function o_bot_nao_gasta_a_manilha_quando_o_parceiro_ja_ganha_no_pe(BotLevel $level): void
    {
        $game = $this->game([['4c', '5c', '6c'], ['3o', '5o', '6o'], ['4e', '5e', '6e'], ['Qp', 'Ke', '4p']]);
        $game->apply(0, 'play', '4c');
        $game->apply(1, 'play', '3o');
        $game->apply(2, 'play', '4e');

        $this->assertSame(['action' => 'play', 'card' => '4p'], $this->cardChoice($game, 3, $level));
    }

    public static function niveisEspertos(): array
    {
        return ['médio' => [BotLevel::Medio], 'difícil' => [BotLevel::Dificil]];
    }

    #[Test]
    public function o_bot_facil_nunca_joga_coberta(): void
    {
        for ($seed = 1; $seed <= 15; $seed++) {
            $game = TrucoGame::start(seed: $seed);
            $bot = new Bot(new Randomizer(new Mt19937($seed)));
            while ($game->status === 'playing') {
                $seat = $game->actingSeats()[0];
                $move = $bot->decide($game, $seat, BotLevel::Facil);
                $this->assertNotSame('cover', $move['action']);
                $game->apply($seat, $move['action'], $move['card'] ?? null);
            }
        }
    }

    // ------------------------------------------------------------------
    // Truco e mão de onze
    // ------------------------------------------------------------------

    #[Test]
    public function o_bot_dificil_corre_do_truco_com_mao_fraca(): void
    {
        // Vira 7: a manilha é a dama (Q).
        $game = $this->game([['3o', '3e', '2o'], ['4o', '5e', '6c'], ['5o', '6o', '6e'], ['7e', '7c', 'Ko']]);
        $game->apply(0, 'truco');

        $this->assertSame(['action' => 'run'], $this->bot()->decide($game, 1, BotLevel::Dificil));
    }

    #[Test]
    public function o_bot_dificil_aceita_ou_aumenta_o_truco_com_mao_forte(): void
    {
        $game = $this->game([['4o', '5o', '6o'], ['Qp', 'Qc', '3e'], ['4e', '5e', '6e'], ['7e', '7c', 'Ko']]);
        $game->apply(0, 'truco');

        $this->assertContains($this->bot()->decide($game, 1, BotLevel::Dificil)['action'], ['accept', 'raise']);
    }

    #[Test]
    #[DataProvider('niveisEspertos')]
    public function o_bot_nao_corre_quando_correr_da_a_partida_aos_adversarios(BotLevel $level): void
    {
        // A equipa 1 tem 9: se a equipa 0 correr do seis, a equipa 1 ganha 3 e chega aos 12.
        $game = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['7e', '7c', 'Ko']], score: [2, 9]);
        $game->apply(0, 'truco');
        $game->apply(1, 'raise');

        $this->assertContains($this->bot()->decide($game, 0, $level)['action'], ['accept', 'raise']);
    }

    #[Test]
    public function o_bot_dificil_corre_da_mao_de_onze_com_jogo_fraco_e_joga_com_jogo_forte(): void
    {
        $weak = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['Qp', '7c', 'Ko']], score: [11, 5]);
        $this->assertSame(['action' => 'eleven_run'], $this->bot()->decide($weak, 0, BotLevel::Dificil));

        $strong = $this->game([['Qp', '3e', '6c'], ['4o', '5e', '2o'], ['Qc', '2e', '6e'], ['7e', '7c', 'Ko']], score: [11, 5]);
        $this->assertSame(['action' => 'eleven_play'], $this->bot()->decide($strong, 0, BotLevel::Dificil));
    }

    #[Test]
    public function o_bot_dificil_nao_faz_bluff_quando_perder_daria_a_partida(): void
    {
        // A equipa 1 tem 10: se a equipa 0 pedir truco e perder, a equipa 1 ganha a partida.
        for ($seed = 1; $seed <= 40; $seed++) {
            $game = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['Qp', '7c', 'Ko']], score: [3, 10]);
            $move = (new Bot(new Randomizer(new Mt19937($seed)), samples: 40))->decide($game, 0, BotLevel::Dificil);
            $this->assertNotSame('truco', $move['action']);
        }
    }

    // ------------------------------------------------------------------
    // Estilos de jogo (blefador, conservador, analista...)
    // ------------------------------------------------------------------

    public static function estilos(): array
    {
        $cases = [];
        foreach (BotStyle::cases() as $style) {
            $cases[$style->label()] = [$style];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('estilos')]
    public function todos_os_estilos_jogam_partidas_completas_sem_jogadas_invalidas(BotStyle $style): void
    {
        $arena = new BotArena(samples: 20);

        foreach (BotLevel::cases() as $i => $level) {
            $this->assertContains($arena->match($level, BotLevel::Medio, 10 + $i, $style, BotStyle::Equilibrado), [0, 1]);
        }
    }

    #[Test]
    public function o_blefador_pede_truco_com_mao_fraca_muito_mais_que_o_conservador(): void
    {
        $asks = [];
        foreach ([BotStyle::Blefador, BotStyle::Conservador] as $style) {
            $asks[$style->value] = 0;
            for ($seed = 1; $seed <= 300; $seed++) {
                $game = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['Qp', '7c', 'Ko']]);
                $move = $this->bot($seed)->decide($game, 0, BotLevel::Medio, $style);
                $asks[$style->value] += $move['action'] === 'truco' ? 1 : 0;
            }
        }

        $this->assertGreaterThan(30, $asks['blefador'], 'O blefador quase não blefou');
        $this->assertGreaterThan(3 * max($asks['conservador'], 1), $asks['blefador']);
    }

    #[Test]
    public function com_mao_media_o_destemido_paga_para_ver_e_o_conservador_corre(): void
    {
        // Vira 7: a manilha é a dama. Valete, valete e rei: jogo mediano.
        $hands = [['4o', '5o', '6o'], ['Jo', 'Je', 'Ko'], ['4e', '5e', '6e'], ['7e', '7c', '3o']];

        foreach ([[BotStyle::Destemido, 'accept'], [BotStyle::Conservador, 'run']] as [$style, $expected]) {
            $game = $this->game($hands);
            $game->apply(0, 'truco');

            $this->assertSame(['action' => $expected], $this->bot()->decide($game, 1, BotLevel::Medio, $style), $style->label());
        }
    }

    #[Test]
    #[DataProvider('estilos')]
    public function nenhum_estilo_corre_quando_correr_da_a_partida_aos_adversarios(BotStyle $style): void
    {
        foreach (BotLevel::cases() as $level) {
            $game = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['7e', '7c', 'Ko']], score: [2, 9]);
            $game->apply(0, 'truco');
            $game->apply(1, 'raise');

            if ($level === BotLevel::Facil) {
                continue; // o fácil não olha para o placar
            }
            $this->assertContains($this->bot()->decide($game, 0, $level, $style)['action'], ['accept', 'raise'], $level->label());
        }
    }

    #[Test]
    #[DataProvider('estilos')]
    public function nenhum_estilo_blefa_no_dificil_quando_perder_daria_a_partida(BotStyle $style): void
    {
        for ($seed = 1; $seed <= 25; $seed++) {
            $game = $this->game([['4o', '5e', '6c'], ['3o', '3e', '2o'], ['4e', '5o', '6e'], ['Qp', '7c', 'Ko']], score: [3, 10]);
            $move = (new Bot(new Randomizer(new Mt19937($seed)), samples: 30))->decide($game, 0, BotLevel::Dificil, $style);
            $this->assertNotSame('truco', $move['action']);
        }
    }

    #[Test]
    public function o_estilo_nao_muda_o_que_o_bot_ve(): void
    {
        // Mesma vista, mesma semente: o estilo só muda a decisão, nunca a informação.
        $mine = ['3o', 'Ke', '5c'];
        $a = $this->game([$mine, ['4o', '4e', '5o'], ['Qp', '2c', '6e'], ['7e', '7c', 'Ko']]);
        $b = $this->game([$mine, ['Qc', 'Qe', 'Ap'], ['4c', '4p', '5e'], ['6o', '6c', '2o']]);

        foreach (BotStyle::cases() as $style) {
            $this->assertSame(
                $this->bot(42)->decide($a, 0, BotLevel::Dificil, $style),
                $this->bot(42)->decide($b, 0, BotLevel::Dificil, $style),
                $style->label(),
            );
        }
    }
}
