<?php

namespace Tests\Unit\Progression;

use App\Progression\ProgressionService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LevelTest extends TestCase
{
    #[Test]
    public function o_xp_de_cada_nivel_cresce_100_por_nivel(): void
    {
        $this->assertSame(0, ProgressionService::xpForLevel(1));
        $this->assertSame(100, ProgressionService::xpForLevel(2));
        $this->assertSame(300, ProgressionService::xpForLevel(3));
        $this->assertSame(4500, ProgressionService::xpForLevel(10));
    }

    #[Test]
    public function o_nivel_sobe_quando_se_chega_ao_xp_necessario(): void
    {
        $this->assertSame(1, ProgressionService::levelFor(0));
        $this->assertSame(1, ProgressionService::levelFor(99));
        $this->assertSame(2, ProgressionService::levelFor(100));
        $this->assertSame(9, ProgressionService::levelFor(4499));
        $this->assertSame(10, ProgressionService::levelFor(4500));
    }

    #[Test]
    public function o_titulo_muda_a_cada_5_niveis(): void
    {
        $this->assertSame('Patinho', ProgressionService::title(1));
        $this->assertSame('Patinho', ProgressionService::title(4));
        $this->assertSame('Mão de Onze', ProgressionService::title(5));
        $this->assertSame('Rei do Truco', ProgressionService::title(40));
    }

    #[Test]
    public function o_resumo_diz_quanto_falta_para_o_proximo_nivel(): void
    {
        $info = ProgressionService::levelInfo(150);

        $this->assertSame(2, $info['level']);
        $this->assertSame(50, $info['current']);
        $this->assertSame(200, $info['needed']);
        $this->assertSame(25, $info['percent']);
    }
}
