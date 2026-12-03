<?php

return [
    // Onde ficam as mesas ativas. Em produção use "redis"; nos testes usa-se "array".
    'store' => env('TRUCO_STORE', env('CACHE_STORE', 'database')),

    // Quanto tempo uma sala inativa fica guardada (segundos).
    'room_ttl' => (int) env('TRUCO_ROOM_TTL', 60 * 60 * 6),

    // Pausa antes de cada jogada de bot (segundos), para os humanos verem as cartas.
    'bot_delay' => (int) env('TRUCO_BOT_DELAY', 1),
];
