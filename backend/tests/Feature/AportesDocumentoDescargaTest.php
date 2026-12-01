<?php

namespace Tests\Feature;

use App\Models\ImportacionDescuento;
use App\Policies\ImportacionDescuentoPolicy;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Services\Aportes\TipoDocumentoAporteDescargable;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesDocumentoDescargaTest extends TestCase
{
    use EscenarioCon09Trait;
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->crearTrioSociosDemo();
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function socioUsuario(): User
    {
        return User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
    }

    private function archivoTemporal(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        return new UploadedFile($ruta, 'nomina.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function urlDescarga(int $id, ?string $tipo = null): string
    {
        $base = "/api/directorio/documentos/{$id}/descarga";
        if ($tipo === null) {
            return $base;
        }

        return $base.'?tipo='.urlencode($tipo);
    }

    #[Test]
    public function sustitucion_permite_descargar_excel_historico_y_vigente_distinto(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        $id1 = (int) $ctx['importacion_id'];
        $sha1 = ImportacionDescuento::query()->findOrFail($id1)->sha256_archivo;
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        $movAntes = MovimientoFinanciero::query()->count();

        Sanctum::actingAs($this->directorio());
        $id2 = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2026-09',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $this->archivoTemporal([
                NominaXlsxFactory::filaValida('12.345.678-5', 41_000),
                NominaXlsxFactory::filaValida('15.678.901-1', 39_000),
            ]),
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/validar")->assertOk();
        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/confirmar", [
            'version_esperada' => $v,
            'reemplaza_importacion_id' => $id1,
            'motivo' => 'Certificación',
        ], ['Idempotency-Key' => 'desc-sust'])->assertOk();

        $sha2 = ImportacionDescuento::query()->findOrFail($id2)->sha256_archivo;
        $this->assertNotSame($sha1, $sha2);

        $tipo = TipoDocumentoAporteDescargable::NOMINA_XLSX;
        $historial = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones')->json('data');
        $versionAntigua = collect($historial)->firstWhere('total_nomina_clp', 75_000)['version'];
        $versionVigente = collect($historial)->firstWhere('es_vigente', true)['version'];

        $detAnt = $this->getJson("/api/directorio/aportes/periodos/2026-09/conciliaciones/{$versionAntigua}")
            ->assertOk()
            ->json('data.respaldo_nomina');
        $this->assertSame($id1, $detAnt['documento_id']);
        $this->assertSame($tipo, $detAnt['tipo']);

        $detVig = $this->getJson("/api/directorio/aportes/periodos/2026-09/conciliaciones/{$versionVigente}")
            ->assertOk()
            ->json('data.respaldo_nomina');
        $this->assertSame($id2, $detVig['documento_id']);
        $this->assertSame($tipo, $detVig['tipo']);

        $down1 = $this->get($this->urlDescarga($id1, $tipo));
        $down1->assertOk();
        $this->assertSame(hash('sha256', $down1->streamedContent()), $sha1);

        $down2 = $this->get($this->urlDescarga($id2, $tipo));
        $down2->assertOk();
        $this->assertSame(hash('sha256', $down2->streamedContent()), $sha2);

        $this->assertSame($movAntes, MovimientoFinanciero::query()->count());
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'DOCUMENTO_DESCARGADO']);
    }

    #[Test]
    public function colision_id_nomina_y_comprobante_resuelve_por_tipo(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        $id = (int) $ctx['importacion_id'];
        ComprobantePrivadoFactory::guardar($id);

        Sanctum::actingAs($this->directorio());
        $sha = ImportacionDescuento::query()->findOrFail($id)->sha256_archivo;

        $tipo = TipoDocumentoAporteDescargable::NOMINA_XLSX;
        $det = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$ctx['version_regularizada'])
            ->assertOk()
            ->json('data');
        $this->assertSame($id, $det['respaldo_nomina']['documento_id']);
        $this->assertSame($tipo, $det['respaldo_nomina']['tipo']);
        $this->assertSame([], $det['respaldos_financieros']);

        $down = $this->get($this->urlDescarga($id, $tipo));
        $down->assertOk();
        $this->assertSame($sha, hash('sha256', $down->streamedContent()));
        $this->assertStringNotContainsString('COMPROBANTE_ABONO_DEMO', $down->streamedContent());

        $this->get($this->urlDescarga($id))->assertNotFound();
        $this->get($this->urlDescarga($id, 'COMPROBANTE_FINANCIERO'))->assertNotFound();

        $ajeno = User::query()->firstOrCreate(
            ['email' => 'ajeno.directorio@peralillo.demo'],
            ['name' => 'Ajeno', 'password' => bcrypt('x'), 'rol' => \App\Enums\RolUsuario::Directorio],
        );
        Sanctum::actingAs($ajeno);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('id', $ajeno->id);
        $imp = ImportacionDescuento::query()->findOrFail($id);
        $this->assertNotSame((int) $imp->cargado_por, (int) $ajeno->id);
        $this->assertFalse((new ImportacionDescuentoPolicy)->view($ajeno, $imp));
        $this->get($this->urlDescarga($id, $tipo))->assertNotFound();
        $detAjeno = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$ctx['version_regularizada'])
            ->assertOk()
            ->json('data');
        $this->assertNull($detAjeno['respaldo_nomina']);
    }

    #[Test]
    public function socio_recibe_403_y_base_salarial_bloqueada(): void
    {
        $this->periodoCon06Regularizada();
        BaseAporteRespaldoFactory::guardar(9400, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
        ]);
        $id = (int) ImportacionDescuento::query()->value('id');
        $tipo = TipoDocumentoAporteDescargable::NOMINA_XLSX;

        Sanctum::actingAs($this->socioUsuario());
        $this->get($this->urlDescarga($id, $tipo))->assertForbidden();

        Sanctum::actingAs($this->directorio());
        $this->get($this->urlDescarga(9400, $tipo))->assertNotFound();
        $ruta = (new FuenteBaseAporteSynth)->rutaDocumento(9400);
        $this->assertTrue(Storage::disk('local')->exists($ruta));
    }

    #[Test]
    public function documento_ajeno_404_sin_sesion_401(): void
    {
        $tipo = TipoDocumentoAporteDescargable::NOMINA_XLSX;
        $this->getJson($this->urlDescarga(1, $tipo))->assertUnauthorized();

        $this->periodoCon06Regularizada();
        $id = (int) ImportacionDescuento::query()->value('id');
        Sanctum::actingAs($this->socioUsuario());
        $this->get($this->urlDescarga($id, $tipo))->assertForbidden();

        $otro = User::query()->firstOrCreate(
            ['email' => 'otro.directorio@peralillo.demo'],
            ['name' => 'Otro', 'password' => bcrypt('x'), 'rol' => \App\Enums\RolUsuario::Directorio],
        );
        Sanctum::actingAs($otro);
        $this->get($this->urlDescarga($id, $tipo))->assertNotFound();
    }

    #[Test]
    public function comprobante_json_interno_no_se_ofrece_como_adjunto(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        $this->get($this->urlDescarga(5400, TipoDocumentoAporteDescargable::NOMINA_XLSX))->assertNotFound();
        $this->get($this->urlDescarga(5400, 'COMPROBANTE_FINANCIERO'))->assertNotFound();
        $det = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$ctx['version_regularizada'])
            ->assertOk()
            ->json('data');
        $this->assertSame([], $det['respaldos_financieros']);
    }
}