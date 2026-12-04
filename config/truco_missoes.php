<?php

/*
 * Missões diárias: todos os dias cada conta recebe algumas, sorteadas desta
 * lista. Renovam à meia-noite do fuso em config/truco_progressao.php.
 *
 * Tipos (o que conta para o progresso em cada partida terminada):
 * partidas, vitorias, vitorias_dificil, vitorias_contas, trucos_pedidos,
 * trucos_ganhos, maos_ganhas, maos_onze.
 */
return [
    'jogar_3' => ['texto' => 'Joga 3 partidas até ao fim', 'tipo' => 'partidas', 'alvo' => 3, 'xp' => 30],
    'ganhar_2' => ['texto' => 'Ganha 2 partidas', 'tipo' => 'vitorias', 'alvo' => 2, 'xp' => 40],
    'pedir_truco_5' => ['texto' => 'Pede truco 5 vezes', 'tipo' => 'trucos_pedidos', 'alvo' => 5, 'xp' => 25],
    'ganhar_truco_3' => ['texto' => 'Ganha 3 mãos com truco', 'tipo' => 'trucos_ganhos', 'alvo' => 3, 'xp' => 30],
    'maos_10' => ['texto' => 'Ganha 10 mãos', 'tipo' => 'maos_ganhas', 'alvo' => 10, 'xp' => 30],
    'mao_onze' => ['texto' => 'Ganha uma mão de onze', 'tipo' => 'maos_onze', 'alvo' => 1, 'xp' => 30],
    'ganhar_dificil' => ['texto' => 'Ganha uma partida contra bots difíceis', 'tipo' => 'vitorias_dificil', 'alvo' => 1, 'xp' => 50],
    'ganhar_contas' => ['texto' => 'Ganha uma partida contra outro jogador com conta', 'tipo' => 'vitorias_contas', 'alvo' => 1, 'xp' => 50],
];
