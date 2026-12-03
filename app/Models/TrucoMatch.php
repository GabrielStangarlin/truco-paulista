<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Histórico de partidas terminadas. */
class TrucoMatch extends Model
{
    protected $fillable = ['room_code', 'players', 'score_team_a', 'score_team_b', 'winner_team', 'hands_played', 'bot_level'];

    protected function casts(): array
    {
        return ['players' => 'array'];
    }

    public function seats(): HasMany
    {
        return $this->hasMany(MatchPlayer::class)->orderBy('seat');
    }
}
