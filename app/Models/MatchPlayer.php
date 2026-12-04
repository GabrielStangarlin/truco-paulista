<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um lugar numa partida terminada: quem jogou, se ganhou e quanto mudou no ranking. */
class MatchPlayer extends Model
{
    protected $fillable = [
        'truco_match_id', 'user_id', 'seat', 'team', 'name', 'is_bot', 'won', 'rated',
        'trucos_called', 'rating_before', 'rating_after', 'stats', 'xp',
    ];

    protected function casts(): array
    {
        return ['is_bot' => 'boolean', 'won' => 'boolean', 'rated' => 'boolean', 'stats' => 'array'];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(TrucoMatch::class, 'truco_match_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Pontos de ranking ganhos (ou perdidos) nesta partida. */
    public function ratingChange(): ?int
    {
        return $this->rated ? $this->rating_after - $this->rating_before : null;
    }
}
