<?php

namespace Tests\Feature;

use App\Models\M12BitacoraEvento;
use App\Models\Pago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M13DirectorioCartolaExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function directorio_exporta_cartola_y_descarga_con_m12(): void
    {
        $this->flujoPagoElena();

        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 1, 'ADMIN_COMITE');
        foreach ([
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'reportes.reporte.exportar',
        ] as $codigo) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'COMITE');
        }

        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        M11EscenarioSynth::ocuparCupo(1, $directorio->email, 'ADMIN_COMITE');
        $elena = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $anio = (int) now()->year;

        Sanctum::actingAs($directorio);
        $revision = $this->getJson("/api/directorio/socios/{$elena->id}/cartola/resumen?anio={$anio}")
            ->assertOk()
            ->json('data.revision_cartola');

        $crear = $this->postJson("/api/directorio/socios/{$elena->id}/reportes/cartola", [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => $anio,
            'secciones' => ['salud'],
            'revision_cartola' => $revision,
        ], ['Idempotency-Key' => 'dir-exp-1'])->assertCreated();

        $reporteId = $crear->json('data.reporte_id');
        $this->assertSame('LISTO', $crear->json('data.estado'));

        $this->get("/api/directorio/reportes/{$reporteId}/descarga")->assertOk();
        $this->assertTrue(
            M12BitacoraEvento::query()->where('accion', 'REPORTE_CARTOLA_DESCARGADO')->exists(),
        );

        DB::table('rol_permiso')
            ->where('politica_id', $politicaId)
            ->where('permiso_id', M11EscenarioSynth::idPermiso('reportes.reporte.exportar'))
            ->delete();

        $this->get("/api/directorio/reportes/{$reporteId}/descarga")->assertForbidden();
    }

    #[Test]
    public function socio_fuera_alcance_export_404(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'cartola.cartola.consultar', 'ASIGNADO');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'reportes.reporte.exportar', 'ASIGNADO');

        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        M11EscenarioSynth::ocuparCupo(7, $directorio->email, 'FUNCIONAL_REF');
        $camila = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/socios/{$camila->id}/reportes/cartola", [
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => now()->year,
            'secciones' => ['salud'],
            'revision_cartola' => 'x',
        ], ['Idempotency-Key' => 'dir-404'])->assertNotFound();
    }

    private function flujoPagoElena(): void
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

        Sanctum::actingAs($socioUser);
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 25_000,
            'prevision' => 'fonasa',
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar")->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-DIR-EXP',
            'fecha_pago' => now()->toDateString(),
            'monto' => 25_000,
        ])->assertOk();

        $this->assertNotNull(Pago::query()->whereHas('solicitud', fn ($q) => $q->where('folio', $folio))->first());
    }
}