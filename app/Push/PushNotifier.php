<?php

namespace App\Push;

use App\Jobs\SendPushNotification;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\Cache;

/**
 * Notificações push do jogo ("é a tua vez", "encontrámos partida"...).
 * Só funciona com as chaves VAPID configuradas; sem elas não faz nada.
 * As mensagens nunca levam cartas: só o aviso e o link da mesa.
 */
class PushNotifier
{
    public static function enabled(): bool
    {
        return filled(config('truco.push.public_key')) && filled(config('truco.push.private_key'));
    }

    /**
     * Agenda uma notificação para os aparelhos de um jogador. Com $throttle,
     * o mesmo tipo de aviso não se repete durante $seconds segundos.
     *
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     */
    public function notify(string $playerId, array $message, ?string $throttle = null, int $seconds = 30, int $ttl = 60): void
    {
        if (! self::enabled() || str_starts_with($playerId, 'bot-')) {
            return;
        }

        if ($throttle !== null) {
            $key = 'truco:push:'.$throttle.':'.$playerId;
            if (! Cache::store(config('truco.store'))->add($key, 1, $seconds)) {
                return;
            }
        }

        // Quem nunca ligou as notificações não gera trabalho na fila.
        if (! PushSubscription::where('player_id', $playerId)->exists()) {
            return;
        }

        SendPushNotification::dispatch($playerId, $message, $ttl);
    }

    /**
     * Dos jogadores indicados, os que têm notificações ligadas.
     *
     * @param  array<int, string>  $playerIds
     * @return array<int, string>
     */
    public function subscribed(array $playerIds): array
    {
        if ($playerIds === [] || ! self::enabled()) {
            return [];
        }

        return PushSubscription::whereIn('player_id', $playerIds)->distinct()->pluck('player_id')->all();
    }
}
