<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Aviso em tempo real de que a mesa mudou. Leva só o número da versão:
 * cada jogador vai buscar a sua própria vista, assim as cartas nunca
 * passam por um canal público.
 */
class RoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $code, public int $version) {}

    public function broadcastOn(): Channel
    {
        return new Channel('room.'.$this->code);
    }

    public function broadcastAs(): string
    {
        return 'room.updated';
    }
}
