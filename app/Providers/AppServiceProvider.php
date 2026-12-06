<?php

namespace App\Providers;

use App\Push\PushSender;
use App\Push\WebPushSender;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Envio das notificações push (nos testes é trocado por um falso).
        $this->app->bind(PushSender::class, WebPushSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Atrás do proxy do Coolify (HTTPS), os links gerados têm de sair em https.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();
        $this->configurePasswordResetMail();
    }

    /**
     * Limites de pedidos por jogador (id da sessão) e por IP. Chegam para jogar
     * à vontade, mas travam scripts que martelam o servidor.
     */
    private function configureRateLimiting(): void
    {
        $player = fn (Request $request) => ($request->session()->get('player_id') ?? 'anon').'|'.$request->ip();

        // Criar salas: evita encher o cache com salas vazias.
        RateLimiter::for('salas', fn (Request $request) => [
            Limit::perMinute(10)->by('salas:'.$player($request)),
            Limit::perHour(60)->by('salas-ip:'.$request->ip()),
        ]);

        // Entrar e sair da fila automática.
        RateLimiter::for('fila', fn (Request $request) => Limit::perMinute(20)->by('fila:'.$player($request)));

        // Entrar, trocar de lugar, sair, voltar, começar e mudar opções.
        RateLimiter::for('mesa', fn (Request $request) => Limit::perMinute(40)->by('mesa:'.$player($request)));

        // Pedidos de estado (a mesa atualiza sozinha; sem WebSocket é a cada 2 s).
        RateLimiter::for('estado', fn (Request $request) => Limit::perMinute(150)->by('estado:'.$player($request)));

        // Jogadas: um humano não faz mais de uma por segundo.
        RateLimiter::for('jogadas', fn (Request $request) => Limit::perMinute(60)->by('jogadas:'.$player($request)));

        // Tutorial: explicações e jogadas guiadas (os bots avançam sozinhos a cada segundo).
        RateLimiter::for('tutorial', fn (Request $request) => Limit::perMinute(120)->by('tutorial:'.$player($request)));

        // Conversa da mesa (o anti-spam fino está no ChatService).
        RateLimiter::for('conversa', fn (Request $request) => Limit::perMinute(30)->by('conversa:'.$player($request)));

        // Ligar/desligar notificações push (o browser só o faz quando o jogador carrega no botão).
        RateLimiter::for('push', fn (Request $request) => Limit::perMinute(10)->by('push:'.$player($request)));

        // Contas: criar, entrar e pedir/redefinir a palavra-passe.
        RateLimiter::for('contas', fn (Request $request) => Limit::perMinute(10)->by('contas:'.$request->ip()));
        RateLimiter::for('recuperar', fn (Request $request) => [
            Limit::perMinute(3)->by('recuperar:'.$request->ip()),
            Limit::perHour(20)->by('recuperar-h:'.$request->ip()),
        ]);
    }

    /** Email de recuperação da palavra-passe, em português. */
    private function configurePasswordResetMail(): void
    {
        ResetPassword::toMailUsing(function (object $user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
            $minutes = config('auth.passwords.users.expire');

            return (new MailMessage)
                ->subject('Recuperar a palavra-passe do Truco Paulista')
                ->greeting("Olá, {$user->name}!")
                ->line('Recebemos um pedido para redefinir a palavra-passe da tua conta.')
                ->action('Escolher nova palavra-passe', $url)
                ->line("Este link expira em {$minutes} minutos.")
                ->line('Se não foste tu, ignora este email: a palavra-passe continua igual.')
                ->salutation('Até à próxima mesa!');
        });
    }
}
