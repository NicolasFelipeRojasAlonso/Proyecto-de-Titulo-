<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M08AporteConfirmadoTrait;
use Tests\Support\M08EscenarioSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M08ConfirmacionAporteTest extends TestCase
{
    use M08AporteConfirmadoTrait;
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

    #[Test]
    public function cp13_confirmaciones_concurrentes_solo_una_confirmada(): void
    {
        $padron = $this->postJson('/api/directorio/padrones-aporte', [
            'anio_presupuestario' => M08EscenarioSynth::ANIO_PRESUPUESTARIO,
        ])->assertCreated()->json('data');
        $this->postJson("/api/directorio/padrones-aporte/{$padron['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
        ], ['Idempotency-Key' => 'pad-conc'])->assertOk();

        $aporte = $this->postJson('/api/directorio/aportes-municipales', [
            'padron_id' => $padron['id'],
            'mes_referencia_utm' => '2027-08',
            'valor_utm' => '70000',
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/aportes-municipales/{$aporte['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
            'version' => $aporte['version'],
        ], ['Idempotency-Key' => 'c1'])->assertOk();

        $this->postJson("/api/directorio/aportes-municipales/{$aporte['id']}/confirmar", [
            'evidencia_acta_id' => M08EscenarioSynth::EVIDENCIA_PADRON,
            'version' => $aporte['version'],
        ], ['Idempotency-Key' => 'c2'])->assertStatus(409);

        $this->assertSame(
            1,
            DB::table('aportes_municipales')->where('anio_presupuestario', M08EscenarioSynth::ANIO_PRESUPUESTARIO)->where('estado', 'CONFIRMADO')->count(),
        );
    }

    #[Test]
    public function cp18_confirmar_no_altera_caja(): void
    {
        $movs = DB::table('movimientos_financieros')->count();
        $this->crearPadronCongeladoYAporteConfirmado();
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
        $this->assertSame(15_120_000, (int) bcmul((string) DB::table('aportes_municipales')->value('monto_calculado_clp'), '1', 0));
    }

    #[Test]
    public function guardar_reutiliza_calculo_servidor_54_socios(): void
    {
        $this->crearPadronCongeladoYAporteConfirmado();
        $row = DB::table('aportes_municipales')->first();
        $this->assertSame(15_120_000, (int) bcmul((string) $row->monto_calculado_clp, '1', 0));
        $this->assertSame(M08EscenarioSynth::CANTIDAD_PADRON_DEMO, (int) $row->cantidad_socios);
    }
}