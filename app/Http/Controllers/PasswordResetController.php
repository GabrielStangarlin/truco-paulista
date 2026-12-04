<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recuperar a palavra-passe: pede-se um link por email e escolhe-se uma nova.
 * Usa o mecanismo do Laravel (tabela password_reset_tokens, link válido 60 min).
 */
class PasswordResetController extends Controller
{
    public function showRequest(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    /**
     * Envia o link. A resposta é sempre a mesma, exista ou não a conta,
     * para não revelar que emails estão registados.
     */
    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $status = Password::sendResetLink(['email' => Str::lower($data['email'])]);

        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([
                'email' => 'Já pedimos um link há pouco. Espera um minuto antes de pedir outro.',
            ]);
        }

        return back()->with('success', 'Se existir uma conta com esse email, vais receber um link para escolher uma nova palavra-passe.');
    }

    public function showReset(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            [...$data, 'email' => Str::lower($data['email'])],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60), // termina sessões "lembradas" noutros browsers
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'O link é inválido ou já expirou. Pede um novo.',
            ]);
        }

        return redirect()->route('login')->with('success', 'Palavra-passe alterada. Já podes entrar.');
    }
}
