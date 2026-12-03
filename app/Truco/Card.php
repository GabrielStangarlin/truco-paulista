<?php

namespace App\Truco;

use InvalidArgumentException;

/**
 * Uma carta do baralho de truco (40 cartas, sem 8, 9 e 10).
 *
 * Código da carta: rank + naipe, por exemplo "Ae" (Ás de espadas) ou "4p" (Zap quando a vira é 3).
 */
final class Card
{
    /** Ordem de força das cartas comuns, da mais fraca para a mais forte. */
    public const RANKS = ['4', '5', '6', '7', 'Q', 'J', 'K', 'A', '2', '3'];

    /** Ordem de força dos naipes das manilhas: ouros < espadas < copas < paus (zap). */
    public const SUITS = ['o', 'e', 'c', 'p'];

    public const SUIT_NAMES = ['o' => 'ouros', 'e' => 'espadas', 'c' => 'copas', 'p' => 'paus'];

    private function __construct(public readonly string $rank, public readonly string $suit) {}

    public static function fromCode(string $code): self
    {
        $rank = substr($code, 0, -1);
        $suit = substr($code, -1);

        if (! in_array($rank, self::RANKS, true) || ! in_array($suit, self::SUITS, true)) {
            throw new InvalidArgumentException("Carta inválida: {$code}");
        }

        return new self($rank, $suit);
    }

    public function code(): string
    {
        return $this->rank.$this->suit;
    }

    /** A manilha é a carta seguinte à vira (depois do 3 volta ao 4). */
    public static function manilhaFor(string $viraCode): string
    {
        $vira = self::fromCode($viraCode);
        $index = array_search($vira->rank, self::RANKS, true);

        return self::RANKS[($index + 1) % count(self::RANKS)];
    }

    /**
     * Força da carta nesta mão. Cartas comuns valem 0 a 9; manilhas valem 100 a 103,
     * por isso só as manilhas são desempatadas pelo naipe.
     */
    public function strength(string $manilhaRank): int
    {
        if ($this->rank === $manilhaRank) {
            return 100 + array_search($this->suit, self::SUITS, true);
        }

        return array_search($this->rank, self::RANKS, true);
    }

    /** @return list<string> */
    public static function fullDeck(): array
    {
        $deck = [];
        foreach (self::SUITS as $suit) {
            foreach (self::RANKS as $rank) {
                $deck[] = $rank.$suit;
            }
        }

        return $deck;
    }
}
