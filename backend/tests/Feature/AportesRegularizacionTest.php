<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\MovimientoFinanciero;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Support\ReferenciaBancariaNormalizador;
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

class AportesRegularizacionTest extends TestCase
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
        $socio = Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Demo',
                'prevision' => 'fonasa',
            ],
        );
        $this->sociosPorRun[$run] = $socio->id;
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
     * Escenario PDF: $75k planilla, brechas $1k y $32k, caja $108k y REGULARIZADA.
     *
     * @return array{version: int, soc_s02: int, soc_s03: int}
     */
    private function periodoPdfConDiferencias(): array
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
        ], ['Idempotency-Key' => 'conf-pdf-75'])->json('data.periodo_version_vigente');

        BaseAporteRespaldoFactory::guardar(9300, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 1_000_000],
            ['run' => '15.678.901-1', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
            ['run' => '18.765.432-7', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 800_000],
        ], ['criterio_corte' => '2026-09-30']);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/bases", [
            'version_esperada' => $v,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9300,
        ], ['Idempotency-Key' => 'base-pdf'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        ComprobantePrivadoFactory::guardar(5300);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/abonos", [
            'version_esperada' => $v,
            'documento_id' => 5300,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-01',
            'monto_clp' => 75_000,
            'referencia' => 'ABONO-PDF-75K',
        ], ['Idempotency-Key' => 'abono-pdf'])->assertCreated();
        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        $prev = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();
        $this->assertSame(EstadoConciliacionAporte::ConDiferencias->value, $prev->json('data.resultado_propuesto'));

        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-pdf-dif'])->assertCreated();

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');

        return [
            'version' => $v,
            'soc_s02' => $this->sociosPorRun['15.678.901-1'],
            'soc_s03' => $this->sociosPorRun['18.765.432-7'],
            'periodo' => $periodo,
        ];
    }

    private function payloadReg(int $socioId, int $monto, int $docId, string $ref): array
    {
        return [
            'socio_id' => $socioId,
            'motivo' => 'Regularización acreditada en prueba',
            'documento_id' => $docId,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-05',
            'monto_clp' => $monto,
            'referencia' => $ref,
        ];
    }

    #[Test]
    public function escenario_pdf_tres_ingresos_y_regularizada(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        Sanctum::actingAs($this->directorio());
        $periodo = $ctx['periodo'];

        ComprobantePrivadoFactory::guardar(5310);
        ComprobantePrivadoFactory::guardar(5320);
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s02'], 1_000, 5310, 'REG-S02'),
        ), ['Idempotency-Key' => 'reg-s02'])->assertCreated();

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $this->postJson("/api/directorio/aportes/periodos/{$periodo}/regularizaciones", array_merge(
            ['version_esperada' => $v],
            $this->payloadReg($ctx['soc_s03'], 32_000, 5320, 'REG-S03'),
        ), ['Idempotency-Key' => 'reg-s03'])->assertCreated();

        $v = (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.periodo_version_vigente');
        $prev = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
            'version_esperada' => $v,
        ])->assertOk();

        $this->assertSame(75_000, $prev->json('data.total_abono_clp'));
        $this->assertSame(33_000, $prev->json('data.total_directos_clp'));
        $this->assertSame(EstadoConciliacionAporte::Regularizada->value, $prev->json('data.resultado_propuesto'));
        $this->assertSame(0, $prev->json('data.diferencia_global_clp'));

        $confirm = $this->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
            'version_esperada' => $v,
            'huella' => $prev->json('data.huella'),
        ], ['Idempotency-Key' => 'conc-regexp'])->assertCreated();

        $this->assertSame(EstadoConciliacionAporte::Regularizada->value, $confirm->json('data.estado'));
        $this->assertSame(108_000, (int) MovimientoFinanciero::query()->sum('monto_clp'));
        $this->assertSame(75_000, (int) $this->getJson("/api/directorio/aportes/periodos/{$periodo}")->json('data.total_abono_clp'));
        $this->assertSame(3, MovimientoFinanciero::query()->count());
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'REGULARIZACION_REGISTRADA']);
    }

    #[Test]
    public function dos_pagos_parciales_mismo_socio_referencias_distintas(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        Sanctum::actingAs($this->directorio());
        ComprobantePrivadoFactory::guardar(5331);
        ComprobantePrivadoFactory::guardar(5332);

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s03'], 10_000, 5331, 'REG-PARCIAL-1'),
        ), ['Idempotency-Key' => 'reg-parcial-1'])->assertCreated();

        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $v],
            $this->payloadReg($ctx['soc_s03'], 5_000, 5332, 'REG-PARCIAL-2'),
        ), ['Idempotency-Key' => 'reg-parcial-2'])->assertCreated();

        $this->assertSame(2, RegularizacionAporte::query()->where('socio_id', $ctx['soc_s03'])->count());
    }

    #[Test]
    public function pago_parcial_reduce_brecha_sin_cerrar_socio(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        Sanctum::actingAs($this->directorio());
        ComprobantePrivadoFactory::guardar(5330);

        $resp = $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s03'], 10_000, 5330, 'REG-PARCIAL'),
        ), ['Idempotency-Key' => 'reg-parcial'])->assertCreated();

        $v = (int) $resp->json('data.periodo_version_vigente');
        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/previsualizar', [
            'version_esperada' => $v,
        ])->assertOk();

        $filaS03 = collect($prev->json('data.socios'))->firstWhere('socio_id', $ctx['soc_s03']);
        $this->assertSame(EstadoIndividualConciliacion::DiferenciaIndividual->value, $filaS03['estado']);
        $this->assertSame(-22_000, $filaS03['brecha_clp']);
        $this->assertSame(EstadoConciliacionAporte::ConDiferencias->value, $prev->json('data.resultado_propuesto'));
    }

    #[Test]
    public function excedente_individual_permance_en_revision(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        Sanctum::actingAs($this->directorio());
        ComprobantePrivadoFactory::guardar(5340);

        $resp = $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s02'], 5_000, 5340, 'REG-EXCESO'),
        ), ['Idempotency-Key' => 'reg-exceso'])->assertCreated();

        $prev = $this->postJson('/api/directorio/aportes/periodos/2026-09/conciliaciones/previsualizar', [
            'version_esperada' => (int) $resp->json('data.periodo_version_vigente'),
        ])->assertOk();

        $fila = collect($prev->json('data.socios'))->firstWhere('socio_id', $ctx['soc_s02']);
        $this->assertSame(EstadoIndividualConciliacion::DiferenciaIndividual->value, $fila['estado']);
        $this->assertSame(4_000, $fila['brecha_clp']);
    }

    #[Test]
    public function vinculo_movimiento_existente_no_duplica_caja(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        ComprobantePrivadoFactory::guardar(5350);
        Sanctum::actingAs($this->directorio());

        $movimiento = MovimientoFinanciero::query()->create([
            'cuenta_id' => 1,
            'categoria' => CategoriaMovimientoFinanciero::RegularizacionSocio,
            'sentido' => SentidoMovimientoFinanciero::Ingreso,
            'origen' => OrigenMovimientoFinanciero::FinanzasManual,
            'monto_clp' => 1_000,
            'fecha_efectiva' => '2026-10-06',
            'medio' => 'TRANSFERENCIA',
            'referencia' => 'PRE-REG',
            'referencia_normalizada' => ReferenciaBancariaNormalizador::normalizar('PRE-REG', 1, 'TRANSFERENCIA'),
            'documento_id' => 5350,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Disponible,
            'registrado_por' => $this->directorio()->id,
        ]);

        $antes = MovimientoFinanciero::query()->count();
        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', [
            'version_esperada' => $ctx['version'],
            'socio_id' => $ctx['soc_s02'],
            'motivo' => 'Vínculo sin duplicar',
            'documento_id' => 5350,
            'movimiento_financiero_id' => $movimiento->id,
        ], ['Idempotency-Key' => 'reg-vinculo'])->assertCreated();

        $this->assertSame($antes, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function movimiento_ya_imputado_rechaza_regularizacion(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        ComprobantePrivadoFactory::guardar(5360);
        Sanctum::actingAs($this->directorio());

        $movimiento = MovimientoFinanciero::query()->create([
            'cuenta_id' => 1,
            'categoria' => CategoriaMovimientoFinanciero::RegularizacionSocio,
            'sentido' => SentidoMovimientoFinanciero::Ingreso,
            'origen' => OrigenMovimientoFinanciero::FinanzasManual,
            'monto_clp' => 2_000,
            'fecha_efectiva' => '2026-10-06',
            'medio' => 'TRANSFERENCIA',
            'referencia' => 'YA-IMP-REG',
            'referencia_normalizada' => ReferenciaBancariaNormalizador::normalizar('YA-IMP-REG', 1, 'TRANSFERENCIA'),
            'documento_id' => 5360,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Imputado,
            'registrado_por' => $this->directorio()->id,
        ]);

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', [
            'version_esperada' => $ctx['version'],
            'socio_id' => $ctx['soc_s02'],
            'motivo' => 'Doble imputación',
            'documento_id' => 5360,
            'movimiento_financiero_id' => $movimiento->id,
        ], ['Idempotency-Key' => 'reg-doble'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ESTADO_INVALIDO');

        $this->assertSame(0, RegularizacionAporte::query()->count());
    }

    #[Test]
    public function reintento_idempotente_no_duplica_ingreso(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        ComprobantePrivadoFactory::guardar(5370);
        Sanctum::actingAs($this->directorio());

        $payload = array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s02'], 1_000, 5370, 'REG-IDEM'),
        );

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', $payload, [
            'Idempotency-Key' => 'idem-reg',
        ])->assertCreated();
        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', $payload, [
            'Idempotency-Key' => 'idem-reg',
        ])->assertCreated();

        $this->assertSame(2, MovimientoFinanciero::query()->count());
        $this->assertSame(1, RegularizacionAporte::query()->count());
    }

    #[Test]
    public function comprobante_ausente_rechaza_422(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s02'], 1_000, 999_999, 'REG-SIN-DOC'),
        ), ['Idempotency-Key' => 'reg-sin-doc'])->assertStatus(422);

        $this->assertSame(0, RegularizacionAporte::query()->count());
    }

    #[Test]
    public function version_obsoleta_no_persiste_regularizacion(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        ComprobantePrivadoFactory::guardar(5380);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version'] - 1],
            $this->payloadReg($ctx['soc_s02'], 1_000, 5380, 'REG-VER'),
        ), ['Idempotency-Key' => 'reg-ver'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'VERSION_OBSOLETA');

        $this->assertSame(0, RegularizacionAporte::query()->count());
    }

    #[Test]
    public function socio_no_registra_regularizacion(): void
    {
        $ctx = $this->periodoPdfConDiferencias();
        ComprobantePrivadoFactory::guardar(5390);
        Sanctum::actingAs($this->socioUsuario());

        $this->postJson('/api/directorio/aportes/periodos/2026-09/regularizaciones', array_merge(
            ['version_esperada' => $ctx['version']],
            $this->payloadReg($ctx['soc_s02'], 1_000, 5390, 'REG-SOCIO'),
        ), ['Idempotency-Key' => 'reg-forbidden'])->assertForbidden();
    }
}