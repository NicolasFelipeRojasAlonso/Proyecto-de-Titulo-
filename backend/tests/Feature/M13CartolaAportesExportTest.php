<?php

namespace Tests\Feature;

use App\Enums\EstadoReporteSocio;
use App\Jobs\GenerarReporteCartolaSocioJob;
use App\Models\PeriodoAporte;
use App\Models\ReporteSocioSolicitud;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\CartolaSocioXlsxAssert;
use Tests\TestCase;

class M13CartolaAportesExportTest extends TestCase
{
    use EscenarioCon09Trait;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->crearTrioSociosDemo();
    }

    #[Test]
    public function xlsx_incluye_aportes_publicados_con09(): void
    {
        $this->periodoCon06Regularizada();
        $s02 = User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($s02);

        $revSalud = $this->getJson('/api/socio/cartola/resumen?anio=2026')->json('data.revision_cartola');
        $revAportes = $this->getJson('/api/socio/cartola/aportes?anio=2026&page=1')->json('meta.revision_cartola');

        $id = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => 2026,
            'secciones' => ['salud', 'aportes'],
            'revision_cartola' => $revSalud,
            'revision_cartola_aportes' => $revAportes,
        ], ['Idempotency-Key' => 'exp-ap-1'])->assertCreated()->json('data.reporte_id');

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $id)->firstOrFail();
        $hoja = IOFactory::load(Storage::disk('local')->path($solicitud->archivo_ruta))->getSheetByName('Aportes');
        $fila = CartolaSocioXlsxAssert::filaDatosTrasEncabezado($hoja, 'Estado publicación');
        $this->assertSame('2026-09', $hoja->getCell('A'.$fila)->getValue());
        $this->assertSame(35000, (int) $hoja->getCell('B'.$fila)->getValue());
    }

    #[Test]
    public function reconfirmacion_invalida_solicitud_con_revision_anterior(): void
    {
        $this->periodoCon06Regularizada();
        $s02 = User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($s02);

        $revAportes = $this->getJson('/api/socio/cartola/aportes?anio=2026&page=1')->json('meta.revision_cartola');

        Queue::fake();
        $id = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => 2026,
            'secciones' => ['aportes'],
            'revision_cartola_aportes' => $revAportes,
        ], ['Idempotency-Key' => 'exp-reconf'])->assertCreated()->json('data.reporte_id');

        PeriodoAporte::query()->whereYear('periodo', 2026)->whereMonth('periodo', 9)->increment('version_vigente');

        Sanctum::actingAs($s02);
        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $id)->firstOrFail();
        (new GenerarReporteCartolaSocioJob($solicitud->id))->handle(
            app(\App\Services\M13\GenerarXlsxCartolaSocioService::class),
            app(\App\Services\M13\ReporteCartolaSocioRevisionService::class),
            app(\App\Services\M13\M13ReporteAuditoriaRegistro::class),
            app(\App\Services\M15\M15CartolaReporteListoAvisoService::class),
        );

        $solicitud->refresh();
        $this->assertSame(EstadoReporteSocio::CambioDatos, $solicitud->estado);
        $this->assertSame('CAMBIO_DATOS', $solicitud->resultado_codigo);

        $this->get('/api/socio/reportes/'.$id.'/descarga')->assertStatus(409);
    }
}