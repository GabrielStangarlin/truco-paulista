<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Mensagem ou reação da conversa da mesa, enviada a todos em tempo real.
 * Leva só o texto, o nome e o lugar de quem falou: nunca cartas.
 */
class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $code, public array $message) {}

    public function broadcastOn(): Channel
    {
        return new Channel('room.'.$this->code);
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return ['message' => $this->message];
    }
}
