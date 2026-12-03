<?php

return [
    // Onde ficam as mesas ativas. Em produção use "redis"; nos testes usa-se "array".
    'store' => env('TRUCO_STORE', env('CACHE_STORE', 'database')),

    // Quanto tempo uma sala inativa fica guardada (segundos).
    'room_ttl' => (int) env('TRUCO_ROOM_TTL', 60 * 60 * 6),

    // Pausa antes de cada jogada de bot (segundos), para os humanos verem as cartas.
    'bot_delay' => (int) env('TRUCO_BOT_DELAY', 1),

    // Pausa do bot depois de fechar uma vaza (segundos), para se ver quem ganhou.
    'round_pause' => (int) env('TRUCO_ROUND_PAUSE', 3),

    // Ao fim de quantos segundos sem abrir a mesa um jogador fica ausente e um bot joga por ele.
    'away_after' => (int) env('TRUCO_AWAY_AFTER', 60),

    // Os bots dizem frases pré-definidas (config/truco_falas.php) no balão da mesa.
    'bot_talk' => (bool) env('TRUCO_BOT_TALK', true),

    // Pausa mínima entre falas de bots na mesma sala (segundos). O fim da partida fala sempre.
    'bot_talk_cooldown' => (int) env('TRUCO_BOT_TALK_COOLDOWN', 6),
];
