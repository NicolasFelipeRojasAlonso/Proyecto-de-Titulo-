<?php

namespace Tests\Feature;

use App\Models\AbonoAporte;
use App\Models\AporteIdempotencia;
use App\Models\ComprobanteFinancieroPrivado;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Services\Aportes\TipoDocumentoAporteDescargable;
use App\Support\ComprobanteCargaSolicitudHuella;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobanteFinancieroPdfFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesComprobanteCargaTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->asegurarSocioConRun('12.345.678-5', 'elena.vargas@ejemplo.cl');
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function socioUsuario(): User
    {
        return User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
    }

    private function asegurarSocioConRun(string $run, string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        \App\Models\Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );
    }

    private function archivoNomina(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        return new UploadedFile(
            $ruta,
            'nomina.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /** @return array{version_vigente: int} */
    private function periodoConNominaYBase(string $mes = '2025-12'): array
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoNomina([NominaXlsxFactory::filaValida('12.345.678-5', 15_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $mes,
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $confirmada = $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'confirm-comp'])->assertOk()->json('data');

        $version = (int) $confirmada['periodo_version_vigente'];
        BaseAporteRespaldoFactory::guardar(9100, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        $this->postJson("/api/directorio/aportes/periodos/{$mes}/bases", [
            'version_esperada' => $version,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9100,
        ], ['Idempotency-Key' => 'base-comp'])->assertCreated();

        $version = (int) $this->getJson("/api/directorio/aportes/periodos/{$mes}")->json('data.periodo_version_vigente');

        return ['version_vigente' => $version];
    }

    private function subirComprobante(
        string $mes,
        string $tipo,
        ?UploadedFile $archivo = null,
        string $idempotencyKey = '',
    ): int {
        Sanctum::actingAs($this->directorio());
        $clave = $idempotencyKey !== '' ? $idempotencyKey : 'up-'.$tipo.'-'.uniqid('', true);
        $res = $this->post('/api/directorio/documentos', [
            'periodo' => $mes,
            'tipo' => $tipo,
            'archivo' => $archivo ?? ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => $clave])->assertCreated();

        $data = $res->json('data');
        $this->assertArrayHasKey('documento_id', $data);
        $this->assertArrayNotHasKey('ruta', $data);
        $this->assertArrayNotHasKey('url', $data);
        $this->assertSame($tipo, $data['tipo']);

        return (int) $data['documento_id'];
    }

    #[Test]
    public function archivo_invalido_rechaza_sin_crear_registro(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());
        $mal = UploadedFile::fake()->createWithContent('virus.exe', 'MZ');

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => $mal,
        ], ['Idempotency-Key' => 'bad-file'])->assertStatus(422);

        $this->assertSame(0, ComprobanteFinancieroPrivado::query()->count());
    }

    #[Test]
    public function tipo_incompatible_con_operacion_no_mutua_caja(): void
    {
        $ctx = $this->periodoConNominaYBase();
        $docId = $this->subirComprobante('2025-12', TipoDocumentoAporteDescargable::COMPROBANTE_REGULARIZACION);
        $movAntes = MovimientoFinanciero::query()->count();
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-12/abonos', [
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => $docId,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-12-05',
            'monto_clp' => 14_000,
            'referencia' => 'COMP-TIPO-MAL',
        ], ['Idempotency-Key' => 'abono-tipo-mal'])->assertStatus(409);

        $this->assertSame($movAntes, MovimientoFinanciero::query()->count());
        $this->assertSame(0, AbonoAporte::query()->count());
        $this->assertNull(ComprobanteFinancieroPrivado::query()->find($docId)?->consumido_at);
    }

    #[Test]
    public function socio_no_puede_subir_ni_descargar_comprobante(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->socioUsuario());

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => 'socio-up'])->assertForbidden();
    }

    #[Test]
    public function flujo_carga_abono_historial_y_descarga(): void
    {
        $ctx = $this->periodoConNominaYBase();
        $docId = $this->subirComprobante('2025-12', TipoDocumentoAporteDescargable::COMPROBANTE_ABONO);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-12/abonos', [
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => $docId,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-12-10',
            'monto_clp' => 15_000,
            'referencia' => 'COMP-FLUJO-1',
        ], ['Idempotency-Key' => 'abono-comp-flujo'])->assertCreated();

        $versionAbono = (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.periodo_version_vigente');
        $det = $this->getJson("/api/directorio/aportes/periodos/2025-12/conciliaciones/{$versionAbono}")
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty($det['respaldos_financieros']);
        $this->assertSame($docId, $det['respaldos_financieros'][0]['documento_id']);

        $this->get("/api/directorio/documentos/{$docId}/descarga?tipo=".urlencode(TipoDocumentoAporteDescargable::COMPROBANTE_ABONO))
            ->assertOk();

        Sanctum::actingAs($this->socioUsuario());
        $this->get("/api/directorio/documentos/{$docId}/descarga?tipo=".urlencode(TipoDocumentoAporteDescargable::COMPROBANTE_ABONO))
            ->assertForbidden();
    }

    #[Test]
    public function consulta_expone_cargar_comprobante_en_testing(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());
        $this->getJson('/api/directorio/aportes/periodos/2025-12')
            ->assertOk()
            ->assertJsonPath('data.acciones.cargar_comprobante', true);
    }

    #[Test]
    public function reintento_idempotente_misma_clave_devuelve_mismo_documento(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());
        $archivo = ComprobanteFinancieroPdfFactory::archivo();
        $clave = 'idem-carga-retry';

        $r1 = $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => $archivo,
        ], ['Idempotency-Key' => $clave])->assertCreated()->json('data.documento_id');

        $r2 = $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => $clave])->assertCreated()->json('data.documento_id');

        $this->assertSame((int) $r1, (int) $r2);
        $this->assertSame(1, ComprobanteFinancieroPrivado::query()->count());
        $this->assertSame(
            1,
            AporteIdempotencia::query()->where('accion', ComprobanteCargaSolicitudHuella::ACCION_IDEMPOTENCIA)->count(),
        );
    }

    #[Test]
    public function idempotencia_devuelve_mismo_id_tras_consumir_en_operacion(): void
    {
        $ctx = $this->periodoConNominaYBase();
        $clave = 'idem-carga-consumido';
        $docId = $this->subirComprobante(
            '2025-12',
            TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            null,
            $clave,
        );
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-12/abonos', [
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => $docId,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-12-10',
            'monto_clp' => 10_000,
            'referencia' => 'IDEM-CONSUMIDO',
        ], ['Idempotency-Key' => 'abono-idem-cons'])->assertCreated();

        $this->assertNotNull(ComprobanteFinancieroPrivado::query()->find($docId)?->consumido_at);

        $reintento = $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => $clave])->assertCreated()->json('data.documento_id');

        $this->assertSame($docId, (int) $reintento);
        $this->assertSame(1, ComprobanteFinancieroPrivado::query()->count());
    }

    #[Test]
    public function misma_clave_otro_archivo_rechaza_409(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());
        $clave = 'idem-conf-archivo';

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => $clave])->assertCreated();

        $otro = UploadedFile::fake()->createWithContent(
            'otro.pdf',
            ComprobanteFinancieroPdfFactory::contenidoPdf().'-distinto',
        );

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => $otro,
        ], ['Idempotency-Key' => $clave])
            ->assertStatus(409)
            ->assertJsonPath('code', 'IDEMPOTENCIA_CONFLICTO');

        $this->assertSame(1, ComprobanteFinancieroPrivado::query()->count());
    }

    #[Test]
    public function fallo_almacenamiento_no_deja_comprobante_ni_archivo(): void
    {
        $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());

        $mock = Mockery::mock(Filesystem::class);
        $mock->shouldReceive('put')->andReturn(false);
        $mock->shouldReceive('exists')->andReturn(false);
        $mock->shouldReceive('delete')->andReturn(true);

        Storage::shouldReceive('disk')->with('local')->andReturn($mock);

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => 'fallo-storage'])->assertStatus(422);

        $this->assertSame(0, ComprobanteFinancieroPrivado::query()->count());
    }

    #[Test]
    public function produccion_con_flag_true_bloquea_carga_y_consulta(): void
    {
        $this->periodoConNominaYBase();
        Config::set('bienestar.aportes.carga_comprobantes_habilitada', true);
        Config::set('bienestar.aportes.habilitado', true);
        $this->app['env'] = 'production';

        Sanctum::actingAs($this->directorio());

        $this->post('/api/directorio/documentos', [
            'periodo' => '2025-12',
            'tipo' => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            'archivo' => ComprobanteFinancieroPdfFactory::archivo(),
        ], ['Idempotency-Key' => 'prod-bloq'])->assertForbidden();

        $this->getJson('/api/directorio/aportes/periodos/2025-12')
            ->assertOk()
            ->assertJsonPath('data.acciones.cargar_comprobante', false);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}