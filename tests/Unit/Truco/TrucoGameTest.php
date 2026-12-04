<?php

namespace Tests\Unit\Truco;

use App\Truco\Bot;
use App\Truco\Card;
use App\Truco\TrucoException;
use App\Truco\TrucoGame;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class TrucoGameTest extends TestCase
{
    /**
     * Cria um jogo com cartas fixas. O lugar 3 dá as cartas, por isso o lugar 0 começa.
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

    /** Joga uma vaza: lista de [lugar, carta] pela ordem. */
    private function round(TrucoGame $game, array $plays): void
    {
        foreach ($plays as [$seat, $card]) {
            $game->apply($seat, 'play', $card);
        }
    }

    private function simpleHands(): array
    {
        return [
            ['3o', '3e', '2o'],
            ['4o', '4e', '5o'],
            ['5e', '6o', '6e'],
            ['7e', '7c', 'Ko'],
        ];
    }

    // ------------------------------------------------------------------
    // Cartas e manilhas
    // ------------------------------------------------------------------

    #[Test]
    public function a_manilha_e_a_carta_seguinte_a_vira(): void
    {
        $this->assertSame('Q', Card::manilhaFor('7o'));
        $this->assertSame('K', Card::manilhaFor('Jc'));
        $this->assertSame('4', Card::manilhaFor('3p')); // depois do 3 volta ao 4
    }

    #[Test]
    public function o_zap_e_a_carta_mais_forte_e_os_naipes_so_contam_nas_manilhas(): void
    {
        $manilha = '4';
        $zap = Card::fromCode('4p')->strength($manilha);
        $copas = Card::fromCode('4c')->strength($manilha);
        $espadilha = Card::fromCode('4e')->strength($manilha);
        $picafumo = Card::fromCode('4o')->strength($manilha);

        $this->assertGreaterThan($copas, $zap);
        $this->assertGreaterThan($espadilha, $copas);
        $this->assertGreaterThan($picafumo, $espadilha);
        $this->assertGreaterThan(Card::fromCode('3o')->strength($manilha), $picafumo);

        $this->assertSame(Card::fromCode('3o')->strength($manilha), Card::fromCode('3p')->strength($manilha));
    }

    #[Test]
    public function o_baralho_tem_40_cartas_sem_8_9_e_10(): void
    {
        $deck = Card::fullDeck();
        $this->assertCount(40, $deck);
        $this->assertCount(40, array_unique($deck));
    }

    #[Test]
    public function cada_jogador_recebe_3_cartas_e_ha_uma_vira(): void
    {
        $game = TrucoGame::start(seed: 7);
        $all = [$game->hand['vira']];
        foreach ($game->hand['hands'] as $cards) {
            $this->assertCount(3, $cards);
            $all = [...$all, ...$cards];
        }
        $this->assertCount(13, array_unique($all));
    }

    // ------------------------------------------------------------------
    // Vazas
    // ------------------------------------------------------------------

    #[Test]
    public function quem_ganha_as_duas_primeiras_vazas_ganha_a_mao(): void
    {
        $game = $this->game($this->simpleHands());

        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $this->round($game, [[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']]);

        $this->assertSame([1, 0], $game->score);
        $this->assertSame(2, $game->handNumber);
        $this->assertSame(0, $game->lastHand['winnerTeam']);
    }

    #[Test]
    public function quem_ganha_a_vaza_comeca_a_seguinte(): void
    {
        $game = $this->game([
            ['4c', '3e', '2o'],
            ['3o', '4e', '5o'],
            ['5e', '6o', '6e'],
            ['7e', '7c', 'Ko'],
        ]);

        $this->round($game, [[0, '4c'], [1, '3o'], [2, '5e'], [3, '7e']]);

        $this->assertSame(1, $game->hand['turn']);
        $this->expectException(TrucoException::class);
        $game->apply(0, 'play', '3e');
    }

    #[Test]
    public function empate_na_primeira_vaza_decide_quem_ganhar_a_segunda(): void
    {
        $game = $this->game([
            ['3o', '4c', '5c'],
            ['3e', '2o', '6c'],
            ['4o', '5o', '6o'],
            ['4e', '5e', '6e'],
        ]);

        $this->round($game, [[0, '3o'], [1, '3e'], [2, '4o'], [3, '4e']]);
        $this->assertNull($game->hand['rounds'][0]['winnerTeam']);

        $this->round($game, [[0, '4c'], [1, '2o'], [2, '5o'], [3, '5e']]);

        $this->assertSame([0, 1], $game->score);
    }

    #[Test]
    public function empate_na_segunda_vaza_da_a_mao_a_quem_ganhou_a_primeira(): void
    {
        $game = $this->game([
            ['3o', 'Ko', '4c'],
            ['4o', 'Ke', '5c'],
            ['5o', '6o', '6c'],
            ['5e', '6e', '7c'],
        ]);

        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5o'], [3, '5e']]);
        $this->round($game, [[0, 'Ko'], [1, 'Ke'], [2, '6o'], [3, '6e']]);

        $this->assertSame([1, 0], $game->score);
    }

    #[Test]
    public function uma_vaza_para_cada_e_empate_na_terceira_da_a_mao_a_quem_fez_a_primeira(): void
    {
        $game = $this->game([
            ['3o', '4c', 'Ko'],
            ['2o', '3e', 'Kc'],
            ['4o', '5o', '6o'],
            ['4e', '5e', '6e'],
        ]);

        $this->round($game, [[0, '3o'], [1, '2o'], [2, '4o'], [3, '4e']]);
        $this->round($game, [[0, '4c'], [1, '3e'], [2, '5o'], [3, '5e']]);
        $this->round($game, [[1, 'Kc'], [2, '6o'], [3, '6e'], [0, 'Ko']]);

        $this->assertSame([1, 0], $game->score);
    }

    #[Test]
    public function tres_vazas_empatadas_ninguem_pontua(): void
    {
        $game = $this->game([
            ['3o', '2o', 'Ko'],
            ['3e', '2e', 'Ke'],
            ['4o', '5o', '6o'],
            ['4e', '5e', '6e'],
        ]);

        $this->round($game, [[0, '3o'], [1, '3e'], [2, '4o'], [3, '4e']]);
        $this->round($game, [[0, '2o'], [1, '2e'], [2, '5o'], [3, '5e']]);
        $this->round($game, [[0, 'Ko'], [1, 'Ke'], [2, '6o'], [3, '6e']]);

        $this->assertSame([0, 0], $game->score);
        $this->assertNull($game->lastHand['winnerTeam']);
    }

    #[Test]
    public function cartas_iguais_da_mesma_equipa_nao_empatam(): void
    {
        $game = $this->game([
            ['3o', '4c', '5c'],
            ['4o', '5o', '6c'],
            ['3e', '6o', '7o'],
            ['4e', '5e', '6e'],
        ], vira: 'Jc');

        $this->round($game, [[0, '3o'], [1, '4o'], [2, '3e'], [3, '4e']]);

        $this->assertSame(0, $game->hand['rounds'][0]['winnerTeam']);
    }

    #[Test]
    public function nao_se_pode_jogar_fora_da_vez_nem_carta_que_nao_se_tem(): void
    {
        $game = $this->game($this->simpleHands());

        try {
            $game->apply(1, 'play', '4o');
            $this->fail('Jogou fora da vez');
        } catch (TrucoException) {
        }

        $this->expectException(TrucoException::class);
        $game->apply(0, 'play', '4o');
    }

    // ------------------------------------------------------------------
    // Carta coberta
    // ------------------------------------------------------------------

    #[Test]
    public function nao_se_pode_jogar_carta_coberta_na_primeira_vaza(): void
    {
        $game = $this->game($this->simpleHands());

        $this->assertNotContains('cover', $game->availableActions(0));
        $this->expectException(TrucoException::class);
        $game->apply(0, 'cover', '3o');
    }

    #[Test]
    public function da_segunda_vaza_em_diante_pode_jogar_coberta(): void
    {
        $game = $this->game($this->simpleHands());
        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);

        $this->assertContains('cover', $game->availableActions(0));
        $game->apply(0, 'cover', '2o');

        $this->assertSame(['seat' => 0, 'card' => '2o', 'covered' => true], $game->hand['table'][0]);
        $this->assertNotContains('2o', $game->hand['hands'][0]);
        $this->assertSame(1, $game->hand['turn']);
    }

    #[Test]
    public function carta_coberta_perde_para_qualquer_carta_mesmo_sendo_manilha(): void
    {
        $game = $this->game([
            ['3o', 'Qp', '4c'],  // Qp é o zap (vira 7, manilha Q)
            ['2o', '4o', '5c'],
            ['5o', '6o', '6c'],
            ['5e', '6e', '7c'],
        ]);

        $this->round($game, [[0, '3o'], [1, '2o'], [2, '5o'], [3, '5e']]);
        $game->apply(0, 'cover', 'Qp');
        $this->round($game, [[1, '4o'], [2, '6o'], [3, '7c']]);

        $round = $game->hand['rounds'][1];
        $this->assertSame(1, $round['winnerTeam']);
        $this->assertSame(3, $round['winnerSeat']);
    }

    #[Test]
    public function a_carta_coberta_sobrevive_a_serializacao(): void
    {
        $game = $this->game($this->simpleHands());
        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $game->apply(0, 'cover', '2o');

        $copy = TrucoGame::fromArray(json_decode(json_encode($game->toArray()), true));

        $this->assertTrue($copy->hand['table'][0]['covered']);
    }

    #[Test]
    public function o_bot_joga_coberta_quando_ja_nao_ganha_a_vaza(): void
    {
        $game = $this->game($this->simpleHands());
        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $game->apply(0, 'play', '3e');

        $move = (new Bot(new Randomizer(new Mt19937(3))))->decide($game, 1);

        if ($move['action'] !== 'truco') {
            $this->assertSame(['action' => 'cover', 'card' => '4e'], $move);
        }
        $game->apply(1, $move['action'], $move['card'] ?? null);
    }

    // ------------------------------------------------------------------
    // Truco, seis, nove e doze
    // ------------------------------------------------------------------

    #[Test]
    public function truco_aceite_vale_3_pontos(): void
    {
        $game = $this->game($this->simpleHands());

        $game->apply(0, 'truco');
        $this->assertSame([1, 3], $game->actingSeats());
        $game->apply(3, 'accept');
        $this->assertSame(3, $game->hand['value']);

        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $this->round($game, [[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']]);

        $this->assertSame([3, 0], $game->score);
    }

    #[Test]
    public function correr_do_truco_da_1_ponto_a_quem_pediu(): void
    {
        $game = $this->game($this->simpleHands());

        $game->apply(0, 'truco');
        $game->apply(1, 'run');

        $this->assertSame([1, 0], $game->score);
        $this->assertSame('run', $game->lastHand['reason']);
        $this->assertSame(2, $game->handNumber);
    }

    #[Test]
    public function responder_ao_truco_com_seis_e_correr_do_seis_da_3_pontos(): void
    {
        $game = $this->game($this->simpleHands());

        $game->apply(0, 'truco');
        $game->apply(1, 'raise');

        $this->assertSame(3, $game->hand['value']);
        $this->assertSame(['team' => 1, 'seat' => 1, 'to' => 6], $game->hand['pending']);
        $this->assertSame([0, 2], $game->actingSeats());

        $game->apply(2, 'run');

        $this->assertSame([0, 3], $game->score);
    }

    #[Test]
    public function a_aposta_sobe_ate_doze_e_nao_passa_dai(): void
    {
        $game = $this->game($this->simpleHands());

        $game->apply(0, 'truco');   // 3
        $game->apply(1, 'raise');   // seis
        $game->apply(2, 'raise');   // nove
        $game->apply(3, 'raise');   // doze

        $this->assertSame(['accept', 'run'], $game->availableActions(0));
        $game->apply(0, 'accept');
        $this->assertSame(12, $game->hand['value']);
        $this->assertNotContains('truco', $game->availableActions(0));
    }

    #[Test]
    public function a_mesma_equipa_nao_pode_aumentar_duas_vezes_seguidas(): void
    {
        $game = $this->game($this->simpleHands());

        $game->apply(0, 'truco');
        $game->apply(1, 'accept');

        $this->assertSame(['play'], $game->availableActions(0));

        $game->apply(0, 'play', '3o');
        // A outra equipa pode pedir seis na sua vez.
        $this->assertContains('truco', $game->availableActions(1));
    }

    #[Test]
    public function so_quem_esta_na_vez_pode_pedir_truco(): void
    {
        $game = $this->game($this->simpleHands());

        $this->expectException(TrucoException::class);
        $game->apply(1, 'truco');
    }

    // ------------------------------------------------------------------
    // Mão de onze, mão de ferro e fim do jogo
    // ------------------------------------------------------------------

    #[Test]
    public function na_mao_de_onze_a_equipa_com_11_decide_antes_de_jogar(): void
    {
        $game = $this->game($this->simpleHands(), score: [11, 5]);

        $this->assertSame([0, 2], $game->actingSeats());
        $this->assertSame(['eleven_play', 'eleven_run'], $game->availableActions(2));
        $this->assertSame([], $game->availableActions(1));

        $game->apply(2, 'eleven_run');

        $this->assertSame([11, 6], $game->score);
    }

    #[Test]
    public function jogar_a_mao_de_onze_vale_3_e_nao_ha_truco(): void
    {
        $game = $this->game($this->simpleHands(), score: [5, 11]);

        $game->apply(1, 'eleven_play');

        $this->assertSame(3, $game->hand['value']);
        $this->assertSame(['play'], $game->availableActions(0));

        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $this->round($game, [[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']]);

        $this->assertSame([8, 11], $game->score);
    }

    #[Test]
    public function na_mao_de_ferro_vale_1_e_ninguem_pede_truco(): void
    {
        $game = $this->game($this->simpleHands(), score: [11, 11]);

        $this->assertTrue($game->hand['iron']);
        $this->assertNull($game->hand['eleven']);
        $this->assertSame(['play'], $game->availableActions(0));
        $this->assertSame(1, $game->hand['value']);
    }

    #[Test]
    public function o_jogo_acaba_quando_uma_equipa_chega_a_12(): void
    {
        $game = $this->game($this->simpleHands(), score: [10, 4]);

        $game->apply(0, 'truco');
        $game->apply(1, 'accept');
        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $this->round($game, [[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']]);

        $this->assertSame('finished', $game->status);
        $this->assertSame(0, $game->winnerTeam);
        $this->assertSame([12, 4], $game->score);
        $this->assertSame([], $game->actingSeats());
    }

    #[Test]
    public function depois_do_fim_nao_ha_mais_jogadas(): void
    {
        $game = $this->game($this->simpleHands(), score: [10, 4]);
        $game->apply(0, 'truco');
        $game->apply(1, 'accept');
        $this->round($game, [[0, '3o'], [1, '4o'], [2, '5e'], [3, '7e']]);
        $this->round($game, [[0, '3e'], [1, '4e'], [2, '6o'], [3, '7c']]);

        foreach (range(0, 3) as $seat) {
            $this->assertSame([], $game->availableActions($seat));
        }
        $this->expectException(TrucoException::class);
        $game->apply(0, 'play', '2o');
    }

    #[Test]
    public function nao_se_pode_jogar_a_carta_de_outro_jogador_nem_carta_inventada(): void
    {
        $game = $this->game($this->simpleHands());

        foreach (['4o', 'Xx', '', '8o'] as $card) {
            try {
                $game->apply(0, 'play', $card);
                $this->fail("Jogou a carta {$card}");
            } catch (TrucoException) {
            }
        }

        // Nada mudou: a mão continua com 3 cartas e a vez é do mesmo lugar.
        $this->assertCount(3, $game->hand['hands'][0]);
        $this->assertSame([0], $game->actingSeats());
    }

    #[Test]
    public function quem_nao_foi_pedido_nao_pode_aceitar_nem_correr(): void
    {
        $game = $this->game($this->simpleHands());
        $game->apply(0, 'truco');

        foreach ([[0, 'accept'], [2, 'accept'], [2, 'run'], [0, 'raise']] as [$seat, $action]) {
            try {
                $game->apply($seat, $action);
                $this->fail("O lugar {$seat} fez {$action}");
            } catch (TrucoException) {
            }
        }

        $this->assertNotNull($game->hand['pending']);
    }

    #[Test]
    public function o_estado_sobrevive_a_serializacao(): void
    {
        $game = $this->game($this->simpleHands());
        $game->apply(0, 'play', '3o');

        $copy = TrucoGame::fromArray(json_decode(json_encode($game->toArray()), true));
        $copy->apply(1, 'play', '4o');

        $this->assertSame(2, $copy->hand['turn']);
        $this->assertCount(2, $copy->hand['table']);
    }

    // ------------------------------------------------------------------
    // Bots
    // ------------------------------------------------------------------

    #[Test]
    public function quatro_bots_jogam_partidas_completas_sem_jogadas_invalidas(): void
    {
        for ($seed = 1; $seed <= 30; $seed++) {
            $game = TrucoGame::start(seed: $seed, dealer: $seed % 4);
            $bot = new Bot(new Randomizer(new Mt19937($seed)));

            $moves = 0;
            while ($game->status === 'playing') {
                $seat = $game->actingSeats()[0];
                $move = $bot->decide($game, $seat);
                $game->apply($seat, $move['action'], $move['card'] ?? null);
                $this->assertLessThan(2000, ++$moves, 'A partida não termina');
            }

            $this->assertSame(12, max($game->score));
            $this->assertSame($game->winnerTeam, array_search(12, $game->score, true));
        }
    }

    #[Test]
    public function o_bot_nao_gasta_carta_boa_quando_o_parceiro_ja_ganha(): void
    {
        $game = $this->game([
            ['3o', '4c', '5c'],
            ['4o', '5o', '6c'],
            ['Qp', '4e', '2c'],
            ['5e', '6e', '7c'],
        ]);
        $game->apply(0, 'play', '3o');
        $game->apply(1, 'play', '4o');

        $move = (new Bot(new Randomizer(new Mt19937(99))))->decide($game, 2);

        if ($move['action'] === 'play') {
            $this->assertSame('4e', $move['card']);
        } else {
            $this->assertSame('truco', $move['action']);
        }
    }
}
