<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Aviso "encontrámos partida" para uma pessoa da fila. Vai pelo canal
 * público fila.{código}, com um código secreto que só essa pessoa conhece
 * (os convidados não têm conta para um canal privado). Leva só o código
 * da sala.
 */
class MatchFound implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(private string $token, private string $room) {}

    public function broadcastOn(): Channel
    {
        return new Channel('fila.'.$this->token);
    }

    public function broadcastAs(): string
    {
        return 'fila.encontrada';
    }

    public function broadcastWith(): array
    {
        return ['room' => $this->room];
    }
}
