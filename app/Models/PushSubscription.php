<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Um aparelho/browser que aceitou receber notificações push. */
class PushSubscription extends Model
{
    protected $fillable = ['player_id', 'user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding'];

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}
