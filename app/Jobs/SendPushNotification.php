<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Push\PushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia uma notificação a todos os aparelhos de um jogador. Corre na fila,
 * para a jogada não ficar à espera dos serviços de push.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     */
    public function __construct(
        public string $playerId,
        public array $message,
        public int $ttl = 60,
    ) {}

    public function handle(PushSender $sender): void
    {
        $payload = json_encode($this->message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        PushSubscription::where('player_id', $this->playerId)->each(function (PushSubscription $subscription) use ($sender, $payload) {
            $alive = rescue(
                fn () => $sender->send($subscription, $payload, ['TTL' => $this->ttl, 'urgency' => 'high']),
                true,
            );
            // O aparelho cancelou ou a subscrição expirou: deixa de receber.
            if ($alive === false) {
                $subscription->delete();
            }
        });
    }
}
