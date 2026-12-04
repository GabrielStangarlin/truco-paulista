<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Um ganho de XP: de onde veio (partida, missão) e quanto valeu. */
class XpEvent extends Model
{
    protected $fillable = ['user_id', 'truco_match_id', 'source', 'reference', 'amount', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
