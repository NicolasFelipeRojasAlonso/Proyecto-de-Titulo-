<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Enums\TipoRegularizacionAporte;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\TestCase;

class AportesConciliacionHistorialTest extends TestCase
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

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    #[Test]
    public function con_09_historial_conserva_snapshot_y_refleja_reverso(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $antes = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$ctx['version_regularizada'])
            ->assertOk()
            ->json('data');
        $this->assertSame(EstadoConciliacionAporte::Regularizada->value, $antes['estado']);
        $this->assertSame(33_000, $antes['total_directos_clp']);
        $s02Antes = collect($antes['socios'])->firstWhere('socio_id', $ctx['soc_s02']);
        $this->assertSame(EstadoIndividualConciliacion::AlDia->value, $s02Antes['estado']);

        ComprobantePrivadoFactory::guardar(5600);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", [
            'version_esperada' => $ctx['version_regularizada'],
            'motivo' => 'CON-09 reverso',
            'documento_id' => 5600,
            'fecha_efectiva' => '2026-10-11',
        ], ['Idempotency-Key' => 'hist-rev'])->assertCreated();

        $vReverso = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        $pendiente = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$vReverso)
            ->assertOk()
            ->json('data');
        $this->assertSame('pendiente', $pendiente['evaluacion_individual']);
        $this->assertSame(32_000, $pendiente['total_directos_clp']);
        $this->assertCount(0, $pendiente['socios']);

        $reversos = collect($pendiente['regularizaciones'])->where('tipo', TipoRegularizacionAporte::Reverso->value);
        $this->assertCount(1, $reversos);
        $this->assertSame(1_000, $reversos->first()['monto_clp']);
        $this->assertSame($ctx['reg_s02_id'], $reversos->first()['corrige_id']);

        $despues = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/'.$ctx['version_regularizada'])
            ->assertOk()
            ->json('data');
        $this->assertSame(33_000, $despues['total_directos_clp']);
        $this->assertSame(EstadoConciliacionAporte::Regularizada->value, $despues['estado']);

        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/previsualizar', [
            'version_esperada' => $vReverso,
        ])->assertOk();
        $s02 = collect($prev->json('data.socios'))->firstWhere('socio_id', $ctx['soc_s02']);
        $this->assertSame(-1_000, $s02['brecha_clp']);
    }

    #[Test]
    public function listado_paginado_y_sin_datos_sensibles(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $json = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones?per_page=3&page=1')
            ->assertOk();
        $this->assertGreaterThanOrEqual(3, $json->json('meta.total'));
        $this->assertTrue(collect($json->json('data'))->contains(fn ($f) => $f['es_vigente'] === true));
        $encoded = json_encode($json->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('sueldo_base', $encoded);
        $this->assertStringNotContainsString('private/', $encoded);
        $this->assertStringNotContainsString('referencia_normalizada', $encoded);
    }

    #[Test]
    public function version_inexistente_404(): void
    {
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/99999')->assertNotFound();
    }

    #[Test]
    public function socio_sin_historial_403(): void
    {
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->socioUsuario());
        $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones')->assertForbidden();
    }

    #[Test]
    public function version_ajena_al_periodo_solicitado_404(): void
    {
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        $this->getJson('/api/directorio/aportes/periodos/2025-01/conciliaciones/5')->assertNotFound();
    }
}