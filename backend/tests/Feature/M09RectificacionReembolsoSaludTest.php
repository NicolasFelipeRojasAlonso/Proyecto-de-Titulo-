<?php

namespace Tests\Feature;

use App\Enums\EstadoSolicitud;
use App\Models\CupoMovimiento;
use App\Models\FinanzasRectificacionReembolso;
use App\Models\M12BitacoraEvento;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\User;
use App\Services\M04\M04SaludCupoReservaService;
use App\Services\M12\M12BitacoraEscritor;
use App\Services\M13\GenerarXlsxCartolaSocioService;
use App\Services\Reembolso\CupoSaludService;
use App\Models\ReporteSocioSolicitud;
use Database\Seeders\DemoBienestarSeeder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M09RectificacionReembolsoSaludTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
    }

    #[Test]
    public function rectificacion_restituye_cupo_y_deja_expediente_revertido(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        $movimientoId = $ctx['movimiento_id'];
        $docId = $ctx['documento_id'];

        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);

        $payload = [
            'solicitud_folio' => $ctx['folio'],
            'version_expediente_esperada' => 1,
            'version_financiera_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Pago acreditado por error operativo en finanzas.',
            'documento_id' => $docId,
            'fecha_efectiva' => now()->toDateString(),
        ];

        $r = $this->postJson("/api/directorio/finanzas/movimientos/{$movimientoId}/rectificaciones", $payload, [
            'Idempotency-Key' => 'rect-rn07-1',
        ])->assertCreated();

        $this->assertSame(2, (int) $r->json('data.revision_expediente'));
        $this->assertSame(1, FinanzasRectificacionReembolso::query()->where('movimiento_financiero_id', $movimientoId)->count());
        $this->assertSame(1, MovimientoFinanciero::query()->where('movimiento_original_id', $movimientoId)->count());

        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()->socio;
        $anio = (int) now()->year;
        $this->assertSame(120_000, (int) CupoMovimiento::query()->where('socio_id', $socio->id)->where('anio', $anio)->sum('monto'));
        $this->assertSame(0, app(M04SaludCupoReservaService::class)->reservadoActivoEnAnio($socio, $anio));
        $this->assertSame(30_000, app(CupoSaludService::class)->saldoDisponible($socio, $anio));

        $solicitud = Solicitud::query()->where('folio', $ctx['folio'])->firstOrFail();
        $this->assertSame(EstadoSolicitud::PagoRevertido, $solicitud->estado);

        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $cartola = $this->getJson('/api/socio/cartola?anio='.$anio)->assertOk();
        $this->assertSame(120_000, $cartola->json('utilizado'));
        $this->assertSame(30_000, $cartola->json('disponible'));
        $this->assertSame('REVERTIDO', $cartola->json('movimientos.0.estado_pago'));
    }

    #[Test]
    public function reintento_idempotente_y_rechazo_segunda_rectificacion(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);
        $payload = [
            'solicitud_folio' => $ctx['folio'],
            'version_expediente_esperada' => 1,
            'version_financiera_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Pago acreditado por error operativo en finanzas.',
            'documento_id' => $ctx['documento_id'],
            'fecha_efectiva' => now()->toDateString(),
        ];

        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", $payload, [
            'Idempotency-Key' => 'rect-dup',
        ])->assertCreated();
        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", $payload, [
            'Idempotency-Key' => 'rect-dup',
        ])->assertCreated();

        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", $payload, [
            'Idempotency-Key' => 'rect-otra',
        ])->assertStatus(409)->assertJsonPath('code', 'RECTIFICACION_YA_REGISTRADA');
    }

    #[Test]
    public function socio_sin_permiso_recibe_403(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", [
            'solicitud_folio' => $ctx['folio'],
            'version_expediente_esperada' => 1,
            'version_financiera_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Intento indebido de rectificación.',
            'documento_id' => $ctx['documento_id'],
            'fecha_efectiva' => now()->toDateString(),
        ], ['Idempotency-Key' => 'rect-socio'])->assertForbidden();
    }

    #[Test]
    public function fallo_m12_revierte_rectificacion(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);
        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", [
                'solicitud_folio' => $ctx['folio'],
                'version_expediente_esperada' => 1,
                'version_financiera_esperada' => 1,
                'causal' => 'ERROR_ACREDITACION',
                'motivo' => 'Rollback auditoría simulado en rectificación.',
                'documento_id' => $ctx['documento_id'],
                'fecha_efectiva' => now()->toDateString(),
            ], ['Idempotency-Key' => 'rect-m12'])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $this->assertSame(0, FinanzasRectificacionReembolso::query()->count());
        $this->assertSame(EstadoSolicitud::Pagada, Solicitud::query()->where('folio', $ctx['folio'])->firstOrFail()->estado);
        $this->assertSame(0, M12BitacoraEvento::query()->where('accion', 'PAGO_RECTIFICADO')->count());
    }

    #[Test]
    public function m13_export_distigue_consumo_neto_del_historial_visible(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", [
            'solicitud_folio' => $ctx['folio'],
            'version_expediente_esperada' => 1,
            'version_financiera_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Export M13 valida consumo neto vs historial.',
            'documento_id' => $ctx['documento_id'],
            'fecha_efectiva' => now()->toDateString(),
        ], ['Idempotency-Key' => 'rect-m13'])->assertCreated();

        $elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $socio = $elena->socio;
        $solicitud = new ReporteSocioSolicitud([
            'tipo' => 'CARTOLA_SOCIO',
            'anio' => (int) now()->year,
            'secciones' => ['salud'],
            'parametros' => [],
        ]);
        $tmp = tempnam(sys_get_temp_dir(), 'm13-rect-').'.xlsx';
        app(GenerarXlsxCartolaSocioService::class)->generarYGuardar($solicitud, $socio, $tmp);
        $libro = IOFactory::load($tmp);
        $resumen = $libro->getSheetByName('Resumen');
        $salud = $libro->getSheetByName('Salud');
        $this->assertSame(120_000, (int) \Tests\Support\CartolaSocioXlsxAssert::valorEtiqueta($resumen, 'Consumo neto anual CLP'));
        $this->assertSame(23_000, (int) \Tests\Support\CartolaSocioXlsxAssert::valorEtiqueta($salud, 'Suma de movimientos listados en el año CLP'));
        @unlink($tmp);
    }

    #[Test]
    public function fecha_efectiva_otro_anio_restituye_cupo_del_consumo_original(): void
    {
        $ctx = $this->escenarioPagadoRn07();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($directorio);

        $anioSiguiente = (int) now()->year + 1;
        $this->postJson("/api/directorio/finanzas/movimientos/{$ctx['movimiento_id']}/rectificaciones", [
            'solicitud_folio' => $ctx['folio'],
            'version_expediente_esperada' => 1,
            'version_financiera_esperada' => 1,
            'causal' => 'ERROR_ACREDITACION',
            'motivo' => 'Rectificación con fecha efectiva en año distinto.',
            'documento_id' => $ctx['documento_id'],
            'fecha_efectiva' => $anioSiguiente.'-01-15',
        ], ['Idempotency-Key' => 'rect-anio'])->assertCreated();

        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()->socio;
        $anioCupo = (int) now()->year;
        $this->assertSame(120_000, (int) CupoMovimiento::query()->where('socio_id', $socio->id)->where('anio', $anioCupo)->sum('monto'));
        $rect = FinanzasRectificacionReembolso::query()->firstOrFail();
        $this->assertSame($anioCupo, (int) $rect->anio_cupo_restituido);
    }

    /**
     * @return array{folio: string, movimiento_id: int, documento_id: int}
     */
    private function escenarioPagadoRn07(): array
    {
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        $socio = $socioUser->socio;
        $anio = (int) now()->year;

        CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'concepto' => 'Consumo previo',
            'monto' => 120_000,
            'saldo_resultante' => 30_000,
        ]);

        Sanctum::actingAs($socioUser);
        $payload = [
            'tipo_prestacion' => 'medicamentos',
            'fecha_prestacion' => now()->subDays(5)->toDateString(),
            'monto_solicitado' => 35_000,
            'prevision' => 'fonasa',
            'confirmar_recorte' => true,
            'disponible_esperado_clp' => 30_000,
            'documento_'.md5('Receta médica') => UploadedFile::fake()->create('receta.pdf', 100, 'application/pdf'),
            'documento_'.md5('Boleta') => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'),
        ];
        $folio = $this->postJson('/api/socio/solicitudes/reembolso', $payload)->assertCreated()->json('data.id');

        Sanctum::actingAs($directorio);
        $this->postJson("/api/directorio/solicitudes/{$folio}/aprobar", ['monto_aprobado' => 23_000])->assertOk();
        $this->postJson("/api/directorio/solicitudes/{$folio}/pago", [
            'medio' => 'transferencia',
            'referencia' => 'TR-RECT',
            'fecha_pago' => now()->toDateString(),
            'monto' => 23_000,
        ])->assertOk();

        $solicitud = Solicitud::query()->where('folio', $folio)->firstOrFail();
        $pago = Pago::query()->where('solicitud_id', $solicitud->id)->firstOrFail();
        $doc = SolicitudDocumento::query()->where('solicitud_id', $solicitud->id)->firstOrFail();

        return [
            'folio' => $folio,
            'movimiento_id' => (int) $pago->movimiento_financiero_id,
            'documento_id' => (int) $doc->id,
        ];
    }
}