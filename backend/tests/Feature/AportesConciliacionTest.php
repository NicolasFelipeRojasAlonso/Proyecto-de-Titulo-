<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Models\AporteEvento;
use App\Models\ConciliacionDetalleSocio;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BaseAporteRespaldoFactory;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesConciliacionTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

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

    /**
     * @return array{version: int, periodo: string}
     */
    private function periodoListoConAbono(int $montoNomina = 15_000, int $montoAbono = 15_000): array
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', $montoNomina)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-conc'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9200, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9200,
        ], ['Idempotency-Key' => 'base-conc'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');

        if ($montoAbono > 0) {
            ComprobantePrivadoFactory::guardar(5200);
            $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', [
                'version_esperada' => $v,
                'documento_id' => 5200,
                'cuenta_id' => 1,
                'medio' => 'TRANSFERENCIA',
                'fecha_efectiva' => '2025-11-28',
                'monto_clp' => $montoAbono,
                'referencia' => 'ABONO-CONC-'.uniqid(),
            ], ['Idempotency-Key' => 'abono-conc-'.uniqid()])->assertCreated();
            $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');
        }

        return ['version' => $v, 'periodo' => '2025-11'];
    }

    #[Test]
    public function previsualizar_no_cambia_version_del_periodo(): void
    {
        $ctx = $this->periodoListoConAbono();
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertOk()->assertJsonPath('data.resultado_propuesto', EstadoConciliacionAporte::Conciliada->value);

        $this->assertSame($ctx['version'], (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente'));
    }

    #[Test]
    public function escenario_15_000_conciliada_y_socio_al_dia(): void
    {
        $ctx = $this->periodoListoConAbono();
        Sanctum::actingAs($this->directorio());

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertOk();

        $this->assertSame(0, $prev->json('data.diferencia_global_clp'));
        $this->assertSame(EstadoIndividualConciliacion::AlDia->value, $prev->json('data.socios.0.estado'));

        $confirm = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', [
            'version_esperada' => $ctx['version'],
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-al-dia'])->assertCreated();

        $this->assertSame(EstadoConciliacionAporte::Conciliada->value, $confirm->json('data.estado'));
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'CONCILIACION_CONFIRMADA']);
        $this->assertSame(1, ConciliacionDetalleSocio::query()->count());
    }

    #[Test]
    public function abono_ausente_diferencia_global_null(): void
    {
        $ctx = $this->periodoListoConAbono(15_000, 0);
        Sanctum::actingAs($this->directorio());

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertOk();

        $this->assertNull($prev->json('data.diferencia_global_clp'));
        $this->assertFalse($prev->json('data.evidencia_abono'));
    }

    #[Test]
    public function nomina_75_000_abono_74_000_diferencia_global_sin_imputar(): void
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 75_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-75k'])->json('data.periodo_version_vigente');
        BaseAporteRespaldoFactory::guardar(9205, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_875_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9205,
        ], ['Idempotency-Key' => 'base-75k'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');
        ComprobantePrivadoFactory::guardar(5205);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5205,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-11-28',
            'monto_clp' => 74_000,
            'referencia' => 'ABONO-74K',
        ], ['Idempotency-Key' => 'abono-74k'])->assertCreated();
        $ctx = ['version' => (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente')];

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertOk();

        $this->assertSame(-1_000, $prev->json('data.diferencia_global_clp'));
        $this->assertSame(EstadoIndividualConciliacion::PendienteAbono->value, $prev->json('data.socios.0.estado'));
        $this->assertSame(0, $prev->json('data.socios.0.brecha_clp'));
    }

    #[Test]
    public function base_incompleta_genera_sin_base_verificable(): void
    {
        Sanctum::actingAs($this->directorio());
        $ctx = $this->periodoListoConAbono(15_000, 0);
        BaseAporteRespaldoFactory::guardar(9201, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO'],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $ctx['version'],
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9201,
        ], ['Idempotency-Key' => 'base-incompleta'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();

        $this->assertSame(
            EstadoIndividualConciliacion::SinBaseVerificable->value,
            $prev->json('data.socios.0.estado'),
        );
    }

    #[Test]
    public function diferencia_individual_con_nomina_y_base_desajustadas(): void
    {
        $ctx = $this->periodoListoConAbono(35_000, 75_000);
        Sanctum::actingAs($this->directorio());

        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertOk();

        $this->assertSame(EstadoConciliacionAporte::ConDiferencias->value, $prev->json('data.resultado_propuesto'));
        $this->assertSame(EstadoIndividualConciliacion::DiferenciaIndividual->value, $prev->json('data.socios.0.estado'));
    }

    #[Test]
    public function huella_obsoleta_rechaza_confirmacion(): void
    {
        $ctx = $this->periodoListoConAbono();
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', [
            'version_esperada' => $ctx['version'],
            'huella' => str_repeat('0', 64),
        ], ['Idempotency-Key' => 'huella-mala'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'VERSION_OBSOLETA');

        $this->assertSame(0, ConciliacionDetalleSocio::query()->count());
    }

    #[Test]
    public function reintento_idempotente_confirmacion(): void
    {
        $ctx = $this->periodoListoConAbono();
        Sanctum::actingAs($this->directorio());

        $huella = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->json('data.huella');

        $body = ['version_esperada' => $ctx['version'], 'huella' => $huella];
        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', $body, [
            'Idempotency-Key' => 'idem-conc',
        ])->assertCreated();

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', $body, [
            'Idempotency-Key' => 'idem-conc',
        ])->assertCreated();

        $this->assertSame(1, ConciliacionDetalleSocio::query()->count());
    }

    #[Test]
    public function confirmar_conciliacion_no_modifica_caja(): void
    {
        $ctx = $this->periodoListoConAbono();
        $movimientosAntes = MovimientoFinanciero::query()->count();
        Sanctum::actingAs($this->directorio());

        $huella = $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->json('data.huella');

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/confirmar', [
            'version_esperada' => $ctx['version'],
            'huella' => $huella,
        ], ['Idempotency-Key' => 'conc-sin-caja'])->assertCreated();

        $this->assertSame($movimientosAntes, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function socio_no_previsualiza_ni_confirma(): void
    {
        $ctx = $this->periodoListoConAbono();
        Sanctum::actingAs($this->socioUsuario());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/conciliaciones/previsualizar', [
            'version_esperada' => $ctx['version'],
        ])->assertForbidden();
    }
}