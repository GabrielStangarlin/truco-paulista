# Truco Paulista

- Regras do jogo só no servidor (`app/Truco`). O cliente apenas mostra a vista devolvida por `RoomService::view()`.
- Qualquer mudança de regra precisa de teste em `tests/Unit/Truco/TrucoGameTest.php`.
- Nunca enviar cartas de outros jogadores no evento de broadcast nem na vista.
- Comentários e textos da interface em português.
- Antes de enviar: `vendor/bin/pint` e `php artisan test`.
