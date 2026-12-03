<?php

namespace Tests\Feature;

use App\Enums\EstadoReporteSocio;
use App\Jobs\GenerarReporteCartolaSocioJob;
use App\Models\M12BitacoraEvento;
use App\Models\Pago;
use App\Models\ReporteSocioSolicitud;
use App\Models\User;
use App\Services\M13\GenerarXlsxCartolaSocioService;
use App\Services\M13\M13ReporteAuditoriaRegistro;
use App\Services\M13\ReporteCartolaSocioRevisionService;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M13CartolaSaludExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function export_salud_xlsx_contenido_y_auditoria(): void
    {
        $this->flujoPagoElenaReferenciaCeros();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);

        $rev = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola');

        $crear = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'exp-salud-1'])->assertCreated();

        $id = $crear->json('data.reporte_id');
        $this->assertSame('LISTO', $crear->json('data.estado'));

        $descarga = $this->get('/api/socio/reportes/'.$id.'/descarga')->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $descarga->headers->get('content-type'));

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $id)->firstOrFail();
        $ruta = Storage::disk('local')->path($solicitud->archivo_ruta);
        $hoja = IOFactory::load($ruta)->getSheetByName('Salud');
        $this->assertSame(150000, (int) $hoja->getCell('B3')->getValue());
        $this->assertSame('000765', $hoja->getCell('D12')->getValue());
        $this->assertSame(18000, (int) $hoja->getCell('E12')->getValue());
        $this->assertSame(18000, (int) $hoja->getCell('B8')->getValue());
        $this->assertSame(18000, (int) $hoja->getCell('B9')->getValue());

        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'REPORTE_CARTOLA_SOLICITADO')->count());
        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'REPORTE_CARTOLA_GENERADO')->count());
        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'REPORTE_CARTOLA_DESCARGADO')->count());
    }

    #[Test]
    public function idempotencia_misma_clave(): void
    {
        $this->flujoPagoElenaReferenciaCeros();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);
        $rev = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola');

        $uno = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'idem-exp'])->assertCreated()->json('data.reporte_id');

        $dos = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'idem-exp'])->assertOk()->json('data.reporte_id');

        $this->assertSame($uno, $dos);
        $this->assertSame(1, ReporteSocioSolicitud::query()->count());
    }

    #[Test]
    public function revision_obsoleta_al_solicitar(): void
    {
        $this->flujoPagoElenaReferenciaCeros();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);
        $rev = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola');

        $this->avanzarRevisionSalud();

        $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'exp-obs'])
            ->assertStatus(409)
            ->assertJsonFragment(['code' => 'CARTOLA_ACTUALIZADA']);
    }

    #[Test]
    public function cambio_datos_si_revision_mutó_en_cola(): void
    {
        $this->flujoPagoElenaReferenciaCeros();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = $elena->socio;
        Sanctum::actingAs($elena);
        $rev = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola');

        Queue::fake();

        $id = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'exp-cola'])->assertCreated()->json('data.reporte_id');

        $this->avanzarRevisionSalud();

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $id)->firstOrFail();
        $job = new GenerarReporteCartolaSocioJob($solicitud->id);
        $job->handle(
            app(GenerarXlsxCartolaSocioService::class),
            app(ReporteCartolaSocioRevisionService::class),
            app(M13ReporteAuditoriaRegistro::class),
            app(\App\Services\M15\M15CartolaReporteListoAvisoService::class),
        );

        $solicitud->refresh();
        $this->assertSame(EstadoReporteSocio::CambioDatos, $solicitud->estado);
        $this->assertSame('CAMBIO_DATOS', $solicitud->resultado_codigo);
    }

    #[Test]
    public function otro_socio_no_descarga(): void
    {
        $this->flujoPagoElenaReferenciaCeros();
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($elena);
        $rev = $this->getJson('/api/socio/cartola/resumen?anio='.now()->year)->json('data.revision_cartola');
        $id = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => $rev,
        ], ['Idempotency-Key' => 'exp-ajeno'])->assertCreated()->json('data.reporte_id');

        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $this->getJson('/api/socio/reportes/'.$id)->assertNotFound();
        $this->get('/api/socio/reportes/'.$id.'/descarga')->assertNotFound();
    }

    private function avanzarRevisionSalud(): void
    {
        $pago = Pago::query()->firstOrFail();
        DB::table('pagos')->where('id', $pago->id)->update([
            'updated_at' => now()->addMinutes(10),
        ]);
    }

    private function flujoPagoElenaReferenciaCeros(): void
    {
        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($elena);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 18000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => '000765',
            'fecha_pago' => now()->toDateString(),
            'monto' => 18000,
        ])->assertOk();
    }
}