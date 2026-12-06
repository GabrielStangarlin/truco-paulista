<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notificações push: um registo por aparelho/browser que aceitou receber avisos.
        // Ligado ao id de jogador da sessão (convidados também) e, se houver, à conta.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('player_id', 64)->index();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            // O endereço pode ser muito comprido; o hash serve para o índice único.
            $table->char('endpoint_hash', 64)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 16)->default('aes128gcm');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
