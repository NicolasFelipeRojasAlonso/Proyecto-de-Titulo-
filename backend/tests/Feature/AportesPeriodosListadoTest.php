<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\EscenarioCon09Trait;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesPeriodosListadoTest extends TestCase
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

    private function archivoTemporal(array $filas, string $periodo = '2026-08'): UploadedFile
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

    private function periodo202608Conciliada(): void
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([
            NominaXlsxFactory::filaValida('12.345.678-5', 72_000),
        ]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2026-08',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-list-08'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9380, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
        ], ['criterio_corte' => '2026-08-31']);
        $this->postJson('/api/directorio/aportes/periodos/2026-08/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9380,
        ], ['Idempotency-Key' => 'base-list-08'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-08')->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5380);
        $this->postJson('/api/directorio/aportes/periodos/2026-08/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5380,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-09-01',
            'monto_clp' => 72_000,
            'referencia' => 'ABONO-LIST-08',
        ], ['Idempotency-Key' => 'abono-list-08'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-08')->json('data.periodo_version_vigente');

        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-08/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson('/api/directorio/aportes/periodos/2026-08/conciliaciones/confirmar', [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-list-08'])->assertCreated();
    }

    #[Test]
    public function cu_01_lista_ordenada_y_rango_inclusivo(): void
    {
        $this->periodo202608Conciliada();
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $json = $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2026-08&periodo_hasta=2026-09')
            ->assertOk();
        $periodos = collect($json->json('data'))->pluck('periodo');
        $this->assertSame(['2026-09', '2026-08'], $periodos->all());
        $this->assertTrue($periodos->contains('2026-08'));
        $this->assertTrue($periodos->contains('2026-09'));
    }

    #[Test]
    public function cu_01_filtro_estado_vigente(): void
    {
        $this->periodo202608Conciliada();
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $json = $this->getJson('/api/directorio/aportes/periodos?estado='.EstadoConciliacionAporte::Regularizada->value)
            ->assertOk();
        $this->assertCount(1, $json->json('data'));
        $this->assertSame('2026-09', $json->json('data.0.periodo'));
        $this->assertSame(EstadoConciliacionAporte::Regularizada->value, $json->json('data.0.estado'));
    }

    #[Test]
    public function cu_01_paginacion_y_lista_vacia(): void
    {
        $this->periodo202608Conciliada();
        $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $json = $this->getJson('/api/directorio/aportes/periodos?per_page=1&page=1')->assertOk();
        $this->assertSame(1, $json->json('meta.per_page'));
        $this->assertSame(1, count($json->json('data')));
        $this->assertGreaterThanOrEqual(2, $json->json('meta.total'));

        $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2099-01&periodo_hasta=2099-12')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function cu_01_filtros_invalidos_422(): void
    {
        Sanctum::actingAs($this->directorio());

        $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2026-13')
            ->assertStatus(422);
        $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2026-09&periodo_hasta=2026-01')
            ->assertStatus(422)
            ->assertJsonPath('message', 'El rango de períodos es inválido (desde posterior a hasta).');
        $this->getJson('/api/directorio/aportes/periodos?estado=INVENTADO')
            ->assertStatus(422);
        $this->getJson('/api/directorio/aportes/periodos?per_page=0')
            ->assertStatus(422);
    }

    #[Test]
    public function cu_01_periodo_sin_abono_diferencia_null(): void
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 10_000)], '2026-07');
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2026-07',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-list-07'])->assertOk();

        $fila = $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2026-07&periodo_hasta=2026-07')
            ->assertOk()
            ->json('data.0');
        $this->assertTrue($fila['snapshot_disponible']);
        $this->assertNull($fila['diferencia_global_clp']);
        $this->assertSame(0, $fila['total_abono_clp']);
    }

    #[Test]
    public function cu_01_periodo_sin_snapshot_no_inventa_datos(): void
    {
        PeriodoAporte::query()->firstOrCreate(
            ['periodo' => Carbon::createFromFormat('Y-m-d', '2026-01-01')->startOfDay()],
            ['version_vigente' => 0],
        );

        Sanctum::actingAs($this->directorio());
        $resp = $this->getJson('/api/directorio/aportes/periodos?periodo_desde=2026-01&periodo_hasta=2026-01')
            ->assertOk();
        $this->assertSame(1, $resp->json('meta.total'));
        $fila = $resp->json('data.0');

        $this->assertFalse($fila['snapshot_disponible']);
        $this->assertNull($fila['estado']);
        $this->assertNull($fila['total_nomina_clp']);
        $this->assertNull($fila['diferencia_global_clp']);
    }

    #[Test]
    public function cu_01_socio_sin_listado_403(): void
    {
        Sanctum::actingAs($this->socioUsuario());
        $this->getJson('/api/directorio/aportes/periodos')->assertForbidden();
    }

    #[Test]
    public function cu_01_respuesta_sin_datos_sensibles(): void
    {
        $this->periodo202608Conciliada();
        Sanctum::actingAs($this->directorio());

        $json = $this->getJson('/api/directorio/aportes/periodos')->assertOk();
        $encoded = json_encode($json->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('private/', $encoded);
        $this->assertStringNotContainsString('sueldo', $encoded);
        $this->assertStringNotContainsString('cuenta_id', $encoded);
        $this->assertStringNotContainsString('referencia_normalizada', $encoded);
    }
}