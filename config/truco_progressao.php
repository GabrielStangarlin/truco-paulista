<?php

/*
 * Regras de XP e níveis. Os valores estão aqui para serem fáceis de afinar.
 * Só contas ganham progressão; convidados e bots não.
 */
return [
    // Fuso que define o "dia" (primeira vitória do dia, limite contra bots e missões diárias).
    'timezone' => env('TRUCO_PROGRESSAO_FUSO', 'Europe/Lisbon'),

    'xp' => [
        // Por jogar a partida até ao fim (proporcional às mãos em que estava na mesa).
        'jogar' => 20,
        // Bónus por ganhar. Quem saiu da mesa e deixou o bot a jogar não o recebe.
        'vitoria' => 30,
        // Por cada mão com truco (ou seis, nove, doze) ganha pela equipa.
        'truco_ganho' => 5,
        // Primeira vitória do dia.
        'primeira_vitoria_dia' => 10,
    ],

    // Partidas sem outra conta na mesa ("contra só bots").
    'bots' => [
        // Depois de tantas partidas no dia, o XP dessas partidas passa a metade.
        'partidas_dia' => 10,
        'depois_do_limite' => 0.5,
        // Bots fáceis valem menos.
        'facil' => 0.75,
    ],

    // XP para passar do nível N ao N+1 = passo × N (nível 10 ≈ 4 500 XP).
    'passo_nivel' => 100,

    // Título a partir de cada nível.
    'titulos' => [
        1 => 'Patinho',
        5 => 'Mão de Onze',
        10 => 'Pica-fumo',
        15 => 'Espadilha',
        20 => 'Copas',
        25 => 'Zap',
        30 => 'Rei do Truco',
    ],

    // Quantas missões por dia e quantos dias se guardam as antigas.
    'missoes_por_dia' => 3,
    'missoes_guardar_dias' => 7,
];
