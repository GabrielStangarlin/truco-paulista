<?php

namespace App\Truco;

use Random\Randomizer;

/**
 * Estilo de jogo de um bot. O nível (fácil, médio, difícil) diz o quanto o
 * bot sabe jogar; o estilo diz como gosta de jogar: quanto blefa, quanto
 * arrisca a pedir truco, se corre fácil ou paga para ver.
 *
 * Os estilos só mexem em limiares e probabilidades. As regras de segurança
 * de cada nível (não correr quando correr dá a partida, não blefar quando
 * perder dá a partida) valem para todos.
 *
 * Limiares: um valor positivo exige mais confiança (mais cauteloso), um
 * negativo exige menos (mais atrevido).
 */
enum BotStyle: string
{
    case Equilibrado = 'equilibrado';
    case Blefador = 'blefador';
    case Conservador = 'conservador';
    case Analista = 'analista';
    case Destemido = 'destemido';
    case Imprevisivel = 'imprevisivel';

    public function label(): string
    {
        return match ($this) {
            self::Equilibrado => 'Equilibrado',
            self::Blefador => 'Blefador',
            self::Conservador => 'Conservador',
            self::Analista => 'Analista',
            self::Destemido => 'Destemido',
            self::Imprevisivel => 'Imprevisível',
        };
    }

    /** Uma frase curta a explicar o estilo (não aparece na mesa: os jogadores descobrem-no a jogar). */
    public function hint(): string
    {
        return match ($this) {
            self::Equilibrado => 'Joga certinho, sem manias.',
            self::Blefador => 'Pede truco com qualquer coisa. Pode ser blefe!',
            self::Conservador => 'Só pede com jogo bom e corre fácil.',
            self::Analista => 'Faz contas, quase não blefa e guarda o jogo.',
            self::Destemido => 'Não corre de nada e aumenta sempre que pode.',
            self::Imprevisivel => 'Joga no palpite: nunca se sabe o que vem.',
        };
    }

    /**
     * Quanto multiplica as hipóteses de blefe (pedir truco sem jogo).
     */
    public function bluff(): float
    {
        return match ($this) {
            self::Equilibrado => 1.0,
            self::Blefador => 3.0,
            self::Conservador => 0.2,
            self::Analista => 0.5,
            self::Destemido => 1.4,
            self::Imprevisivel => 2.0,
        };
    }

    /** Ajuste à confiança precisa para pedir truco com jogo. */
    public function trucoShift(): float
    {
        return match ($this) {
            self::Equilibrado, self::Analista => 0.0,
            self::Blefador => -0.08,
            self::Conservador => 0.08,
            self::Destemido => -0.04,
            self::Imprevisivel => -0.02,
        };
    }

    /** Ajuste à confiança precisa para aceitar um pedido (negativo = paga para ver). */
    public function acceptShift(): float
    {
        return match ($this) {
            self::Equilibrado, self::Analista, self::Imprevisivel => 0.0,
            self::Blefador => -0.03,
            self::Conservador => 0.05,
            self::Destemido => -0.09,
        };
    }

    /** Ajuste à confiança precisa para aumentar (seis, nove, doze). */
    public function raiseShift(): float
    {
        return match ($this) {
            self::Equilibrado, self::Analista, self::Imprevisivel => 0.0,
            self::Blefador => -0.05,
            self::Conservador => 0.08,
            self::Destemido => -0.08,
        };
    }

    /** Ajuste à força precisa para jogar a mão de onze. */
    public function elevenShift(): float
    {
        return match ($this) {
            self::Equilibrado, self::Analista, self::Imprevisivel => 0.0,
            self::Blefador => -0.03,
            self::Conservador => 0.06,
            self::Destemido => -0.06,
        };
    }

    /**
     * Probabilidade (%) de esconder uma mão muito forte na primeira vaza,
     * para os adversários pedirem truco e caírem na armadilha.
     */
    public function sandbag(): int
    {
        return match ($this) {
            self::Equilibrado => 30,
            self::Blefador => 10,
            self::Conservador => 20,
            self::Analista => 55,
            self::Destemido => 5,
            self::Imprevisivel => 35,
        };
    }

    /** Quanto multiplica as jogadas distraídas do nível fácil (carta ao calhas). */
    public function careless(): float
    {
        return match ($this) {
            self::Analista => 0.4,
            self::Imprevisivel => 1.5,
            default => 1.0,
        };
    }

    /**
     * Variação ao calhas nos limiares de cada decisão: o imprevisível ora é
     * cauteloso, ora atrevido.
     */
    public function jitter(Randomizer $random): float
    {
        if ($this !== self::Imprevisivel) {
            return 0.0;
        }

        return ($random->getInt(0, 240) - 120) / 1000;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
