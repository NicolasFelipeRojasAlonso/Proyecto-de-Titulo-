<?php

namespace Tests\Unit;

use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReglasReembolsoTest extends TestCase
{
    #[Test]
    public function carencia_bloquea_menos_de_seis_meses(): void
    {
        $ingreso = Carbon::today()->subMonths(3);
        $this->assertFalse(ReglasReembolso::cumpleCarencia($ingreso));
    }

    #[Test]
    public function carencia_permite_seis_meses_o_mas(): void
    {
        $ingreso = Carbon::today()->subMonths(6);
        $this->assertTrue(ReglasReembolso::cumpleCarencia($ingreso));
    }

    #[Test]
    public function plazo_bloquea_prestacion_antigua(): void
    {
        $fecha = Carbon::today()->subDays(31);
        $this->assertFalse(ReglasReembolso::dentroDePlazo($fecha));
    }

    #[Test]
    public function plazo_permite_dentro_de_treinta_dias(): void
    {
        $fecha = Carbon::today()->subDays(10);
        $this->assertTrue(ReglasReembolso::dentroDePlazo($fecha));
    }

    #[Test]
    public function cupo_limita_monto_al_saldo(): void
    {
        $this->assertSame(20_000, ReglasReembolso::montoReembolsable(30_000, 20_000));
        $this->assertSame(0, ReglasReembolso::montoReembolsable(10_000, 0));
    }

    #[Test]
    public function documentos_medicamentos(): void
    {
        $docs = ReglasReembolso::documentosRequeridos('medicamentos');
        $this->assertContains('Receta médica', $docs);
        $this->assertContains('Boleta', $docs);
    }
}