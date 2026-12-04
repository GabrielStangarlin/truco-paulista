<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Conquista desbloqueada por uma conta (uma só vez cada). */
class UserAchievement extends Model
{
    protected $fillable = ['user_id', 'achievement', 'truco_match_id'];
}
