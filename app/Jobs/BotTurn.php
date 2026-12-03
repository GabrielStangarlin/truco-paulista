<?php

namespace App\Jobs;

use App\Truco\RoomService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Jogada de um bot, feita na fila com uma pequena pausa. */
class BotTurn implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $code, public int $version) {}

    public function handle(RoomService $rooms): void
    {
        $rooms->playBot($this->code, $this->version);
    }
}
