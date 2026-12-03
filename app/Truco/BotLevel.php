<?php

namespace App\Truco;

/** Nível dos bots de uma sala, escolhido pelo anfitrião. */
enum BotLevel: string
{
    case Facil = 'facil';
    case Medio = 'medio';
    case Dificil = 'dificil';

    public function label(): string
    {
        return match ($this) {
            self::Facil => 'Fácil',
            self::Medio => 'Médio',
            self::Dificil => 'Difícil',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
