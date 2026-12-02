<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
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

class M09BeneficioFinanzasFlujoTest extends TestCase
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

    /**
     * @return array{solicitud_id: int, entrega_id: int, revision_expediente: int}
     */
    private function aprobarSolicitud(): array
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
        ], ['Idempotency-Key' => 'apr-fin-'.uniqid()])->assertOk();

        $entregaId = (int) M09EntregaBeneficio::query()->where('beneficio_solicitud_id', $ctx['solicitud_id'])->value('id');

        return [
            'solicitud_id' => $ctx['solicitud_id'],
            'entrega_id' => $entregaId,
            'revision_expediente' => $ctx['revision_expediente'],
        ];
    }

    #[Test]
    public function recepcion_idempotente_una_orden_sin_tocar_caja_ni_cupo(): void
    {
        $ctx = $this->aprobarSolicitud();
        $cupo = app(SaludCupoProyeccionService::class)->resumenCupo($this->socio, (int) now()->year);
        $movsAntes = MovimientoFinanciero::query()->count();

        $rec1 = $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-1',
        ])->assertCreated();
        $ordenId = (int) $rec1->json('data.orden_id');
        $this->assertSame(80_000, $rec1->json('data.importe_clp'));
        $this->assertSame('PENDIENTE_VISACION', $rec1->json('data.estado'));
        $this->assertSame('CONFIRMADO_M09', M09EntregaBeneficio::query()->find($ctx['entrega_id'])->estado);

        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-1',
        ])->assertStatus(201)->assertJsonPath('data.orden_id', $ordenId);

        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-2',
        ])->assertOk()->assertJsonPath('data.orden_id', $ordenId);

        $this->assertSame(1, M09OrdenPago::query()->count());
        $this->assertSame($movsAntes, MovimientoFinanciero::query()->count());
        $cupoDespues = app(SaludCupoProyeccionService::class)->resumenCupo($this->socio, (int) now()->year);
        $this->assertSame($cupo['disponible_clp'], $cupoDespues['disponible_clp']);
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'ORDEN_RECIBIDA')->exists());
    }

    #[Test]
    public function visacion_separada_sin_alterar_caja(): void
    {
        $ctx = $this->aprobarSolicitud();
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], [
            'Idempotency-Key' => 'rec-v',
        ]);
        $ordenId = (int) M09OrdenPago::query()->value('id');
        $movsAntes = MovimientoFinanciero::query()->count();

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'vis-1'])->assertOk()->assertJsonPath('data.estado', 'LISTA_PAGO');

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'vis-1'])->assertOk();

        $this->assertSame($movsAntes, MovimientoFinanciero::query()->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'ORDEN_VISADA')->exists());
    }

    #[Test]
    public function socio_no_puede_visar_ni_registrar(): void
    {
        $ctx = $this->aprobarSolicitud();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], ['Idempotency-Key' => 'r']);
        $ordenId = (int) M09OrdenPago::query()->value('id');

        Sanctum::actingAs($this->socioUser);
        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", [
            'revision_esperada' => 1,
        ], ['Idempotency-Key' => 'x'])->assertForbidden();

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-X',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 1,
        ], ['Idempotency-Key' => 'y'])->assertForbidden();
    }

    #[Test]
    public function registrar_sin_visacion_y_version_obsoleta(): void
    {
        $ctx = $this->aprobarSolicitud();
        $this->postJson("/api/directorio/finanzas/entregas/{$ctx['entrega_id']}/recibir", [], ['Idempotency-Key' => 'r2']);
        $ordenId = (int) M09OrdenPago::query()->value('id');
        ComprobantePrivadoFactory::guardar(9001);

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 1,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-SIN-VIS',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9001,
        ], ['Idempotency-Key' => 'reg-sv'])->assertStatus(409)->assertJsonPath('code', 'ESTADO_INVALIDO');

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/visar", ['revision_esperada' => 1], ['Idempotency-Key' => 'v2']);

        $this->postJson("/api/directorio/finanzas/ordenes/{$ordenId}/registrar", [
            'revision_esperada' => 99,
            'cuenta_id' => 1,
            'referencia_pago' => 'TR-OBS',
            'fecha_pago_efectiva' => now()->toDateString(),
            'comprobante_documento_id' => 9001,
        ], ['Idempotency-Key' => 'reg-obs'])->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }
}