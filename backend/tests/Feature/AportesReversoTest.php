<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Enums\TipoAbonoAporte;
use App\Enums\TipoRegularizacionAporte;
use App\Models\AbonoAporte;
use App\Models\ConciliacionAporte;
use App\Models\PeriodoAporte;
use App\Models\ConciliacionDetalleSocio;
use App\Models\MovimientoFinanciero;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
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

class AportesReversoTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    /** @var array<string, int> */
    private array $sociosPorRun = [];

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

    private function crearTrioSociosDemo(): void
    {
        $this->registrarSocio('12.345.678-5', 'elena.vargas@ejemplo.cl', 'Elena Vargas');
        $this->registrarSocio('15.678.901-1', 'maria.rechazo@ejemplo.cl', 'María Contreras');
        $this->registrarSocio('18.765.432-7', 'pedro.postulante@ejemplo.cl', 'Pedro Lagos');
    }

    private function registrarSocio(string $run, string $email, string $nombre): void
    {
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $nombre, 'password' => bcrypt('socio123'), 'rol' => \App\Enums\RolUsuario::Socio],
        );
        Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Demo',
                'prevision' => 'fonasa',
            ],
        );
        $this->sociosPorRun[$run] = Socio::query()->where('user_id', $user->id)->value('id');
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

    private function netoCajaM09(): int
    {
        $ingresos = (int) MovimientoFinanciero::query()
            ->where('sentido', SentidoMovimientoFinanciero::Ingreso)
            ->sum('monto_clp');
        $egresos = (int) MovimientoFinanciero::query()
            ->where('sentido', SentidoMovimientoFinanciero::Egreso)
            ->sum('monto_clp');

        return $ingresos - $egresos;
    }

    /**
     * @return array{
     *   periodo: string,
     *   version_regularizada: int,
     *   soc_s02: int,
     *   soc_s03: int,
     *   reg_s02_id: int
     * }
     */
    private function periodoCon06Regularizada(): array
    {
        Sanctum::actingAs($this->directorio());
        $periodo = '2026-09';

        $archivo = $this->archivoTemporal([
            NominaXlsxFactory::filaValida('12.345.678-5', 40_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 35_000),
        ]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $periodo,
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-rev'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9400, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
            ['run' => '15.678.901-1', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
            ['run' => '18.765.432-7', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 800_000],
        ], ['criterio_corte' => '2026-09-30']);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/bases", [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9400,
        ], ['Idempotency-Key' => 'base-rev'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5400);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/abonos", [
            'version_esperada' => $v,
            'documento_id' => 5400,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-01',
            'monto_clp' => 75_000,
            'referencia' => 'ABONO-REV-75K',
        ], ['Idempotency-Key' => 'abono-rev'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        $prevDif = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prevDif->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-rev-dif'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        $socS02 = $this->sociosPorRun['15.678.901-1'];
        $socS03 = $this->sociosPorRun['18.765.432-7'];
        ComprobantePrivadoFactory::guardar(5410);
        ComprobantePrivadoFactory::guardar(5420);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", [
            'version_esperada' => $v,
            'socio_id' => $socS02,
            'motivo' => 'Pago S02',
            'documento_id' => 5410,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-05',
            'monto_clp' => 1_000,
            'referencia' => 'REG-S02-REV',
        ], ['Idempotency-Key' => 'reg-s02-rev'])->assertCreated();
        $regS02Id = (int) RegularizacionAporte::query()
            ->where('socio_id', $socS02)
            ->where('tipo', TipoRegularizacionAporte::Pago)
            ->value('id');

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", [
            'version_esperada' => $v,
            'socio_id' => $socS03,
            'motivo' => 'Pago S03',
            'documento_id' => 5420,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-06',
            'monto_clp' => 32_000,
            'referencia' => 'REG-S03-REV',
        ], ['Idempotency-Key' => 'reg-s03-rev'])->assertCreated();

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $prev = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-rev-reg'])->assertCreated();

        $versionRegularizada = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        return [
            'periodo' => $periodo,
            'version_regularizada' => $versionRegularizada,
            'soc_s02' => $socS02,
            'soc_s03' => $socS03,
            'reg_s02_id' => $regS02Id,
            'snapshot_regularizada' => $versionRegularizada,
        ];
    }

    private function payloadReverso(int $version, int $docId): array
    {
        return [
            'version_esperada' => $version,
            'motivo' => 'Reverso documentado en prueba',
            'documento_id' => $docId,
            'fecha_efectiva' => '2026-10-10',
        ];
    }

    #[Test]
    public function con_09_reverso_doble_idempotente_y_brecha_s02(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $periodoId = (int) RegularizacionAporte::query()->findOrFail($ctx['reg_s02_id'])->periodo_aporte_id;
        $conciliacionId = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodoId)
            ->where('version', $ctx['snapshot_regularizada'])
            ->value('id');
        $this->assertNotNull($conciliacionId);
        $detalleAntes = ConciliacionDetalleSocio::query()
            ->where('conciliacion_aporte_id', $conciliacionId)
            ->where('socio_id', $ctx['soc_s02'])
            ->firstOrFail();
        $this->assertSame(EstadoIndividualConciliacion::AlDia->value, $detalleAntes->estado->value);

        ComprobantePrivadoFactory::guardar(5500);
        $payload = $this->payloadReverso($ctx['version_regularizada'], 5500);
        $r1 = $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $payload, [
            'Idempotency-Key' => 'rev-con09',
        ])->assertCreated();
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $payload, [
            'Idempotency-Key' => 'rev-con09',
        ])->assertCreated();

        $this->assertSame(1, RegularizacionAporte::query()->where('tipo', TipoRegularizacionAporte::Reverso)->count());
        $this->assertSame(1, MovimientoFinanciero::query()->where('sentido', SentidoMovimientoFinanciero::Egreso)->count());
        $this->assertSame(107_000, $this->netoCajaM09());
        $this->assertSame(75_000, (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.total_abono_clp'));

        $v = (int) $r1->json('data.periodo_version_vigente');
        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();

        $filaS02 = collect($prev->json('data.socios'))->firstWhere('socio_id', $ctx['soc_s02']);
        $filaS03 = collect($prev->json('data.socios'))->firstWhere('socio_id', $ctx['soc_s03']);
        $this->assertSame(EstadoIndividualConciliacion::DiferenciaIndividual->value, $filaS02['estado']);
        $this->assertSame(-1_000, $filaS02['brecha_clp']);
        $this->assertSame(EstadoIndividualConciliacion::AlDia->value, $filaS03['estado']);
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'REVERSO_REGISTRADO']);
    }

    #[Test]
    public function revertir_unico_abono_actualiza_total_y_evidencia(): void
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida('12.345.678-5', 15_000)]);
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-12',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $v = (int) $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'c-ab-rev'])->json('data.periodo_version_vigente');
        BaseAporteRespaldoFactory::guardar(9410, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-12/bases', [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9410,
        ], ['Idempotency-Key' => 'b-ab-rev'])->assertCreated();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.periodo_version_vigente');
        ComprobantePrivadoFactory::guardar(5430);
        $abonoResp = $this->postJson('/api/directorio/aportes/periodos/2025-12/abonos', [
            'version_esperada' => $v,
            'documento_id' => 5430,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-12-28',
            'monto_clp' => 15_000,
            'referencia' => 'UNICO-ABONO-REV',
        ], ['Idempotency-Key' => 'ab-unico'])->assertCreated();
        $abonoId = (int) $abonoResp->json('data.abono.id');
        $v = (int) $abonoResp->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5510);
        $this->postJson("/api/directorio/aportes/abonos/{$abonoId}/revertir", $this->payloadReverso($v, 5510), [
            'Idempotency-Key' => 'rev-abono-unico',
        ])->assertCreated();

        $this->assertSame(0, (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.total_abono_clp'));
        $prev = $this->postJson('/api/directorio/aportes/periodos/2025-12/conciliaciones/previsualizar', [
            'version_esperada' => (int) $this->getJson('/api/directorio/aportes/periodos/2025-12')->json('data.periodo_version_vigente'),
        ])->assertOk();
        $this->assertNull($prev->json('data.diferencia_global_clp'));
        $this->assertFalse($prev->json('data.evidencia_abono'));
        $this->assertSame(1, AbonoAporte::query()->where('tipo', TipoAbonoAporte::Reverso)->count());
    }

    #[Test]
    public function clave_distinta_tras_reverso_genera_409(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        ComprobantePrivadoFactory::guardar(5520);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $this->payloadReverso(
            $ctx['version_regularizada'],
            5520,
        ), ['Idempotency-Key' => 'rev-1'])->assertCreated();

        ComprobantePrivadoFactory::guardar(5521);
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $this->payloadReverso($v, 5521), [
            'Idempotency-Key' => 'rev-2',
        ])->assertStatus(409)->assertJsonPath('code', 'ESTADO_INVALIDO');
    }

    #[Test]
    public function comprobante_ausente_rechaza_reverso(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());

        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $this->payloadReverso(
            $ctx['version_regularizada'],
            999_999,
        ), ['Idempotency-Key' => 'rev-sin-doc'])->assertStatus(422);

        $this->assertSame(0, RegularizacionAporte::query()->where('tipo', TipoRegularizacionAporte::Reverso)->count());
    }

    #[Test]
    public function socio_no_revierte(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        ComprobantePrivadoFactory::guardar(5530);
        Sanctum::actingAs($this->socioUsuario());

        $this->postJson("/api/directorio/aportes/regularizaciones/{$ctx['reg_s02_id']}/revertir", $this->payloadReverso(
            $ctx['version_regularizada'],
            5530,
        ), ['Idempotency-Key' => 'rev-socio'])->assertForbidden();
    }

    #[Test]
    public function idempotencia_misma_clave_payload_distinto_409(): void
    {
        $ctx = $this->periodoCon06Regularizada();
        Sanctum::actingAs($this->directorio());
        ComprobantePrivadoFactory::guardar(5540);
        $regS03 = (int) RegularizacionAporte::query()
            ->where('socio_id', $ctx['soc_s03'])
            ->where('tipo', TipoRegularizacionAporte::Pago)
            ->value('id');

        $this->postJson("/api/directorio/aportes/regularizaciones/{$regS03}/revertir", $this->payloadReverso(
            $ctx['version_regularizada'],
            5540,
        ), ['Idempotency-Key' => 'idem-conf'])->assertCreated();

        ComprobantePrivadoFactory::guardar(5541);
        $this->postJson("/api/directorio/aportes/regularizaciones/{$regS03}/revertir", array_merge(
            $this->payloadReverso($ctx['version_regularizada'], 5541),
            ['motivo' => 'Otro motivo distinto'],
        ), ['Idempotency-Key' => 'idem-conf'])->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCIA_CONFLICTO');
    }
}