<?php

namespace Tests\Unit;

use App\Enums\RolUsuario;
use App\Models\CupoMovimiento;
use App\Models\Socio;
use App\Models\User;
use App\Services\Reembolso\CupoSaludService;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CupoSaludServiceTest extends TestCase
{
    use RefreshDatabase;

    private function crearSocio(): Socio
    {
        $user = User::factory()->create(['rol' => RolUsuario::Socio]);

        return Socio::query()->create([
            'user_id' => $user->id,
            'run' => '11.111.111-1',
            'fecha_ingreso' => now()->subMonths(8),
        ]);
    }

    public function test_saldo_disponible_descuenta_movimientos(): void
    {
        $socio = $this->crearSocio();
        $anio = (int) now()->year;
        CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'concepto' => 'Prueba',
            'monto' => 30_000,
            'saldo_resultante' => ReglasReembolso::TOPE_ANUAL_CLP - 30_000,
        ]);

        $service = app(CupoSaludService::class);
        $this->assertSame(120_000, $service->saldoDisponible($socio, $anio));
        $this->assertSame(30_000, $service->utilizadoEnAnio($socio, $anio));
    }

    public function test_cargo_no_permite_saldo_negativo(): void
    {
        $socio = $this->crearSocio();
        $service = app(CupoSaludService::class);
        $anio = (int) now()->year;

        $this->expectException(\DomainException::class);
        $service->registrarCargoPorPago($socio, $anio, ReglasReembolso::TOPE_ANUAL_CLP + 1, 'X', null, null, 1, 1);
    }
}