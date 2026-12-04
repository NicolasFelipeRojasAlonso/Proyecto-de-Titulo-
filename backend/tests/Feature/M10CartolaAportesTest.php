<?php

namespace Tests\Feature;

use App\Models\PeriodoAporte;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\TestCase;

class M10CartolaAportesTest extends TestCase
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

    private function socioS02(): User
    {
        return User::query()->where('email', 'maria.rechazo@ejemplo.cl')->firstOrFail();
    }

    private function socioOtro(): User
    {
        return User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
    }

    #[Test]
    public function cp09_s02_publicado_revision_y_reconfirmacion(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->socioS02());

        $publicado = $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=9')->assertOk();
        $fila = collect($publicado->json('data'))->firstWhere('periodo', '2026-09');
        $this->assertSame('PUBLICADO', $fila['estado_cartola']);
        $this->assertNotNull($fila['monto_propio_clp']);

        Sanctum::actingAs($this->directorioCon09());
        ComprobantePrivadoFactory::guardar(5600);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", [
            'version_esperada' => $ctx['version_regularizada'],
            'motivo' => 'CON-09 cartola',
            'documento_id' => 5600,
            'fecha_efectiva' => '2026-10-11',
        ], ['Idempotency-Key' => 'cart-rev'])->assertCreated();

        Sanctum::actingAs($this->socioS02());
        $revision = $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=9')->assertOk();
        $filaRev = collect($revision->json('data'))->firstWhere('periodo', '2026-09');
        $this->assertSame('EN_REVISION', $filaRev['estado_cartola']);
        $this->assertSame('En revisión', $filaRev['estado_etiqueta']);
        $this->assertNull($filaRev['monto_propio_clp']);
        $this->assertNotNull($filaRev['monto_ultimo_publicado_clp']);

        Sanctum::actingAs($this->directorioCon09());
        $vReverso = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/previsualizar', [
            'version_esperada' => $vReverso,
        ])->assertOk();
        $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/confirmar', [
            'version_esperada' => $vReverso,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'cart-reconf'])->assertCreated();

        Sanctum::actingAs($this->socioS02());
        $nuevo = $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=9')->assertOk();
        $filaNueva = collect($nuevo->json('data'))->firstWhere('periodo', '2026-09');
        $this->assertSame('PUBLICADO', $filaNueva['estado_cartola']);
        $this->assertNotNull($filaNueva['monto_propio_clp']);
        $this->assertGreaterThan(
            (int) $filaRev['version_publicada'],
            (int) $filaNueva['version_publicada'],
        );
    }

    #[Test]
    public function solo_propio_resultado_y_sin_campos_privados(): void
    {
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->socioS02());
        $s02 = $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=9')->assertOk()->json('data.0.monto_propio_clp');

        Sanctum::actingAs($this->socioOtro());
        $s01 = $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=9')->assertOk()->json('data.0.monto_propio_clp');
        $this->assertNotSame($s02, $s01);

        $json = json_encode($this->getJson('/api/socio/cartola/aportes?anio=2026')->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('sueldo', $json);
        $this->assertStringNotContainsString('huella', $json);
        $this->assertStringNotContainsString('private/', $json);
        $this->assertStringNotContainsString('total_nomina', $json);
    }

    #[Test]
    public function periodo_sin_publicacion(): void
    {
        PeriodoAporte::query()->firstOrCreate(
            ['periodo' => '2026-08-01'],
            ['estado' => 'ABIERTO', 'version_vigente' => 0],
        );
        Sanctum::actingAs($this->socioS02());
        $this->getJson('/api/socio/cartola/aportes?anio=2026&mes=8')
            ->assertOk()
            ->assertJsonFragment(['estado_cartola' => 'SIN_PUBLICACION']);
    }

    #[Test]
    public function revision_obsoleta_devuelve_409(): void
    {
        $this->periodoCon06Regularizada();
        PeriodoAporte::query()->firstOrCreate(
            ['periodo' => '2026-08-01'],
            ['estado' => 'ABIERTO', 'version_vigente' => 0],
        );
        Sanctum::actingAs($this->socioS02());
        $primera = $this->getJson('/api/socio/cartola/aportes?anio=2026&page=1&per_page=1')->assertOk();
        $rev = $primera->json('meta.revision_cartola');
        $this->assertNotEmpty($rev);

        PeriodoAporte::query()
            ->whereYear('periodo', 2026)
            ->whereMonth('periodo', 9)
            ->increment('version_vigente');

        $nuevaRev = $this->getJson('/api/socio/cartola/aportes?anio=2026&page=1&per_page=1')->assertOk()->json('meta.revision_cartola');
        $this->assertNotSame($rev, $nuevaRev);

        $this->getJson('/api/socio/cartola/aportes?anio=2026&page=2&per_page=1&revision_cartola='.urlencode((string) $rev))
            ->assertStatus(409)
            ->assertJsonFragment(['code' => 'CARTOLA_ACTUALIZADA']);
    }
}