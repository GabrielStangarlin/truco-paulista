<?php

namespace Tests\Support;

use Random\Engine;

/** Motor de sorte que dá sempre o valor mais baixo: todas as probabilidades acertam. */
final class SempreSim implements Engine
{
    public function generate(): string
    {
        return "\0\0\0\0\0\0\0\0";
    }
}
