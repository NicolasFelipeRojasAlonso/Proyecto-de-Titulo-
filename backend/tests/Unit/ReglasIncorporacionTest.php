<?php

namespace Tests\Unit;

use App\Services\Incorporacion\ReglasIncorporacion;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReglasIncorporacionTest extends TestCase
{
    #[Test]
    public function calidades_validas_son_planta_y_contrata(): void
    {
        $this->assertSame(['planta', 'contrata'], ReglasIncorporacion::calidadesValidas());
    }

    #[Test]
    public function periodo_ordinario_enero_junio(): void
    {
        $this->assertFalse(ReglasIncorporacion::fueraPeriodoOrdinario(Carbon::parse('2026-03-01')));
        $this->assertTrue(ReglasIncorporacion::fueraPeriodoOrdinario(Carbon::parse('2026-08-01')));
    }

    #[Test]
    public function advertencia_periodo_cuando_no_bloqueante(): void
    {
        Carbon::setTestNow('2026-09-01');
        $mensaje = ReglasIncorporacion::advertenciaPeriodo();
        $this->assertNotNull($mensaje);
        $this->assertStringContainsString('enero', strtolower($mensaje));
        Carbon::setTestNow();
    }

    #[Test]
    public function advertencia_periodo_bloqueante_lanza_excepcion(): void
    {
        config(['bienestar.incorporacion.periodo_incorporacion_bloqueante' => true]);
        Carbon::setTestNow('2026-09-01');
        try {
            $this->expectException(\DomainException::class);
            ReglasIncorporacion::advertenciaPeriodo();
        } finally {
            config(['bienestar.incorporacion.periodo_incorporacion_bloqueante' => false]);
            Carbon::setTestNow();
        }
    }
}