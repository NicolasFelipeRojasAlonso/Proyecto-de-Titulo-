<?php

namespace Tests\Feature;

use App\Enums\EstadoImportacionDescuento;
use App\Models\AporteEvento;
use App\Models\BaseAportePeriodo;
use App\Models\BaseAporteSocio;
use App\Models\CupoMovimiento;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesBasePeriodoTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    private const FUENTE = FuenteBaseAporteSynth::CODIGO;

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

    private function archivoTemporal(array $filas): UploadedFile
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

    /** @return array{importacion_id: int, version_vigente: int} */
    private function periodoConNominaConfirmada(): array
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 15_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $confirmada = $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'confirm-test-base'])
            ->assertOk()
            ->json('data');

        return [
            'importacion_id' => $id,
            'version_vigente' => (int) $confirmada['periodo_version_vigente'],
        ];
    }

  /** @param list<array<string, mixed>> $registros */
    private function registrarBase(array $registros, int $versionEsperada, int $documentoId = 9001, string $clave = 'base-demo-1'): \Illuminate\Testing\TestResponse
    {
        BaseAporteRespaldoFactory::guardar($documentoId, $registros);

        Sanctum::actingAs($this->directorio());

        return $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $versionEsperada,
            'fuente_ref' => self::FUENTE,
            'documento_id' => $documentoId,
        ], ['Idempotency-Key' => $clave]);
    }

    #[Test]
    public function base_ficticia_375_000_calcula_esperado_15_000(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $resp = $this->registrarBase([
            [
                'run' => '12.345.678-5',
                'condicion' => 'OBLIGADO',
                'sueldo_base_clp' => 375_000,
                'vigencia_ref' => 'VIG-DEMO',
                'autorizacion_ref' => 'AUT-47',
            ],
        ], $ctx['version_vigente'])->assertCreated();

        $json = $resp->json('data');
        $this->assertSame('VERIFICADA', $json['estado']);
        $this->assertSame(15_000, $json['socios'][0]['esperado_clp']);
        $this->assertSame(2, $json['periodo_version_vigente']);

        $fila = BaseAporteSocio::query()->firstOrFail();
        $this->assertSame(375_000, $fila->sueldo_base_clp);
        $this->assertSame(15_000, $fila->esperado_clp);

        $publico = $resp->getContent();
        $this->assertStringNotContainsString('375000', $publico);

        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'BASE_REGISTRADA']);
    }

    #[Test]
    public function base_ausente_deja_socio_pendiente(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $resp = $this->registrarBase([
            [
                'run' => '12.345.678-5',
                'condicion' => 'OBLIGADO',
            ],
        ], $ctx['version_vigente'], 9002, 'base-ausente')->assertCreated();

        $this->assertSame('INCOMPLETA', $resp->json('data.estado'));
        $this->assertSame('PENDIENTE', $resp->json('data.socios.0.condicion'));
        $this->assertNull($resp->json('data.socios.0.esperado_clp'));
    }

    #[Test]
    public function exencion_respaldada_registra_esperado_cero(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $resp = $this->registrarBase([
            [
                'run' => '12.345.678-5',
                'condicion' => 'EXENTO',
                'causal_ref' => 'LICENCIA_SIN_GOCE',
                'autorizacion_ref' => 'AUT-EX-1',
            ],
        ], $ctx['version_vigente'], 9003, 'base-exento')->assertCreated();

        $this->assertSame(0, $resp->json('data.socios.0.esperado_clp'));
        $this->assertSame('EXENTO', $resp->json('data.socios.0.condicion'));
        $this->assertSame('VERIFICADA', $resp->json('data.estado'));
    }

    #[Test]
    public function fraccion_sin_politica_deja_calculo_pendiente(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $resp = $this->registrarBase([
            [
                'run' => '12.345.678-5',
                'condicion' => 'OBLIGADO',
                'sueldo_base_clp' => 375_001,
                'autorizacion_ref' => 'AUT-47',
            ],
        ], $ctx['version_vigente'], 9004, 'base-fraccion')->assertCreated();

        $this->assertSame('INCOMPLETA', $resp->json('data.estado'));
        $this->assertSame('OBLIGADO', $resp->json('data.socios.0.condicion'));
        $this->assertNull($resp->json('data.socios.0.esperado_clp'));
    }

    #[Test]
    public function version_obsoleta_rechaza_con_409(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        BaseAporteRespaldoFactory::guardar(9005, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => 0,
            'fuente_ref' => self::FUENTE,
            'documento_id' => 9005,
        ], ['Idempotency-Key' => 'base-version'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'VERSION_OBSOLETA');

        $this->assertDatabaseCount('bases_aporte_periodo', 0);
    }

    #[Test]
    public function socio_no_registra_base(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        BaseAporteRespaldoFactory::guardar(9006, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        Sanctum::actingAs($this->socioUsuario());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $ctx['version_vigente'],
            'fuente_ref' => self::FUENTE,
            'documento_id' => 9006,
        ], ['Idempotency-Key' => 'base-socio'])->assertForbidden();
    }

    #[Test]
    public function reintento_idempotente_no_duplica_filas(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $payload = [
            'version_esperada' => $ctx['version_vigente'],
            'fuente_ref' => self::FUENTE,
            'documento_id' => 9007,
        ];
        BaseAporteRespaldoFactory::guardar(9007, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', $payload, [
            'Idempotency-Key' => 'reintento-base',
        ])->assertCreated();

        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', $payload, [
            'Idempotency-Key' => 'reintento-base',
        ])->assertCreated()
            ->assertJsonPath('data.socios.0.esperado_clp', 15_000);

        $this->assertSame(1, BaseAportePeriodo::query()->count());
        $this->assertSame(1, BaseAporteSocio::query()->count());
    }

    #[Test]
    public function registrar_base_no_altera_lote_confirmado_ni_caja(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $importacionAntes = ImportacionDescuento::query()->findOrFail($ctx['importacion_id']);

        $this->registrarBase([
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ], $ctx['version_vigente'], 9008, 'base-sin-caja')->assertCreated();

        $importacionDespues = ImportacionDescuento::query()->findOrFail($ctx['importacion_id']);
        $this->assertSame(EstadoImportacionDescuento::Confirmada, $importacionDespues->estado);
        $this->assertSame($importacionAntes->confirmado_at?->toIso8601String(), $importacionDespues->confirmado_at?->toIso8601String());
        $this->assertSame(0, CupoMovimiento::query()->count());
    }

    #[Test]
    public function consulta_periodo_expone_base_sin_sueldo(): void
    {
        $ctx = $this->periodoConNominaConfirmada();
        $this->registrarBase([
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ], $ctx['version_vigente'], 9009, 'base-get')->assertCreated();

        Sanctum::actingAs($this->directorio());
        $resp = $this->getJson('/api/directorio/aportes/periodos/2025-11')->assertOk();
        $this->assertSame(15_000, $resp->json('data.base_vigente.socios.0.esperado_clp'));
        $this->assertNotNull($resp->json('data.base_vigente.base_version'));
        $this->assertStringNotContainsString('sueldo', strtolower($resp->getContent()));
        $this->assertStringNotContainsString('375000', $resp->getContent());
    }
}