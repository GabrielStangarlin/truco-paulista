<?php

namespace App\Push;

use App\Models\PushSubscription;

/** Envia uma notificação a um aparelho. Nos testes é trocado por um falso. */
interface PushSender
{
    /**
     * @param  array{TTL?: int, urgency?: string, topic?: string}  $options
     * @return bool false se o aparelho já não existe (subscrição expirada ou cancelada)
     */
    public function send(PushSubscription $subscription, string $payload, array $options = []): bool;
}
