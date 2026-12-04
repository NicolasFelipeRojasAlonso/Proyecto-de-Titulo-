<?php

namespace Tests\Feature;

use App\Jobs\GenerarReporteCartolaSocioJob;
use App\Models\ReporteSocioSolicitud;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\CartolaSocioXlsxAssert;
use Tests\TestCase;

class M13CartolaExportCon09Test extends TestCase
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
    public function con09_export_salud_y_aportes_en_revision_sin_terceros(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        $directorio = $this->directorioCon09();
        Sanctum::actingAs($directorio);
        \Tests\Support\ComprobantePrivadoFactory::guardar(5600);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", [
            'version_esperada' => $ctx['version_regularizada'],
            'motivo' => 'CON-09 export',
            'documento_id' => 5600,
            'fecha_efectiva' => '2026-10-11',
        ], ['Idempotency-Key' => 'con09-exp'])->assertCreated();

        $maria = User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
        $crear = app(\App\Services\Reembolso\CrearSolicitudReembolsoService::class);
        $workflow = app(\App\Services\Reembolso\SolicitudWorkflowService::class);
        $solicitud = $crear->ejecutar(
            $maria,
            'medicamentos',
            now()->subDays(5)->toDateString(),
            12_500,
            'fonasa',
            [
                ['tipo_requisito' => 'Receta médica', 'archivo' => \Illuminate\Http\UploadedFile::fake()->create('r.pdf', 40)],
                ['tipo_requisito' => 'Boleta', 'archivo' => \Illuminate\Http\UploadedFile::fake()->create('b.pdf', 40)],
            ],
        );
        $workflow->aprobar($solicitud, $directorio);
        $workflow->registrarPago($solicitud->fresh(['socio']), $directorio, 'transferencia', 'T', now()->subDays(2)->toDateString(), 12_500);

        Sanctum::actingAs($maria);
        $this->assertNotNull($maria->fresh()->socio);

        $revSalud = $this->getJson('/api/socio/cartola/resumen?anio=2026')->assertOk()->json('data.revision_cartola');
        $revAportes = $this->getJson('/api/socio/cartola/aportes?anio=2026&page=1')->assertOk()->json('meta.revision_cartola');

        $reporteId = $this->postJson('/api/socio/reportes', [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => 2026,
            'secciones' => ['salud', 'aportes'],
            'revision_cartola' => $revSalud,
            'revision_cartola_aportes' => $revAportes,
        ], ['Idempotency-Key' => 'con09-xlsx'])->assertCreated()->json('data.reporte_id');

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $reporteId)->firstOrFail();
        (new GenerarReporteCartolaSocioJob($solicitud->id))->handle(
            app(\App\Services\M13\GenerarXlsxCartolaSocioService::class),
            app(\App\Services\M13\ReporteCartolaSocioRevisionService::class),
            app(\App\Services\M13\M13ReporteAuditoriaRegistro::class),
            app(\App\Services\M15\M15CartolaReporteListoAvisoService::class),
        );

        $libro = IOFactory::load(Storage::disk('local')->path($solicitud->fresh()->archivo_ruta));
        $aportes = $libro->getSheetByName('Aportes');
        $salud = $libro->getSheetByName('Salud');
        $filaAp = CartolaSocioXlsxAssert::filaDatosTrasEncabezado($aportes, 'Estado publicación');
        $this->assertSame('En revisión', $aportes->getCell('D'.$filaAp)->getValue());
        $this->assertSame(35_000, (int) $aportes->getCell('C'.$filaAp)->getValue());
        $this->assertNull($aportes->getCell('B'.$filaAp)->getValue());
        $this->assertNotSame(40_000, (int) ($aportes->getCell('C'.$filaAp)->getValue() ?: 0));

        $this->assertGreaterThan(0, CartolaSocioXlsxAssert::primeraFilaConMontoEnColumna($salud, 'E', 12_500));
    }
}