<?php

namespace Tests\Feature;

use App\Models\M09EntregaBeneficio;
use App\Models\M12BitacoraEvento;
use App\Models\Socio;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioDirectorioFlujoTest extends TestCase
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

    #[Test]
    public function aprobacion_flujo_y_entrega_m09_pendiente(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ])->assertOk()->assertJsonPath('data.estado', 'EN_REVISION');

        $aprob = $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética PV-03 de demostración',
            'mensaje_socio' => 'Su beneficio fue aprobado por el Comité.',
            'nota_interna' => 'Nota interna de comité',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-1'])->assertOk();

        $this->assertSame('APROBADA', $aprob->json('data.estado'));
        $this->assertSame(80_000, $aprob->json('data.importe_calculado_clp'));
        $this->assertSame('PENDIENTE_M09', $aprob->json('data.entrega_m09.estado'));
        $this->assertSame(1, M09EntregaBeneficio::query()->where('beneficio_solicitud_id', $ctx['solicitud_id'])->count());
        $this->assertTrue(M12BitacoraEvento::query()->where('accion', 'RESOLUCION_APROBADA')->exists());
    }

    #[Test]
    public function idempotencia_aprobacion_una_sola_entrega(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $payload = [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética de prueba',
            'mensaje_socio' => 'Beneficio aprobado por Comité.',
            'evidencia_id' => 100,
        ];
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", $payload, ['Idempotency-Key' => 'apr-dup'])
            ->assertOk();
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", $payload, ['Idempotency-Key' => 'apr-dup'])
            ->assertOk();
        $this->assertSame(1, M09EntregaBeneficio::query()->count());
    }

    #[Test]
    public function expediente_conserva_80k_tras_cambio_m14(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Acta sintética PV-03',
            'mensaje_socio' => 'Aprobado conforme acta.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-m14']);

        M05NacimientoEscenario::publicarNuevaBase($this, $this->admin, 500_000);
        $det = $this->getJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}")->json('data');
        $this->assertSame(80_000, $det['importe_calculado_clp']);
    }

    #[Test]
    public function observacion_y_rechazo(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);

        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
            'decision' => 'observar',
            'revision_expediente_esperada' => $ctx['revision_expediente'],
            'causal' => 'Falta antecedente complementario',
            'mensaje_socio' => 'Debe subsanar certificado adjunto.',
            'nota_interna' => 'Revisión documental',
        ], ['Idempotency-Key' => 'obs-1'])->assertOk()->assertJsonPath('data.estado', 'OBSERVADA');

        $ctx2 = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio, '2026-07-20', false);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx2['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx2['revision_expediente'],
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx2['solicitud_id']}/resolver", [
            'decision' => 'rechazar',
            'revision_expediente_esperada' => $ctx2['revision_expediente'],
            'causal' => 'No cumple requisito de carga',
            'mensaje_socio' => 'Solicitud rechazada por el Comité.',
        ], ['Idempotency-Key' => 'rch-1'])->assertOk()->assertJsonPath('data.estado', 'RECHAZADA');
    }

    #[Test]
    public function socio_sin_permiso_y_expediente_ajeno(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->socioUser);
        $this->getJson('/api/directorio/beneficios/solicitudes')->assertStatus(403);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/directorio/beneficios/solicitudes/99999')->assertStatus(404);
    }

    #[Test]
    public function version_obsoleta_al_tomar(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'] + 9,
        ])->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function int_10_descarga_documento_de_otro_expediente_rechazada(): void
    {
        $ctx1 = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio, '2026-06-11');
        $ctx2 = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio, '2026-06-12', false);
        Sanctum::actingAs($this->admin);
        $docAjeno = (int) DB::table('beneficios_solicitud_documentos')
            ->where('solicitud_id', $ctx2['solicitud_id'])
            ->value('id');
        $this->getJson("/api/directorio/beneficios/solicitudes/{$ctx1['solicitud_id']}/documentos/{$docAjeno}/descarga")
            ->assertStatus(404);
    }

    #[Test]
    public function rollback_si_falla_m12_en_aprobacion(): void
    {
        $ctx = M05NacimientoEscenario::publicarReglasYEnviarSolicitud($this, $this->admin, $this->socioUser, $this->socio);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/tomar", [
            'revision_expediente_esperada' => $ctx['revision_expediente'],
        ]);

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/beneficios/solicitudes/{$ctx['solicitud_id']}/resolver", [
                'decision' => 'aprobar',
                'revision_expediente_esperada' => $ctx['revision_expediente'],
                'causal' => 'Acta sintética PV-03',
                'mensaje_socio' => 'Mensaje al socio de prueba.',
                'evidencia_id' => 100,
            ], ['Idempotency-Key' => 'apr-fail'])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $this->assertSame('EN_REVISION', DB::table('beneficios_solicitudes')->where('id', $ctx['solicitud_id'])->value('estado'));
        $this->assertSame(0, M09EntregaBeneficio::query()->count());
    }
}