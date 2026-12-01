<?php

namespace Tests\Feature;

use App\Models\ImportacionDescuento;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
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

        $historial = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones')->json('data');
        $versionAntigua = collect($historial)->firstWhere('total_nomina_clp', 75_000)['version'];
        $versionVigente = collect($historial)->firstWhere('es_vigente', true)['version'];

        $detAnt = $this->getJson("/api/directorio/aportes/periodos/2026-09/conciliaciones/{$versionAntigua}")
            ->assertOk()
            ->json('data.respaldo_nomina');
        $this->assertSame($id1, $detAnt['documento_id']);

        $detVig = $this->getJson("/api/directorio/aportes/periodos/2026-09/conciliaciones/{$versionVigente}")
            ->assertOk()
            ->json('data.respaldo_nomina');
        $this->assertSame($id2, $detVig['documento_id']);

        $down1 = $this->get("/api/directorio/documentos/{$id1}/descarga");
        $down1->assertOk();
        $this->assertSame(hash('sha256', $down1->streamedContent()), $sha1);

        $down2 = $this->get("/api/directorio/documentos/{$id2}/descarga");
        $down2->assertOk();
        $this->assertSame(hash('sha256', $down2->streamedContent()), $sha2);

        $this->assertSame($movAntes, MovimientoFinanciero::query()->count());
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'DOCUMENTO_DESCARGADO']);
    }

    #[Test]
    public function socio_recibe_403_y_base_salarial_bloqueada(): void
    {
        $this->periodoCon06Regularizada();
        BaseAporteRespaldoFactory::guardar(9400, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
        ]);
        $id = (int) ImportacionDescuento::query()->value('id');

        Sanctum::actingAs($this->socioUsuario());
        $this->get("/api/directorio/documentos/{$id}/descarga")->assertForbidden();

        Sanctum::actingAs($this->directorio());
        $this->get('/api/directorio/documentos/9400/descarga')->assertNotFound();
        $ruta = (new FuenteBaseAporteSynth)->rutaDocumento(9400);
        $this->assertTrue(Storage::disk('local')->exists($ruta));
    }

    #[Test]
    public function documento_ajeno_404_sin_sesion_401(): void
    {
        $this->getJson('/api/directorio/documentos/1/descarga')->assertUnauthorized();

        $this->periodoCon06Regularizada();
        $id = (int) ImportacionDescuento::query()->value('id');
        Sanctum::actingAs($this->socioUsuario());
        $this->get("/api/directorio/documentos/{$id}/descarga")->assertForbidden();

        $otro = User::query()->firstOrCreate(
            ['email' => 'otro.directorio@peralillo.demo'],
            ['name' => 'Otro', 'password' => bcrypt('x'), 'rol' => \App\Enums\RolUsuario::Directorio],
        );
        Sanctum::actingAs($otro);
        $this->get("/api/directorio/documentos/{$id}/descarga")->assertNotFound();
    }

    #[Test]
    public function comprobante_con_referencia_verificable_es_descargable(): void
    {
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        $this->get('/api/directorio/documentos/5400/descarga')->assertOk();
    }
}