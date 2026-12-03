<?php

namespace Tests\Feature;

use App\Models\User;
use App\Truco\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function criar_conta_inicia_sessao(): void
    {
        $this->post('/criar-conta', [
            'name' => 'Gabriel',
            'email' => 'gabriel@exemplo.test',
            'password' => 'segredo123',
            'password_confirmation' => 'segredo123',
        ])->assertRedirect('/');

        $user = User::firstWhere('email', 'gabriel@exemplo.test');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1000, $user->fresh()->rating);
    }

    #[Test]
    public function nome_de_jogador_repetido_e_recusado(): void
    {
        User::factory()->create(['name' => 'Gabriel']);

        $this->post('/criar-conta', [
            'name' => 'Gabriel',
            'email' => 'outro@exemplo.test',
            'password' => 'segredo123',
            'password_confirmation' => 'segredo123',
        ])->assertSessionHasErrors('name');

        $this->assertGuest();
    }

    #[Test]
    public function entrar_e_sair_da_conta(): void
    {
        $user = User::factory()->create(['email' => 'maria@exemplo.test', 'password' => 'segredo123']);

        $this->post('/entrar', ['email' => 'maria@exemplo.test', 'password' => 'errada'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/entrar', ['email' => 'maria@exemplo.test', 'password' => 'segredo123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/sair')->assertRedirect('/');
        $this->assertGuest();
    }

    #[Test]
    public function muitas_tentativas_erradas_ficam_travadas(): void
    {
        User::factory()->create(['email' => 'maria@exemplo.test', 'password' => 'segredo123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/entrar', ['email' => 'maria@exemplo.test', 'password' => 'errada']);
        }

        $this->post('/entrar', ['email' => 'maria@exemplo.test', 'password' => 'segredo123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function com_conta_a_sala_usa_o_nome_e_o_id_da_conta(): void
    {
        $user = User::factory()->create(['name' => 'Gabriel']);

        $response = $this->actingAs($user)->post('/salas', ['name' => 'Outro nome']);
        $code = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));

        $room = app(RoomService::class)->find($code);
        $this->assertSame('u:'.$user->id, $room['seats'][0]['id']);
        $this->assertSame('Gabriel', $room['seats'][0]['name']);

        $this->actingAs($user)->get("/s/{$code}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('initialState.mySeat', 0)
                ->where('initialState.seats.0.userId', $user->id)
                ->where('auth.user.name', 'Gabriel'));
    }

    #[Test]
    public function convidados_continuam_a_jogar_sem_conta(): void
    {
        $this->withSession(['player_id' => 'convidado'])
            ->post('/salas', ['name' => 'Ze'])
            ->assertRedirect();

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user', null));
    }

    #[Test]
    public function quem_ja_tem_sessao_nao_ve_o_formulario_de_entrar(): void
    {
        $this->actingAs(User::factory()->create())->get('/entrar')->assertRedirect();
    }
}
