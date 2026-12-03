<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pontuação do ranking (ELO) guardada na conta, para a tabela abrir depressa.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('rating')->default(1000)->index();
            $table->unsignedSmallInteger('rating_peak')->default(1000);
            $table->unsignedInteger('rated_matches')->default(0);
        });

        Schema::table('truco_matches', function (Blueprint $table) {
            $table->string('bot_level', 10)->nullable();
        });

        // Um registo por lugar em cada partida: dá o histórico e as estatísticas de cada conta.
        Schema::create('match_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('truco_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('seat');
            $table->unsignedTinyInteger('team');
            $table->string('name', 40);
            $table->boolean('is_bot')->default(false);
            $table->boolean('won');
            $table->boolean('rated')->default(false);
            $table->unsignedSmallInteger('trucos_called')->default(0);
            $table->unsignedSmallInteger('rating_before')->nullable();
            $table->unsignedSmallInteger('rating_after')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_players');

        Schema::table('truco_matches', function (Blueprint $table) {
            $table->dropColumn('bot_level');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['rating']);
            $table->dropColumn(['rating', 'rating_peak', 'rated_matches']);
        });
    }
};
