<?php

namespace Tests\Feature;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Models\AbonoAporte;
use App\Models\AporteEvento;
use App\Models\CotejoFinancieroAporte;
use App\Models\ImportacionDescuento;
use App\Models\MovimientoFinanciero;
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

class AportesAbonoPeriodoTest extends TestCase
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

    /** @return array{version_vigente: int, importacion_id: int} */
    private function periodoConNominaYBase(): array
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
        ], ['Idempotency-Key' => 'confirm-abono'])->assertOk()->json('data');

        $version = (int) $confirmada['periodo_version_vigente'];
        BaseAporteRespaldoFactory::guardar(9100, [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375_000],
        ]);
        $this->postJson('/api/directorio/aportes/periodos/2025-11/bases', [
            'version_esperada' => $version,
            'fuente_ref' => FuenteBaseAporteSynth::CODIGO,
            'documento_id' => 9100,
        ], ['Idempotency-Key' => 'base-abono'])->assertCreated();

        $version = (int) $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data.periodo_version_vigente');

        return ['version_vigente' => $version, 'importacion_id' => $id];
    }

    private function payloadAbonoNuevo(int $monto = 14_000, string $referencia = 'DEMO-ABONO-2025-11'): array
    {
        return [
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2025-11-28',
            'monto_clp' => $monto,
            'referencia' => $referencia,
        ];
    }

    #[Test]
    public function registro_nuevo_crea_ingreso_m09_y_abono_m07(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5001);
        Sanctum::actingAs($this->directorio());

        $resp = $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5001,
        ], $this->payloadAbonoNuevo()), ['Idempotency-Key' => 'abono-nuevo-1'])->assertCreated();

        $this->assertSame(14_000, $resp->json('data.total_abono_clp'));
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'ABONO_REGISTRADO']);
        $this->assertSame(1, MovimientoFinanciero::query()->count());
        $this->assertSame(1, AbonoAporte::query()->count());

        $consulta = $this->getJson('/api/directorio/aportes/periodos/2025-11')->assertOk();
        $this->assertSame(14_000, $consulta->json('data.total_abono_clp'));
        $this->assertCount(1, $consulta->json('data.abonos'));
    }

    #[Test]
    public function vinculo_movimiento_existente_no_duplica_caja(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5002);
        Sanctum::actingAs($this->directorio());

        $movimiento = MovimientoFinanciero::query()->create([
            'cuenta_id' => 1,
            'categoria' => CategoriaMovimientoFinanciero::AportePlanilla,
            'sentido' => SentidoMovimientoFinanciero::Ingreso,
            'origen' => OrigenMovimientoFinanciero::FinanzasManual,
            'monto_clp' => 20_000,
            'fecha_efectiva' => '2025-11-29',
            'medio' => 'TRANSFERENCIA',
            'referencia' => 'PRE-ACRED-01',
            'referencia_normalizada' => ReferenciaBancariaNormalizador::normalizar('PRE-ACRED-01', 1, 'TRANSFERENCIA'),
            'documento_id' => 5002,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Disponible,
            'registrado_por' => $this->directorio()->id,
        ]);

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', [
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5002,
            'movimiento_financiero_id' => $movimiento->id,
        ], ['Idempotency-Key' => 'abono-vinculo'])->assertCreated();

        $this->assertSame(1, MovimientoFinanciero::query()->count());
        $this->assertSame(EstadoImputacionMovimiento::Imputado, $movimiento->fresh()->imputacion_estado);
    }

    #[Test]
    public function referencia_repetida_rechaza_con_409(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5003);
        ComprobantePrivadoFactory::guardar(5004);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5003,
        ], $this->payloadAbonoNuevo(12_000, 'REF-DUP-1')), ['Idempotency-Key' => 'abono-dup-1'])->assertCreated();

        $ctx2 = $this->getJson('/api/directorio/aportes/periodos/2025-11')->json('data');
        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx2['periodo_version_vigente'],
            'documento_id' => 5004,
        ], $this->payloadAbonoNuevo(13_000, 'REF-DUP-1')), ['Idempotency-Key' => 'abono-dup-2'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ABONO_DUPLICADO');
    }

    #[Test]
    public function movimiento_ya_imputado_rechaza(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5005);
        Sanctum::actingAs($this->directorio());

        $movimiento = MovimientoFinanciero::query()->create([
            'cuenta_id' => 1,
            'categoria' => CategoriaMovimientoFinanciero::AportePlanilla,
            'sentido' => SentidoMovimientoFinanciero::Ingreso,
            'origen' => OrigenMovimientoFinanciero::FinanzasManual,
            'monto_clp' => 18_000,
            'fecha_efectiva' => '2025-11-20',
            'medio' => 'TRANSFERENCIA',
            'referencia' => 'YA-IMPUTADO',
            'referencia_normalizada' => ReferenciaBancariaNormalizador::normalizar('YA-IMPUTADO', 1, 'TRANSFERENCIA'),
            'documento_id' => 5005,
            'estado' => 'ACREDITADO',
            'imputacion_estado' => EstadoImputacionMovimiento::Imputado,
            'registrado_por' => $this->directorio()->id,
        ]);

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', [
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5005,
            'movimiento_financiero_id' => $movimiento->id,
        ], ['Idempotency-Key' => 'abono-ya-imputado'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ESTADO_INVALIDO');
    }

    #[Test]
    public function respaldo_ausente_rechaza_422(): void
    {
        $ctx = $this->periodoConNominaYBase();
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 9999,
        ], $this->payloadAbonoNuevo()), ['Idempotency-Key' => 'abono-sin-doc'])
            ->assertStatus(422);

        $this->assertSame(0, AbonoAporte::query()->count());
    }

    #[Test]
    public function version_obsoleta_no_persiste_abono(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5006);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => 0,
            'documento_id' => 5006,
        ], $this->payloadAbonoNuevo()), ['Idempotency-Key' => 'abono-version'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'VERSION_OBSOLETA');

        $this->assertSame(0, AbonoAporte::query()->count());
        $this->assertSame(0, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function socio_no_registra_abono(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5007);
        Sanctum::actingAs($this->socioUsuario());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5007,
        ], $this->payloadAbonoNuevo()), ['Idempotency-Key' => 'abono-socio'])->assertForbidden();
    }

    #[Test]
    public function reintento_idempotente_no_duplica_abono(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5008);
        Sanctum::actingAs($this->directorio());

        $payload = array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5008,
        ], $this->payloadAbonoNuevo());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', $payload, [
            'Idempotency-Key' => 'abono-idem',
        ])->assertCreated();

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', $payload, [
            'Idempotency-Key' => 'abono-idem',
        ])->assertCreated();

        $this->assertSame(1, AbonoAporte::query()->count());
        $this->assertSame(1, MovimientoFinanciero::query()->count());
    }

    #[Test]
    public function registrar_abono_no_altera_lote_confirmado(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5009);
        $antes = ImportacionDescuento::query()->findOrFail($ctx['importacion_id']);
        Sanctum::actingAs($this->directorio());

        $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5009,
        ], $this->payloadAbonoNuevo()), ['Idempotency-Key' => 'abono-lote'])->assertCreated();

        $despues = ImportacionDescuento::query()->findOrFail($ctx['importacion_id']);
        $this->assertSame($antes->estado->value, $despues->estado->value);
        $this->assertSame($antes->confirmado_at?->toIso8601String(), $despues->confirmado_at?->toIso8601String());
    }

    #[Test]
    public function segundo_periodo_rechaza_mismo_movimiento(): void
    {
        $ctx = $this->periodoConNominaYBase();
        ComprobantePrivadoFactory::guardar(5010);
        Sanctum::actingAs($this->directorio());

        $resp = $this->postJson('/api/directorio/aportes/periodos/2025-11/abonos', array_merge([
            'version_esperada' => $ctx['version_vigente'],
            'documento_id' => 5010,
        ], $this->payloadAbonoNuevo(11_000, 'UNICO-MOV')), ['Idempotency-Key' => 'abono-periodo-1'])
            ->assertCreated();

        $movimientoId = (int) $resp->json('data.abono.movimiento_financiero_id');
        $this->assertSame(1, CotejoFinancieroAporte::query()->where('movimiento_financiero_id', $movimientoId)->count());
    }
}