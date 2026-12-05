<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TutorialFlowTest extends TestCase
{
    use RefreshDatabase;

    /** Abre a lição e segue o guião pelos pedidos HTTP até ao fim. Devolve a última resposta. */
    private function playLesson(int $number): TestResponse
    {
        $view = null;
        $this->get("/aprender/{$number}")
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$view) {
                $page->component('Tutorial/Lesson');
                $view = $page->toArray()['props']['initialState'];
            });

        for ($guard = 0; $view['step']['waiting'] !== 'done'; $guard++) {
            $this->assertLessThan(100, $guard);
            $response = $view['step']['waiting'] === 'action'
                ? $this->postJson("/aprender/{$number}/jogada", ['action' => $view['step']['action'], 'card' => $view['step']['card']])
                : $this->postJson("/aprender/{$number}/avancar");
            $response->assertOk();
            $view = $response->json();
        }

        return $response;
    }

    #[Test]
    public function a_pagina_do_tutorial_lista_as_licoes(): void
    {
        $this->get('/aprender')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Tutorial/Index')
                ->has('lessons', 6)
                ->where('lessons.0.title', 'Cartas e vazas')
                ->where('lessons.0.done', false));
    }

    #[Test]
    public function um_convidado_faz_uma_licao_ate_ao_fim(): void
    {
        $response = $this->playLesson(1);

        $response->assertJsonPath('completed', 1)
            ->assertJsonPath('achievement', null)
            ->assertJsonPath('lesson.next', 2)
            ->assertJsonPath('game.score', [1, 0]);

        $this->get('/aprender')->assertInertia(fn (AssertableInertia $page) => $page->where('lessons.0.done', true)->where('lessons.1.done', false));
    }

    #[Test]
    public function uma_jogada_diferente_da_pedida_e_recusada_com_explicacao(): void
    {
        $this->get('/aprender/1')->assertOk();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/aprender/1/avancar')->assertOk();
        }

        $this->postJson('/aprender/1/jogada', ['action' => 'play', 'card' => '5o'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Nesta lição, joga o 3 de copas.');
    }

    #[Test]
    public function jogar_noutra_licao_que_nao_a_aberta_da_erro(): void
    {
        $this->get('/aprender/1')->assertOk();

        $this->postJson('/aprender/2/avancar')->assertStatus(409);
        $this->get('/aprender/99')->assertNotFound();
    }

    #[Test]
    public function recomecar_volta_ao_primeiro_passo(): void
    {
        $this->get('/aprender/2')->assertOk();
        $this->postJson('/aprender/2/avancar')->assertJsonPath('step.index', 1);

        $this->postJson('/aprender/2/recomecar')->assertOk()->assertJsonPath('step.index', 0);
    }

    #[Test]
    public function uma_conta_que_acaba_todas_as_licoes_ganha_a_conquista_uma_vez(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['tutorial.done' => [1, 2, 3, 4, 5]]);

        $this->playLesson(6)
            ->assertJsonPath('completed', 6)
            ->assertJsonPath('achievement.key', 'tutorial')
            ->assertJsonPath('game.winnerTeam', 0);

        // Repetir a lição não volta a dar a conquista.
        $this->playLesson(6)->assertJsonPath('achievement', null);
        $this->assertSame(1, UserAchievement::where('user_id', $user->id)->where('achievement', 'tutorial')->count());
    }

    #[Test]
    public function quem_acabou_como_convidado_recebe_a_conquista_ao_entrar_na_conta(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['tutorial.done' => [1, 2, 3, 4, 5, 6]])
            ->get('/aprender')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('achievement.key', 'tutorial'));

        $this->assertTrue(UserAchievement::where('user_id', $user->id)->where('achievement', 'tutorial')->exists());
    }
}
