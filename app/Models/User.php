<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Valores iguais aos da base de dados, para contas acabadas de criar. */
    protected $attributes = ['rating' => 1000, 'rating_peak' => 1000, 'rated_matches' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Partidas em que esta conta se sentou. */
    public function matchSeats(): HasMany
    {
        return $this->hasMany(MatchPlayer::class);
    }

    /** Id de jogador usado nas mesas: o mesmo em qualquer browser onde a conta entre. */
    public function playerId(): string
    {
        return 'u:'.$this->id;
    }
}
