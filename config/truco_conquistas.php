<?php

/*
 * Conquistas. Cada uma desbloqueia uma só vez por conta.
 *
 * Tipos:
 * - total: um contador da conta chega ao alvo. Contadores: partidas, vitorias,
 *   vitorias_dificil (contra bots difíceis), vitorias_contas (contra outra conta),
 *   trucos_pedidos, trucos_ganhos, maos_onze.
 * - partida: algo que aconteceu numa partida ganha. Factos: seis, doze,
 *   virada (estava 0 a 10 ou pior), ferro (ganhou a mão de ferro), limpa (12 a 0).
 * - nivel: chegar ao nível alvo.
 * - tutorial: completar todas as lições do modo tutorial (/aprender).
 */
return [
    'tutorial' => ['nome' => 'Aluno aplicado', 'descricao' => 'Completa todas as lições do tutorial.', 'icone' => '🎓', 'tipo' => 'tutorial'],
    'primeira_vitoria' => ['nome' => 'Primeira vitória', 'descricao' => 'Ganha a tua primeira partida.', 'icone' => '🥇', 'tipo' => 'total', 'contador' => 'vitorias', 'alvo' => 1],
    'dez_partidas' => ['nome' => 'Habitué', 'descricao' => 'Joga 10 partidas até ao fim.', 'icone' => '🪑', 'tipo' => 'total', 'contador' => 'partidas', 'alvo' => 10],
    'cem_partidas' => ['nome' => 'Da casa', 'descricao' => 'Joga 100 partidas até ao fim.', 'icone' => '🏠', 'tipo' => 'total', 'contador' => 'partidas', 'alvo' => 100],
    'dez_vitorias' => ['nome' => 'Dez na conta', 'descricao' => 'Ganha 10 partidas.', 'icone' => '🔟', 'tipo' => 'total', 'contador' => 'vitorias', 'alvo' => 10],
    'cem_vitorias' => ['nome' => 'Centenário', 'descricao' => 'Ganha 100 partidas.', 'icone' => '💯', 'tipo' => 'total', 'contador' => 'vitorias', 'alvo' => 100],
    'dificil' => ['nome' => 'Doma-bots', 'descricao' => 'Ganha uma partida contra bots difíceis.', 'icone' => '🤖', 'tipo' => 'total', 'contador' => 'vitorias_dificil', 'alvo' => 1],
    'dificil_dez' => ['nome' => 'Terror dos bots', 'descricao' => 'Ganha 10 partidas contra bots difíceis.', 'icone' => '🦾', 'tipo' => 'total', 'contador' => 'vitorias_dificil', 'alvo' => 10],
    'contra_contas' => ['nome' => 'Gente de verdade', 'descricao' => 'Ganha uma partida contra outro jogador com conta.', 'icone' => '🤝', 'tipo' => 'total', 'contador' => 'vitorias_contas', 'alvo' => 1],
    'contra_contas_dez' => ['nome' => 'Dono da mesa', 'descricao' => 'Ganha 10 partidas contra outros jogadores com conta.', 'icone' => '👑', 'tipo' => 'total', 'contador' => 'vitorias_contas', 'alvo' => 10],
    'trucador' => ['nome' => 'Trucador', 'descricao' => 'Pede truco 50 vezes.', 'icone' => '📣', 'tipo' => 'total', 'contador' => 'trucos_pedidos', 'alvo' => 50],
    'trucos_ganhos' => ['nome' => 'Truco é comigo', 'descricao' => 'Ganha 25 mãos com truco.', 'icone' => '💪', 'tipo' => 'total', 'contador' => 'trucos_ganhos', 'alvo' => 25],
    'maos_onze' => ['nome' => 'Sangue frio', 'descricao' => 'Ganha 10 mãos de onze.', 'icone' => '🧊', 'tipo' => 'total', 'contador' => 'maos_onze', 'alvo' => 10],
    'seis' => ['nome' => 'Seis!', 'descricao' => 'Ganha uma mão que valia seis ou mais.', 'icone' => '6️⃣', 'tipo' => 'partida', 'facto' => 'seis'],
    'doze' => ['nome' => 'Doze!', 'descricao' => 'Ganha uma mão que valia doze.', 'icone' => '🔥', 'tipo' => 'partida', 'facto' => 'doze'],
    'virada' => ['nome' => 'Virada', 'descricao' => 'Ganha uma partida em que estavas a perder 0 a 10 ou pior.', 'icone' => '🔄', 'tipo' => 'partida', 'facto' => 'virada'],
    'ferro' => ['nome' => 'Mão de ferro', 'descricao' => 'Ganha uma mão de ferro (11 a 11).', 'icone' => '⚔️', 'tipo' => 'partida', 'facto' => 'ferro'],
    'limpa' => ['nome' => 'Pneu', 'descricao' => 'Ganha uma partida por 12 a 0.', 'icone' => '🛞', 'tipo' => 'partida', 'facto' => 'limpa'],
    'nivel_dez' => ['nome' => 'Nível 10', 'descricao' => 'Chega ao nível 10.', 'icone' => '⭐', 'tipo' => 'nivel', 'alvo' => 10],
    'nivel_vinte' => ['nome' => 'Nível 20', 'descricao' => 'Chega ao nível 20.', 'icone' => '🌟', 'tipo' => 'nivel', 'alvo' => 20],
];
