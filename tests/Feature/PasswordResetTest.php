<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Recuperar a palavra-passe por email.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function as_paginas_abrem(): void
    {
        $this->get('/recuperar-palavra-passe')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/ForgotPassword'));

        $this->get('/redefinir-palavra-passe/abc?email=gabriel@exemplo.test')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/ResetPassword')
                ->where('token', 'abc')
                ->where('email', 'gabriel@exemplo.test'));
    }

    #[Test]
    public function pedir_o_link_envia_email_em_portugues(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'gabriel@exemplo.test']);

        $this->post('/recuperar-palavra-passe', ['email' => 'Gabriel@Exemplo.test'])
            ->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);
            $this->assertSame('Recuperar a palavra-passe do Truco Paulista', $mail->subject);
            $this->assertStringContainsString('/redefinir-palavra-passe/', $mail->actionUrl);

            return true;
        });
    }

    #[Test]
    public function email_desconhecido_tem_a_mesma_resposta(): void
    {
        Notification::fake();

        $this->post('/recuperar-palavra-passe', ['email' => 'ninguem@exemplo.test'])
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    #[Test]
    public function com_o_link_escolhe_nova_palavra_passe_e_entra(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'gabriel@exemplo.test']);
        $this->post('/recuperar-palavra-passe', ['email' => 'gabriel@exemplo.test']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->post('/redefinir-palavra-passe', [
            'token' => $token,
            'email' => 'gabriel@exemplo.test',
            'password' => 'novasenha123',
            'password_confirmation' => 'novasenha123',
        ])->assertRedirect('/entrar')->assertSessionHas('success');

        $this->assertTrue(Hash::check('novasenha123', $user->fresh()->password));

        // O mesmo link não serve duas vezes.
        $this->post('/redefinir-palavra-passe', [
            'token' => $token,
            'email' => 'gabriel@exemplo.test',
            'password' => 'outrasenha123',
            'password_confirmation' => 'outrasenha123',
        ])->assertSessionHasErrors('email');
    }

    #[Test]
    public function token_errado_e_recusado(): void
    {
        $user = User::factory()->create(['email' => 'gabriel@exemplo.test']);
        $old = $user->password;

        $this->post('/redefinir-palavra-passe', [
            'token' => 'inventado',
            'email' => 'gabriel@exemplo.test',
            'password' => 'novasenha123',
            'password_confirmation' => 'novasenha123',
        ])->assertSessionHasErrors('email');

        $this->assertSame($old, $user->fresh()->password);
    }

    #[Test]
    public function pedidos_seguidos_sao_travados(): void
    {
        Notification::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->post('/recuperar-palavra-passe', ['email' => "a{$i}@exemplo.test"])->assertSessionHas('success');
        }

        $this->from('/recuperar-palavra-passe')
            ->post('/recuperar-palavra-passe', ['email' => 'mais@exemplo.test'])
            ->assertRedirect('/recuperar-palavra-passe')
            ->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Demasiados pedidos'));
    }
}
