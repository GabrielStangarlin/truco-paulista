<?php

namespace Tests\Unit\Truco;

use App\Truco\Card;
use App\Truco\TrucoException;
use App\Truco\Tutorial\TutorialLessons;
use App\Truco\Tutorial\TutorialService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TutorialTest extends TestCase
{
    /** Equipa que tem de ganhar a mão de cada lição. */
    private const WINNERS = [1 => 0, 2 => 0, 3 => 0, 4 => 1, 5 => 0, 6 => 0];

    public static function lessons(): array
    {
        return array_map(fn ($n) => [$n], array_combine(array_keys(TutorialLessons::all()), array_keys(TutorialLessons::all())));
    }

    /**
     * Joga a lição inteira seguindo o guião, como faria o jogador.
     *
     * @return list<array> todas as vistas, pela ordem
     */
    private function playThrough(int $number): array
    {
        $tutorial = new TutorialService;
        $state = $tutorial->start($number);
        $views = [$tutorial->view($state, 'Ana')];

        for ($guard = 0; ! $tutorial->isDone($state); $guard++) {
            $this->assertLessThan(100, $guard, 'A lição não acaba.');
            $step = end($views)['step'];
            $state = $step['waiting'] === 'action'
                ? $tutorial->act($state, $step['action'], $step['card'])
                : $tutorial->advance($state);
            $views[] = $tutorial->view($state, 'Ana');
        }

        return $views;
    }

    #[Test]
    public function ha_seis_licoes_com_cartas_validas_e_sem_repetidas(): void
    {
        $this->assertSame(6, TutorialLessons::count());

        foreach (TutorialLessons::all() as $n => $lesson) {
            $deck = TutorialService::deck($lesson);
            $this->assertCount(13, $deck, "Lição {$n}");
            $this->assertSame($deck, array_values(array_unique($deck)), "Lição {$n} tem cartas repetidas");
            foreach ($deck as $code) {
                Card::fromCode($code); // falha com carta inválida
            }
        }
    }

    #[Test]
    #[DataProvider('lessons')]
    public function cada_licao_joga_se_ate_ao_fim_com_o_motor_verdadeiro(int $number): void
    {
        $views = $this->playThrough($number);
        $last = end($views);

        $this->assertSame('done', $last['step']['waiting']);
        $this->assertTrue($last['game']['ended'], 'A lição deve acabar com a mão terminada.');
        $this->assertSame(self::WINNERS[$number], $last['game']['lastHand']['winnerTeam']);
        // No fim, a mão nova que o motor já deu não aparece.
        $this->assertSame([], $last['game']['myCards']);
    }

    #[Test]
    #[DataProvider('lessons')]
    public function a_vista_nunca_mostra_as_cartas_dos_bots(int $number): void
    {
        $lesson = TutorialLessons::find($number);
        $botCards = [...$lesson['hands'][1], ...$lesson['hands'][3]];
        $partnerCards = $lesson['hands'][2];

        foreach ($this->playThrough($number) as $view) {
            $hidden = $view['game'];
            // Cartas já jogadas são públicas; o resto da vista não pode ter cartas dos bots.
            unset($hidden['table'], $hidden['lastRound'], $hidden['vira']);
            $json = json_encode($hidden);

            foreach ($botCards as $card) {
                $this->assertStringNotContainsString("\"{$card}\"", $json, "Lição {$number}: carta {$card} de um adversário à vista");
            }
            if ($view['game']['partnerCards'] === null) {
                foreach ($partnerCards as $card) {
                    $this->assertStringNotContainsString("\"{$card}\"", $json, "Lição {$number}: carta {$card} do parceiro à vista");
                }
            }
        }
    }

    #[Test]
    public function na_mao_de_onze_ve_se_as_cartas_do_parceiro(): void
    {
        $tutorial = new TutorialService;
        $view = $tutorial->view($tutorial->start(6), 'Ana');

        $this->assertSame([11, 8], $view['game']['score']);
        $this->assertSame(['7p', '2c', '4e'], $view['game']['partnerCards']);
    }

    #[Test]
    public function so_aceita_a_jogada_que_o_guiao_pede(): void
    {
        $tutorial = new TutorialService;
        $state = $tutorial->start(1);
        for ($i = 0; $i < 4; $i++) {
            $state = $tutorial->advance($state);
        }

        try {
            $tutorial->act($state, 'play', 'Kp');
            $this->fail('Devia recusar outra carta.');
        } catch (TrucoException $e) {
            $this->assertSame('Nesta lição, joga o 3 de copas.', $e->getMessage());
        }

        // Continuar também não salta a jogada.
        $this->expectException(TrucoException::class);
        $tutorial->advance($state);
    }

    #[Test]
    public function a_jogada_de_um_bot_so_mostra_a_explicacao_depois_de_acontecer(): void
    {
        $tutorial = new TutorialService;
        $state = $tutorial->start(1);
        for ($i = 0; $i < 4; $i++) {
            $state = $tutorial->advance($state);
        }
        $state = $tutorial->act($state, 'play', '3c');
        $state = $tutorial->advance($state); // Rita joga (sem explicação)

        $view = $tutorial->view($state, 'Ana');
        $this->assertSame('auto', $view['step']['waiting']);
        $this->assertNull($view['step']['say']);
        $this->assertCount(2, $view['game']['table']);

        $state = $tutorial->advance($state); // Zé joga, com explicação
        $view = $tutorial->view($state, 'Ana');
        $this->assertSame('continue', $view['step']['waiting']);
        $this->assertStringContainsString('Zé', $view['step']['say']);
        $this->assertCount(3, $view['game']['table']);
    }

    #[Test]
    public function os_passos_do_jogador_explicam_o_que_fazer(): void
    {
        foreach (TutorialLessons::all() as $n => $lesson) {
            foreach ($lesson['steps'] as $i => $step) {
                $this->assertTrue(isset($step['say']) || isset($step['bot']), "Lição {$n}, passo {$i} sem texto");
                if (isset($step['you'])) {
                    $this->assertNotEmpty($step['say'], "Lição {$n}, passo {$i}");
                }
            }
        }
    }
}
