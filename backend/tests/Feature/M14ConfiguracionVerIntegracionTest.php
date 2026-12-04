<?php

namespace Tests\Feature;

use App\Models\BeneficioSolicitud;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use App\Services\M14\M14ResolucionVersionService;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M06InviernoEscenario;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M14ConfiguracionVerIntegracionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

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
        Socio::query()->where('user_id', $this->socioUser->id)->update([
            'fecha_habilitacion_beneficios' => now()->subYear()->toDateString(),
        ]);
    }

    /**
     * @return array{navidad_id: int, version_id: int}
     */
    private function publicarNavidadVigente(string $fechaDesde): array
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'GRADO_15',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->json('data.regla_id');
        $vb = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vb['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'DEMO-CFG-12',
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ver-base'])->assertCreated();

        $navId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->json('data.regla_id');
        $vn = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->json('data');
        $this->postJson(
            "/api/directorio/configuracion/reglas/{$navId}/versiones/{$vn['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => $fechaDesde,
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'VER navidad',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver-nav-'.$fechaDesde],
        )->assertCreated();

        return ['navidad_id' => $navId, 'version_id' => (int) $vn['version_id']];
    }

    #[Test]
    public function ver_01_limite_activacion_fecha_civil_america_santiago(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-14 12:00:00', 'America/Santiago'));
        $ctx = $this->publicarNavidadVigente('2027-03-15');

        Sanctum::actingAs($this->admin);
        $antes = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2027-03-14')
            ->assertOk()
            ->json('data');
        $this->assertSame('PROGRAMADA', $antes['estado_efectivo']);

        $dia = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2027-03-15')
            ->assertOk()
            ->json('data');
        $this->assertSame('VIGENTE', $dia['estado_efectivo']);

        $hoyCivil = app(M14ResolucionVersionService::class)->fechaCivil();
        $this->assertSame('2027-03-14', $hoyCivil);
        Carbon::setTestNow();
    }

    #[Test]
    public function ver_03_cierre_programado_impide_nuevas_solicitudes_en_catalogo(): void
    {
        $ctx = $this->publicarNavidadVigente('2026-06-01');
        Sanctum::actingAs($this->admin);
        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/cierres",
            [
                'revision_agenda_esperada' => 1,
                'fecha_desde' => '2027-01-01',
                'causal' => 'VER-03 fin navidad demo',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver03-cierre'],
        )->assertCreated();

        Sanctum::actingAs($this->socioUser);
        $cats = $this->getJson('/api/socio/beneficios/catalogo?fecha_referencia=2027-06-01')->json('data');
        $nav = collect($cats)->firstWhere('codigo', 'NAVIDAD');
        $this->assertNotNull($nav);
        $this->assertSame('CERRADO', $nav['estado_efectivo']);
        $this->assertFalse($nav['puede_postular']);
        Carbon::setTestNow(Carbon::parse('2027-06-15', 'America/Santiago'));
        $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NAVIDAD'])->assertStatus(422);
        Carbon::setTestNow();
    }

    #[Test]
    public function ver_08_expediente_aprobado_congela_version_e_importe_tras_cambio_m14(): void
    {
        $this->publicarNacimiento20pct();
        $carga = CargaFamiliar::query()->create([
            'socio_id' => Socio::query()->where('user_id', $this->socioUser->id)->value('id'),
            'nombre' => 'Hijo VER-08',
            'run' => '21.111.111-1',
            'estado' => 'vigente',
        ]);
        M05NacimientoEscenario::sembrarVigenciaM03SiFalta((int) $carga->id);
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', Socio::query()->where('user_id', $this->socioUser->id)->value('id'))->value('id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-10',
            'carga_id' => $cargaId,
        ])->json('data.revision');
        $docId = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ])->json('data.documento_id');
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ver08-env'])->assertOk();

        $reglaV = (int) BeneficioSolicitud::find($id)->regla_version_id;
        $importe = (int) BeneficioSolicitud::find($id)->importe_calculado_clp;

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Acta VER-08',
            'mensaje_socio' => 'Beneficio aprobado.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ver08-apr'])->assertOk();

        $baseId = (int) DB::table('reglas_configuracion')->where('codigo', 'BASE_NACIMIENTO')->value('id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base alterada VER-08',
                'base_clp' => 9_000_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'VER-08',
            ],
        ]);
        $agenda = (int) DB::table('reglas_configuracion')->where('id', $baseId)->value('revision_agenda');
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => $agenda,
            'fecha_desde' => '2026-12-01',
            'fuente_ref' => 'VER-08',
            'motivo' => 'No debe alterar aprobados',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ver08-pub99']);

        $sol = BeneficioSolicitud::find($id);
        $this->assertSame('APROBADA', $sol->estado);
        $this->assertSame($reglaV, (int) $sol->regla_version_id);
        $this->assertSame($importe, (int) $sol->importe_calculado_clp);
    }

    private function publicarNacimiento20pct(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_NACIMIENTO',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->json('data.regla_id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base nacimiento',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ver08-base'])->assertCreated();

        $nacId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NACIMIENTO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->json('data.regla_id');
        $vNac = $this->postJson("/api/directorio/configuracion/reglas/{$nacId}/versiones")->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$nacId}/versiones/{$vNac['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Nacimiento',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ver08-nac'])->assertCreated();
    }

    #[Test]
    public function ver_08_lote_m06_congela_importes_confirmados_tras_cambio_m14(): void
    {
        M06InviernoEscenario::sembrarReglasInvierno($this, $this->admin);
        Sanctum::actingAs($this->admin);
        Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->update(['fecha_ingreso' => '2025-01-01']);

        ComprobantePrivadoFactory::guardar(6001);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-07',
            'fecha_corte' => '2026-07-28',
            'fecha_referencia_regla' => '2026-07-01',
            'respaldo_documento_id' => 6001,
        ])->assertCreated()->json('data');
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes")->assertOk();
        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');
        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'ver08-m06'])->assertOk();

        $congelado = (int) DB::table('m06_liquidacion_partidas')
            ->where('revision_id', $calc['revision_id'])
            ->where('decision', 'INCLUIDO')
            ->value('importe_clp');

        M06InviernoEscenario::publicarNuevaBaseInvierno($this, $this->admin, 900_000);
        $this->assertSame(
            $congelado,
            (int) DB::table('m06_liquidacion_partidas')
                ->where('revision_id', $calc['revision_id'])
                ->where('decision', 'INCLUIDO')
                ->value('importe_clp'),
        );
    }
}