<?php

namespace Tests\Feature;

use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BonosVacacionesXlsxFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M06InviernoEscenario;
use Tests\Support\M06VacacionesEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05M06VacacionesOtorgamientoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $elenaId;

    private int $andresId;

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
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        M06VacacionesEscenario::sembrarReglasVacaciones($this, $this->admin);
        Sanctum::actingAs($this->admin);

        $this->elenaId = (int) Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->value('id');
        $this->andresId = (int) Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'andres.masivo@ejemplo.cl'))->value('id');

        ComprobantePrivadoFactory::decretoVacaciones(
            7101,
            $this->elenaId,
            M06VacacionesEscenario::PERIODO,
            M06VacacionesEscenario::DECRETO_REF,
            M06VacacionesEscenario::UNIDAD,
            10,
        );
        ComprobantePrivadoFactory::decretoVacaciones(
            7102,
            $this->andresId,
            M06VacacionesEscenario::PERIODO,
            M06VacacionesEscenario::DECRETO_REF,
            M06VacacionesEscenario::UNIDAD,
            10,
        );
        ComprobantePrivadoFactory::decretoVacaciones(
            7103,
            $this->elenaId,
            M06VacacionesEscenario::PERIODO,
            M06VacacionesEscenario::DECRETO_REF,
            M06VacacionesEscenario::UNIDAD,
            9,
        );
        ComprobantePrivadoFactory::guardar(7200);
    }

    private function actoM05(int $socioId, int $respaldoId, string $idem): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/directorio/beneficios/vacaciones/actos', [
            'socio_id' => $socioId,
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => $respaldoId,
            'fecha_referencia_regla' => '2026-01-15',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => $idem]);
    }

  /**
   * @return array{liquidacion_id: int, revision_id: int, huella: string, version: int}
   */
    private function flujoM06VacacionesConfirmada(int $respaldoId): array
    {
        $dir = base_path('tests/fixtures/m06');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $ruta = $dir.'/vacaciones_elena.xlsx';
        BonosVacacionesXlsxFactory::crear($ruta, [[
            'nombre' => 'Elena',
            'apellidos' => 'Vargas',
            'run' => '12.345.678-5',
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => $respaldoId,
        ]]);
        $archivo = new UploadedFile($ruta, 'vacaciones_elena.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'VACACIONES',
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'fecha_corte' => '2026-01-31',
            'fecha_referencia_regla' => '2026-01-15',
            'respaldo_documento_id' => 7200,
        ])->assertCreated()->json('data');

        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'VACACIONES_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated();

        $calc = $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/calcular')->assertCreated()->json('data');
        $this->assertSame(60_151, $calc['total_clp']);

        $val = $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/validar', [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/confirmar', [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-vac-conf-'.uniqid()])->assertOk();

        return [
            'liquidacion_id' => (int) $liq['liquidacion_id'],
            'revision_id' => (int) $calc['revision_id'],
            'huella' => $val['huella'],
            'version' => 2,
        ];
    }

    #[Test]
    public function lot_06_decreto_de_otro_socio_rechazado_en_importacion(): void
    {
        $dir = base_path('tests/fixtures/m06');
        $ruta = $dir.'/vacaciones_decreto_ajeno.xlsx';
        BonosVacacionesXlsxFactory::crear($ruta, [[
            'nombre' => 'Elena',
            'apellidos' => 'Vargas',
            'run' => '12.345.678-5',
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => 7102,
        ]]);
        $archivo = new UploadedFile($ruta, 'vacaciones_decreto_ajeno.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'VACACIONES',
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'fecha_corte' => '2026-01-31',
            'fecha_referencia_regla' => '2026-01-15',
            'respaldo_documento_id' => 7200,
        ])->assertCreated()->json('data');

        $imp = $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'VACACIONES_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data');

        $this->assertGreaterThan(0, $imp['incidencias_bloqueantes']);
        $codigos = collect($imp['incidencias'])->pluck('codigo')->all();
        $this->assertContains('DECRETO_OTRO_SOCIO', $codigos);
    }

    #[Test]
    public function lot_07_nueve_dias_habiles_excluye_fila(): void
    {
        $dir = base_path('tests/fixtures/m06');
        $ruta = $dir.'/vacaciones_9dias.xlsx';
        BonosVacacionesXlsxFactory::crear($ruta, [[
            'nombre' => 'Elena',
            'apellidos' => 'Vargas',
            'run' => '12.345.678-5',
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => 7103,
        ]]);
        $archivo = new UploadedFile($ruta, 'vacaciones_9dias.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'VACACIONES',
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'fecha_corte' => '2026-01-31',
            'fecha_referencia_regla' => '2026-01-15',
            'respaldo_documento_id' => 7200,
        ])->assertCreated()->json('data');

        $imp = $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'VACACIONES_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data');

        $this->assertSame(0, $imp['filas_incluidas']);
        $this->assertTrue(collect($imp['incidencias'])->contains(fn ($i) => $i['codigo'] === 'DIAS_INSUFICIENTES'));
    }

    #[Test]
    public function lot_10_confirmar_m05_luego_m06_devuelve_duplicado(): void
    {
        $this->actoM05($this->elenaId, 7101, 'm05-vac-1')->assertCreated();
        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());

        $dir = base_path('tests/fixtures/m06');
        $ruta = $dir.'/vacaciones_dup_m06.xlsx';
        BonosVacacionesXlsxFactory::crear($ruta, [[
            'nombre' => 'Elena',
            'apellidos' => 'Vargas',
            'run' => '12.345.678-5',
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => 7101,
        ]]);
        $archivo = new UploadedFile($ruta, 'vacaciones_dup_m06.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'VACACIONES',
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'fecha_corte' => '2026-01-31',
            'fecha_referencia_regla' => '2026-01-15',
            'respaldo_documento_id' => 7200,
        ])->assertCreated()->json('data');

        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'VACACIONES_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated();

        $calc = $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/calcular')->assertCreated()->json('data');
        $val = $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/validar', [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $this->postJson('/api/directorio/bonos-masivos/liquidaciones/'.$liq['liquidacion_id'].'/confirmar', [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-vac-dup'])->assertStatus(409)->assertJsonPath('code', 'OTORGAMIENTO_DUPLICADO');

        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());
    }

    #[Test]
    public function lot_10_confirmar_m06_luego_m05_devuelve_duplicado(): void
    {
        $this->flujoM06VacacionesConfirmada(7101);
        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());

        $this->postJson('/api/directorio/beneficios/vacaciones/actos', [
            'socio_id' => $this->elenaId,
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => 7101,
            'fecha_referencia_regla' => '2026-01-15',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'm05-vac-dup'])->assertStatus(409)->assertJsonPath('code', 'OTORGAMIENTO_DUPLICADO');

        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());
    }

    #[Test]
    public function lot_10_solicitudes_simultaneas_un_solo_otorgamiento_activo(): void
    {
        $payload = [
            'socio_id' => $this->elenaId,
            'periodo_clave' => M06VacacionesEscenario::PERIODO,
            'decreto_ref' => M06VacacionesEscenario::DECRETO_REF,
            'respaldo_documento_id' => 7101,
            'fecha_referencia_regla' => '2026-01-15',
            'evidencia_acta_id' => 100,
        ];
        $r1 = $this->postJson('/api/directorio/beneficios/vacaciones/actos', $payload, ['Idempotency-Key' => 'conc-a']);
        $r2 = $this->postJson('/api/directorio/beneficios/vacaciones/actos', $payload, ['Idempotency-Key' => 'conc-b']);
        $ok = $r1->status() === 201 || $r2->status() === 201;
        $dup = $r1->status() === 409 || $r2->status() === 409;
        $this->assertTrue($ok && $dup);
        $this->assertSame(1, DB::table('beneficio_otorgamientos')->count());
    }

    #[Test]
    public function lot_07_diez_dias_habiles_elegibles_en_m06(): void
    {
        $movs = DB::table('movimientos_financieros')->count();
        $this->flujoM06VacacionesConfirmada(7101);
        $this->assertSame(1, DB::table('beneficio_otorgamientos')->where('beneficio_codigo', 'VACACIONES')->count());
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
    }

    #[Test]
    public function acto_m05_vacaciones_sin_alterar_caja(): void
    {
        $movs = DB::table('movimientos_financieros')->count();
        $data = $this->actoM05($this->elenaId, 7101, 'm05-vac-caja')->assertCreated()->json('data');
        $this->assertSame(60_151, $data['importe_clp']);
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
    }
}