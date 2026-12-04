<?php

namespace Tests\Feature;

use App\Models\M09OrdenPago;
use App\Models\M12BitacoraEvento;
use App\Models\MovimientoFinanciero;
use App\Models\Socio;
use App\Models\User;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M09BeneficioCartolaAcreditacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);

        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        $this->socio->cargasFamiliares()->create([
            'nombre' => 'Hija Demo',
            'run' => '22.222.222-2',
            'estado' => 'vigente',
        ]);
    }

    private function aprobarYVisar(): int
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética de prueba',
            'mensaje_socio' => 'Beneficio aprobado por Comité.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-cart-'.uniqid()]);

        $entregaId = (int) \App\Models\M09EntregaBeneficio::query()
            ->where('beneficio_solicitud_id', $ctx['solicitud_id'])
            ->value('id');
        $this->postJson("/api/directorio/finanzas/entregas/{$entregaId}/recibir", [], ['Idempotency-Key' => 'rec-cart']);
        $ordenId = (int) M09OrdenPago::query()->value('id');
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'vis-cart']);

        return $ordenId;
    }

    #[Test]
    public function transferencia_acredita_egreso_cartola_y_cupo_intacto(): void
    {
        $cupoAntes = app(SaludCupoProyeccionService::class)->resumenCupo($this->socio, (int) now()->year);
        $ordenId = $this->aprobarYVisar();
        ComprobantePrivadoFactory::guardar(9100);

        $reg = $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-BEN-80000',
            'fecha_pago_efectiva' => '2026-06-20',
            'comprobante_documento_id' => 9100,
        ], ['Idempotency-Key' => 'reg-ben'])->assertOk();

        $this->assertSame('PAGADO_ACREDITADO', $reg->json('data.estado'));
        $this->assertSame(1, MovimientoFinanciero::query()->where('monto_clp', 80_000)->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'PAGO_BENEFICIO_ACREDITADO')->exists());

        $cupoDespues = app(SaludCupoProyeccionService::class)->resumenCupo($this->socio, (int) now()->year);
        $this->assertSame($cupoAntes['disponible_clp'], $cupoDespues['disponible_clp']);

        Sanctum::actingAs($this->socioUser);
        $ayudas = $this->getJson('/api/socio/cartola/movimientos?seccion=ayudas&anio=2026')->assertOk();
        $this->assertCount(1, $ayudas->json('data'));
        $this->assertSame(80_000, $ayudas->json('data.0.importe_clp'));

        $otro = User::query()->where('email', '!=', $this->socioUser->email)->whereHas('socio')->first();
        if ($otro !== null) {
            Sanctum::actingAs($otro);
            $this->getJson('/api/socio/cartola/movimientos?seccion=ayudas&anio=2026')
                ->assertOk()
                ->assertJsonPath('meta.total', 0);
        }
    }

    #[Test]
    public function fallo_m12_en_registro_revierte_operacion(): void
    {
        $ordenId = $this->aprobarYVisar();
        ComprobantePrivadoFactory::guardar(9200);

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
                'revision_esperada' => 1,
                'cuenta_id' => 1,
                'referencia_pago' => 'TR-ROLL',
                'fecha_pago_efectiva' => now()->toDateString(),
                'comprobante_documento_id' => 9200,
            ], ['Idempotency-Key' => 'reg-roll'])->assertStatus(500);

            $orden = M09OrdenPago::query()->findOrFail($ordenId);
            $this->assertSame('LISTA_PAGO', $orden->estado);
            $this->assertNull($orden->movimiento_financiero_id);
            $this->assertSame(0, MovimientoFinanciero::query()->where('referencia', 'TR-ROLL')->count());
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }
    }
}