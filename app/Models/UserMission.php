<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Missão diária de uma conta, com o progresso do dia. */
class UserMission extends Model
{
    protected $fillable = ['user_id', 'day', 'mission', 'progress', 'target', 'xp', 'completed_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    /** Texto da missão (vem da configuração; missões retiradas da lista ficam com um texto genérico). */
    public function text(): string
    {
        return config("truco_missoes.{$this->mission}.texto", 'Missão');
    }
}
