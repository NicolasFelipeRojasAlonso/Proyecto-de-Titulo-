<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BonosNavidadXlsxFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\M06InviernoEscenario;
use Tests\Support\M06NavidadEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M06BonosNavidadImportacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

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
        M06NavidadEscenario::sembrarReglasNavidad($this, $this->admin);
        M06InviernoEscenario::padronDosIncluidosUnExcluido();
        Sanctum::actingAs($this->admin);

        $dir = base_path('tests/fixtures/m06');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        BonosNavidadXlsxFactory::crear($dir.'/navidad_valido.xlsx', BonosNavidadXlsxFactory::filasValidasDosSocios());
        BonosNavidadXlsxFactory::crear($dir.'/navidad_errores.xlsx', [
            ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5'],
            ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5'],
            ['nombre' => 'Fantasma', 'apellidos' => 'Demo', 'run' => '11.111.111-1'],
        ]);
    }

    /**
     * @return array{liquidacion_id: int}
     */
    private function crearLiquidacionNavidad(): array
    {
        ComprobantePrivadoFactory::guardar(6100);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'NAVIDAD',
            'periodo_clave' => '2026-12',
            'fecha_corte' => '2026-12-15',
            'fecha_referencia_regla' => '2026-12-01',
            'respaldo_documento_id' => 6100,
        ])->assertCreated()->json('data');

        return ['liquidacion_id' => (int) $liq['liquidacion_id']];
    }

    private function archivoValido(): UploadedFile
    {
        return new UploadedFile(
            base_path('tests/fixtures/m06/navidad_valido.xlsx'),
            'navidad_valido.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    private function archivoErrores(): UploadedFile
    {
        return new UploadedFile(
            base_path('tests/fixtures/m06/navidad_errores.xlsx'),
            'navidad_errores.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    private function importar(int $liquidacionId, UploadedFile $archivo): array
    {
        return $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$liquidacionId.'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->json('data');
    }

    #[Test]
    public function lot_03_importacion_excel_genera_candidatos_y_historial(): void
    {
        $ctx = $this->crearLiquidacionNavidad();
        $imp = $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $this->archivoValido(),
        ])->assertCreated()->json('data');

        $this->assertSame(2, $imp['filas_incluidas']);
        $this->assertSame(0, $imp['incidencias_bloqueantes']);
        $this->assertSame(2, DB::table('m06_liquidacion_candidatos')->where('liquidacion_id', $ctx['liquidacion_id'])->count());
        $this->getJson('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function lot_04_incidencias_bloqueantes_impiden_validar(): void
    {
        $ctx = $this->crearLiquidacionNavidad();
        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $this->archivoErrores(),
        ])->assertCreated();

        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $this->assertGreaterThan(0, $calc['incidencias_bloqueantes']);

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertStatus(409)->assertJsonPath('code', 'ESTADO_INVALIDO');
    }

    #[Test]
    public function lot_05_flujo_navidad_confirma_dos_partidas_sin_caja(): void
    {
        $movs = DB::table('movimientos_financieros')->count();
        $ctx = $this->crearLiquidacionNavidad();
        $this->importar($ctx['liquidacion_id'], $this->archivoValido());

        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/calcular")->assertCreated()->json('data');
        $this->assertSame(100_252, $calc['total_clp']);
        $this->assertSame(2, $calc['incluidas']);
        $this->assertSame(50_126, $calc['partidas'][0]['importe_clp']);

        $val = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/validar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
        ])->assertOk()->json('data');

        $conf = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 2,
            'huella' => $val['huella'],
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-nav-conf-1'])->assertOk()->json('data');

        $this->assertSame('CONFIRMADA', $conf['estado']);
        $this->assertSame($movs, DB::table('movimientos_financieros')->count());
        $this->assertSame(2, DB::table('beneficio_otorgamientos')->where('beneficio_codigo', 'NAVIDAD')->count());
    }

    #[Test]
    public function archivo_repetido_rechazado_por_hash(): void
    {
        $ctx = $this->crearLiquidacionNavidad();
        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $this->archivoValido(),
        ])->assertCreated();

        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $this->archivoValido(),
        ])->assertStatus(409)->assertJsonPath('code', 'ARCHIVO_REPETIDO');
    }

    #[Test]
    public function sin_permiso_importar_devuelve_403(): void
    {
        $ctx = $this->crearLiquidacionNavidad();
        $politicaId = (int) DB::table('acceso_control')->value('politica_vigente_id');
        DB::table('rol_permiso')
            ->where('politica_id', $politicaId)
            ->where('rol_id', M11EscenarioSynth::idRol('ADMIN_COMITE'))
            ->where('permiso_id', M11EscenarioSynth::idPermiso('bonos.liquidacion.importar'))
            ->delete();
        Sanctum::actingAs($this->admin);

        $this->post('/api/directorio/bonos-masivos/liquidaciones/'.$ctx['liquidacion_id'].'/importaciones', [
            'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
            'perfil_version' => 1,
            'archivo' => $this->archivoValido(),
        ])->assertForbidden();
    }

    #[Test]
    public function nueva_importacion_invalida_revision_y_version_confirmacion(): void
    {
        $ctx = $this->crearLiquidacionNavidad();
        $this->importar($ctx['liquidacion_id'], $this->archivoValido());
        $calc = $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/calcular")->assertCreated()->json('data');

        $rutaOtro = base_path('tests/fixtures/m06/navidad_valido_v2.xlsx');
        BonosNavidadXlsxFactory::crear($rutaOtro, [
            ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5', 'importe_referencia' => 50_125],
            ['nombre' => 'Andrés', 'apellidos' => 'Vega', 'run' => '18.765.432-7', 'importe_referencia' => 50_125],
        ]);
        $archivoV2 = new UploadedFile($rutaOtro, 'navidad_valido_v2.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->importar($ctx['liquidacion_id'], $archivoV2);

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$ctx['liquidacion_id']}/confirmar", [
            'revision_id' => $calc['revision_id'],
            'version_esperada' => 1,
            'huella' => str_repeat('a', 64),
            'evidencia_acuerdo_id' => 100,
        ], ['Idempotency-Key' => 'm06-nav-obs'])->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');
    }

    #[Test]
    public function invierno_padron_sigue_habilitado(): void
    {
        ComprobantePrivadoFactory::guardar(6200);
        M06InviernoEscenario::sembrarReglasInvierno($this, $this->admin);
        $liq = $this->postJson('/api/directorio/bonos-masivos/liquidaciones', [
            'beneficio_codigo' => 'INVIERNO',
            'periodo_clave' => '2026-07',
            'fecha_corte' => '2026-07-28',
            'fecha_referencia_regla' => '2026-07-01',
            'respaldo_documento_id' => 6200,
        ])->assertCreated()->json('data');

        $this->postJson("/api/directorio/bonos-masivos/liquidaciones/{$liq['liquidacion_id']}/fuentes")->assertOk();
    }
}