<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('truco_matches', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 12)->index();
            $table->json('players');
            $table->unsignedTinyInteger('score_team_a');
            $table->unsignedTinyInteger('score_team_b');
            $table->unsignedTinyInteger('winner_team');
            $table->unsignedSmallInteger('hands_played');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('truco_matches');
    }
};
