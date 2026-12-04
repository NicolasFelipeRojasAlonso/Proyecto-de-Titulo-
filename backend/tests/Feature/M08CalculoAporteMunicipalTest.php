<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M08EscenarioSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M08CalculoAporteMunicipalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M08EscenarioSynth::evidenciasM08();
        M08EscenarioSynth::padronCincuentaCuatroCompleto();
        Sanctum::actingAs($this->admin);
    }

  private function padronCongelado(): int
    {
        $padron = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/padrones-aporte/{$padron['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'm08-calc-padron'])->assertOk();

        return (int) $padron['id'];
    }

    #[Test]
    public function cp01_calculo_54_por_4_por_70000(): void
    {
        $movsAntes = DB::table('movimientos_financieros')->count();
        $padronId = $this->padronCongelado();
        $res = $this->postJson('/api/directorio/aportes-municipales/calcular', [
            'padron_id' => $padronId,
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '70000',
        ])->assertOk()->json('data');

        $this->assertSame(M08EscenarioSynth::CANTIDAD_PADRON_DEMO, $res['cantidad_socios']);
        $this->assertSame('15120000.00', $res['monto_calculado']);
        $this->assertSame('216.00', $res['total_utm']);
        $this->assertTrue($res['es_simulacion']);
        $this->assertTrue($res['utm_sintetica']);
        $this->assertSame($movsAntes, DB::table('movimientos_financieros')->count());
    }

    #[Test]
    public function cp02_valor_utm_cero_rechazado(): void
    {
        $padronId = $this->padronCongelado();
        $this->postJson('/api/directorio/aportes-municipales/calcular', [
            'padron_id' => $padronId,
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '0',
        ])->assertStatus(422);
        $this->assertSame(0, DB::table('aportes_municipales_calculos')->count());
    }

    #[Test]
    public function cp03_valor_utm_negativo_rechazado(): void
    {
        $padronId = $this->padronCongelado();
        $this->postJson('/api/directorio/aportes-municipales/calcular', [
            'padron_id' => $padronId,
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '-1',
        ])->assertStatus(422);
    }

    #[Test]
    public function cp04_calcular_sin_padron_congelado(): void
    {
        $borrador = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->postJson('/api/directorio/aportes-municipales/calcular', [
            'padron_id' => $borrador['id'],
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '70000',
        ])->assertStatus(409)->assertJsonPath('code', 'PADRON_NO_CONGELADO');
    }
}