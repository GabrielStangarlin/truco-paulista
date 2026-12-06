<?php

namespace App\Push;

use App\Models\PushSubscription;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Envio real (Web Push com chaves VAPID). O conteúdo vai cifrado para o
 * aparelho: nem o serviço da Google/Apple/Mozilla o consegue ler.
 */
class WebPushSender implements PushSender
{
    private ?WebPush $webPush = null;

    private function client(): WebPush
    {
        $factory = new HttpFactory;

        return $this->webPush ??= new WebPush(
            ['VAPID' => [
                'subject' => config('truco.push.subject'),
                'publicKey' => config('truco.push.public_key'),
                'privateKey' => config('truco.push.private_key'),
            ]],
            [],
            new Client(['timeout' => 10, 'connect_timeout' => 5]),
            $factory,
            $factory,
            null,
            // Avisos da biblioteca (ex.: falta a extensão GMP) vão para o log, não rebentam o envio.
            Log::driver(),
        );
    }

    public function send(PushSubscription $subscription, string $payload, array $options = []): bool
    {
        $report = $this->client()->sendOneNotification(
            Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]),
            $payload,
            $options,
        );

        if ($report->isSuccess()) {
            return true;
        }
        if ($report->isSubscriptionExpired()) {
            return false;
        }

        Log::warning('Notificação push falhou', ['host' => parse_url($subscription->endpoint, PHP_URL_HOST), 'motivo' => $report->getReason()]);

        return true;
    }
}
