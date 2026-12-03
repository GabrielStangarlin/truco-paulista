<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico de partidas terminadas. */
class TrucoMatch extends Model
{
    protected $fillable = ['room_code', 'players', 'score_team_a', 'score_team_b', 'winner_team', 'hands_played'];

    protected function casts(): array
    {
        return ['players' => 'array'];
    }
}
