<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M08AporteConfirmadoTrait;
use Tests\Support\M08EscenarioSynth;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;
use App\Services\M12\M12BitacoraEscritor;

class M08TransferenciaAporteTest extends TestCase
{
    use M08AporteConfirmadoTrait;
    use RefreshDatabase;

    private User $admin;

  private int $aporteId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M08EscenarioSynth::evidenciasM08();
        M08EscenarioSynth::padronCincuentaCuatroCompleto();
        M08EscenarioSynth::comprobantesTransferenciaDemo();
        Sanctum::actingAs($this->admin);
        $this->aporteId = $this->crearPadronCongeladoYAporteConfirmado();
    }

    private function payloadTransferencia(int $monto, string $ref, int $docId): array
    {
        return [
            'cuenta_id' => M08EscenarioSynth::CUENTA_CAJA_DEMO,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2027-08-15',
            'monto_clp' => $monto,
            'referencia' => $ref,
            'documento_id' => $docId,
        ];
    }

    #[Test]
    public function cp11_recepcion_valida_genera_ingreso(): void
    {
        $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $this->payloadTransferencia(
            8_000_000,
            'M08-REF-8000000',
            M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1,
        ), ['Idempotency-Key' => 't1'])->assertCreated();

        $this->assertSame(1, DB::table('movimientos_financieros')->where('origen', 'APORTE_MUNICIPAL')->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'TRANSFERENCIA_REGISTRADA')->exists());
    }

    #[Test]
    public function cp17_dos_recepciones_dos_ingresos_calculo_intacto(): void
    {
        $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $this->payloadTransferencia(
            8_000_000,
            'M08-REF-A',
            M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1,
        ), ['Idempotency-Key' => 't-a'])->assertCreated();

        $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $this->payloadTransferencia(
            7_000_000,
            'M08-REF-B',
            M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_2,
        ), ['Idempotency-Key' => 't-b'])->assertCreated();

        $this->assertSame(2, DB::table('aporte_municipal_transferencias')->count());
        $this->assertSame(15_000_000, (int) DB::table('aporte_municipal_transferencias')->sum('monto_clp'));
        $this->assertSame(15_120_000, (int) bcmul((string) DB::table('aportes_municipales')->value('monto_calculado_clp'), '1', 0));

        $det = $this->getJson("/api/directorio/aportes-municipales/{$this->aporteId}")->assertOk()->json('data');
        $this->assertSame(15_000_000, $det['total_recibido_clp']);
        $this->assertSame(120_000, $det['diferencia_clp']);
    }

    #[Test]
    public function cp12_recepcion_repetida_idempotente_sin_ingreso_extra(): void
    {
        $payload = $this->payloadTransferencia(8_000_000, 'M08-REF-DUP', M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1);
        $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $payload, ['Idempotency-Key' => 'dup-key'])
            ->assertCreated();
        $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $payload, ['Idempotency-Key' => 'dup-key'])
            ->assertCreated();
        $this->assertSame(1, DB::table('movimientos_financieros')->where('origen', 'APORTE_MUNICIPAL')->count());
    }

    #[Test]
    public function cp14_fallo_m12_rollback_completo(): void
    {
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/aportes-municipales/{$this->aporteId}/transferencias", $this->payloadTransferencia(
                1_000_000,
                'M08-ROLLBACK',
                M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1,
            ), ['Idempotency-Key' => 'rb'])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
        $this->assertSame(0, DB::table('aporte_municipal_transferencias')->count());
        $this->assertSame(0, DB::table('movimientos_financieros')->where('origen', 'APORTE_MUNICIPAL')->count());
    }

    #[Test]
    public function cp15_documento_sin_autorizacion(): void
    {
        $socio = User::query()->create([
            'email' => 'socio.m08.trf@ejemplo.cl',
            'name' => 'Socio',
            'password' => bcrypt('x'),
            'rol' => RolUsuario::Socio,
        ]);
        Sanctum::actingAs($socio);
        $this->getJson('/api/directorio/aportes-municipales/respaldos/'.M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1.'/descarga')
            ->assertForbidden();
    }
}