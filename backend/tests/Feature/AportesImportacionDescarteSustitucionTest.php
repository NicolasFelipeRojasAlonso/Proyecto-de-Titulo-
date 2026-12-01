<?php

namespace Tests\Feature;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoImportacionDescuento;
use App\Models\CupoMovimiento;
use App\Models\ImportacionDescuento;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ComprobantePrivadoFactory;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesImportacionDescarteSustitucionTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->asegurarSocioConRun('12.345.678-5', 'elena.vargas@ejemplo.cl');
        $this->asegurarSocioConRun('15.678.901-1', 'maria.rechazo@ejemplo.cl');
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function asegurarSocioConRun(string $run, string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        \App\Models\Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Demo',
                'prevision' => 'fonasa',
            ],
        );
    }

    private function archivoTemporal(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        return new UploadedFile($ruta, 'nomina.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function cargarYValidar(array $filas, string $periodo = '2026-09'): int
    {
        Sanctum::actingAs($this->directorio());
        $id = (int) $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $periodo,
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $this->archivoTemporal($filas),
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        return $id;
    }

    #[Test]
    public function descartar_borrador_cargada_o_validada(): void
    {
        $id = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 40_000)]);
        $vAntes = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/descartar", [
            'motivo' => 'Corrección administrativa',
        ], ['Idempotency-Key' => 'desc-1'])->assertOk()
            ->assertJsonPath('data.estado', EstadoImportacionDescuento::Descartada->value);

        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'IMPORTACION_DESCARTADA']);
        $this->assertSame($vAntes, (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente'));
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertStatus(422);
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-x'])->assertStatus(409);
    }

    #[Test]
    public function descartar_idempotente(): void
    {
        $id = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 10_000)]);
        $r1 = $this->postJson("/api/directorio/aportes/importaciones/{$id}/descartar", [
            'motivo' => 'Duplicado',
        ], ['Idempotency-Key' => 'desc-idem']);
        $r2 = $this->postJson("/api/directorio/aportes/importaciones/{$id}/descartar", [
            'motivo' => 'Otro motivo',
        ], ['Idempotency-Key' => 'desc-idem']);
        $r1->assertOk();
        $r2->assertOk();
        $this->assertSame($r1->json('data.estado'), $r2->json('data.estado'));
    }

    #[Test]
    public function imp_09_sustitucion_conserva_historial_y_caja(): void
    {
        $id1 = $this->cargarYValidar([
            NominaXlsxFactory::filaValida('12.345.678-5', 40_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 35_000),
        ]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id1}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-imp09'])->assertOk();

        $v1 = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');
        ComprobantePrivadoFactory::guardar(5500);
        $movimientosAntes = MovimientoFinanciero::query()->count();
        $this->postJson('/api/directorio/aportes/periodos/2026-09/abonos', [
            'version_esperada' => $v1,
            'documento_id' => 5500,
            'cuenta_id' => 1,
            'medio' => 'TRANSFERENCIA',
            'fecha_efectiva' => '2026-10-01',
            'monto_clp' => 75_000,
            'referencia' => 'ABONO-IMP09',
        ], ['Idempotency-Key' => 'abono-imp09'])->assertCreated();
        $movimientosTrasAbono = MovimientoFinanciero::query()->count();
        $v1 = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');

        $id2 = $this->cargarYValidar([
            NominaXlsxFactory::filaValida('12.345.678-5', 42_000),
            NominaXlsxFactory::filaValida('15.678.901-1', 38_000),
        ]);

        $resp = $this->postJson("/api/directorio/aportes/importaciones/{$id2}/confirmar", [
            'version_esperada' => $v1,
            'reemplaza_importacion_id' => $id1,
            'motivo' => 'Corrección certificada RR.HH.',
        ], ['Idempotency-Key' => 'sust-imp09'])->assertOk();

        $this->assertTrue($resp->json('data.sustitucion'));
        $this->assertDatabaseHas('aporte_eventos', ['codigo' => 'IMPORTACION_SUSTITUIDA']);

        $periodo = $this->getJson('/api/directorio/aportes/periodos/2026-09')->assertOk();
        $this->assertSame(80_000, $periodo->json('data.total_nomina_clp'));
        $this->assertSame(EstadoConciliacionAporte::Pendiente->value, $periodo->json('data.conciliacion_estado'));
        $this->assertSame($id2, $periodo->json('data.importacion_vigente_id'));

        $this->assertSame($movimientosTrasAbono, MovimientoFinanciero::query()->count());
        $this->assertGreaterThan($movimientosAntes, $movimientosTrasAbono);

        $historial = $this->getJson('/api/directorio/aportes/periodos/2026-09/conciliaciones')->assertOk();
        $totales = collect($historial->json('data'))->pluck('total_nomina_clp', 'version');
        $this->assertTrue($totales->contains(75_000));
        $this->assertSame(80_000, $totales->first());

        $loteAnterior = $this->getJson("/api/directorio/aportes/importaciones/{$id1}")->assertOk();
        $this->assertSame('Sustituida', $loteAnterior->json('data.etiqueta_estado'));
        $this->assertSame(EstadoImportacionDescuento::Confirmada->value, $loteAnterior->json('data.estado'));
    }

    #[Test]
    public function sustitucion_rechaza_lote_de_otro_periodo(): void
    {
        $idA = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 10_000)], '2026-08');
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$idA}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-08'])->assertOk();

        $idB = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 12_000)], '2026-09');
        $v09 = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');

        $this->postJson("/api/directorio/aportes/importaciones/{$idB}/confirmar", [
            'version_esperada' => $v09,
            'reemplaza_importacion_id' => $idA,
            'motivo' => 'Intento inválido',
        ], ['Idempotency-Key' => 'sust-mal'])->assertStatus(409);
    }

    #[Test]
    public function sustitucion_reemplazo_obsoleto_409_sin_persistir(): void
    {
        $id1 = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 20_000)]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id1}/confirmar", [
            'version_esperada' => 0,
        ], ['Idempotency-Key' => 'conf-rb'])->assertOk();
        $v = (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente');

        $id2 = $this->cargarYValidar([NominaXlsxFactory::filaValida('12.345.678-5', 22_000)]);

        $this->postJson("/api/directorio/aportes/importaciones/{$id2}/confirmar", [
            'version_esperada' => $v + 5,
            'reemplaza_importacion_id' => $id1,
            'motivo' => 'Versión obsoleta',
        ], ['Idempotency-Key' => 'sust-obs'])->assertStatus(409);

        $import = ImportacionDescuento::query()->findOrFail($id2);
        $this->assertSame(EstadoImportacionDescuento::Validada, $import->estado);
        $this->assertSame($v, (int) $this->getJson('/api/directorio/aportes/periodos/2026-09')->json('data.periodo_version_vigente'));
        $this->assertSame(0, DB::table('descuentos_socio')->where('importacion_descuento_id', $id2)->count());
    }
}