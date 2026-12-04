<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // XP e nível guardados na conta, para a barra do topo abrir sem contas.
        // "progress" guarda os totais usados pelas conquistas e os contadores do dia.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedSmallInteger('level')->default(1);
            $table->json('progress')->nullable();
        });

        // Factos de cada lugar na partida (mãos ganhas, trucos ganhos, virada...) e XP ganho.
        Schema::table('match_players', function (Blueprint $table) {
            $table->json('stats')->nullable();
            $table->unsignedSmallInteger('xp')->nullable();
        });

        // De onde veio cada XP. A referência única impede dar XP duas vezes pela mesma coisa
        // e permite recalcular os níveis se as regras mudarem.
        Schema::create('xp_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('truco_match_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);
            $table->string('reference', 80);
            $table->unsignedSmallInteger('amount');
            $table->json('details')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'reference']);
        });

        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('achievement', 40);
            $table->foreignId('truco_match_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'achievement']);
        });

        Schema::create('user_missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('mission', 40);
            $table->unsignedSmallInteger('progress')->default(0);
            $table->unsignedSmallInteger('target');
            $table->unsignedSmallInteger('xp');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'day', 'mission']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_missions');
        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('xp_events');

        Schema::table('match_players', function (Blueprint $table) {
            $table->dropColumn(['stats', 'xp']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['xp', 'level', 'progress']);
        });
    }
};
